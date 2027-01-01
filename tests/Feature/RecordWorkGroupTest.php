<?php

use App\Models\Customer;
use App\Models\PriceItem;
use App\Models\Transaction;
use App\Models\User;
use App\Support\DaySheet;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/*
 * The work of several customers, recorded together by voice: all or none.
 */

beforeEach(function () {
    $this->user = User::factory()->create(['name' => 'مصعب']);
    $this->kamal = Customer::factory()->create(['name' => 'كمال']);
    $this->hamza = Customer::factory()->create(['name' => 'حمزة']);
    $this->phone = PriceItem::factory()->create(['name' => 'جوال', 'category' => 'charging', 'price' => '1.00']);
    $this->drink = PriceItem::factory()->create(['name' => 'شراب', 'category' => 'drink', 'price' => '2.50']);
});

function orderOf(array $who, PriceItem $item, int $quantity = 1, bool $paid = false): array
{
    return [...$who, 'pay_now' => $paid ? '1' : '0', 'items' => [
        ['price_item_id' => $item->id, 'description' => $item->name, 'quantity' => $quantity, 'unit_price' => $item->price],
    ]];
}

function sendGroup(array $orders, array $overrides = []): TestResponse
{
    return test()->actingAs(test()->user)->post('/work/group', [
        'date' => now()->format('Y-m-d'), 'form_token' => (string) Str::uuid(), 'orders' => $orders, ...$overrides,
    ], ['X-Stay' => '1']);
}

test('each customer gets their own work, and those who paid are settled', function () {
    sendGroup([
        orderOf(['customer_id' => $this->kamal->id], $this->phone, 2),
        orderOf(['customer_id' => $this->hamza->id], $this->drink, 1, paid: true),
        orderOf(['new_customer_name' => '  أبو   سامي '], $this->phone),
    ])->assertOk()->assertJson(['location' => url('/')])->assertSessionHas('status', 'تم تسجيل شغل 3 زبائن، المجموع 5.50 ₪، منها 2.50 ₪ نقداً.');

    $rows = (new DaySheet(CarbonImmutable::today()))->rows;

    expect($rows)->toHaveCount(3)
        ->and($this->kamal->balance())->toBe('2.00')
        ->and($this->hamza->balance())->toBe('0.00')
        ->and($this->hamza->transactions()->count())->toBe(2)
        ->and(Customer::firstWhere('name', 'أبو سامي')->balance())->toBe('1.00')
        ->and($this->kamal->transactions()->first()->category)->toBe('charging')
        ->and($this->kamal->transactions()->first()->user_id)->toBe($this->user->id);
});

test('one wrong order and nothing at all is recorded', function (Closure $wrong) {
    sendGroup([
        orderOf(['customer_id' => $this->kamal->id], $this->phone),
        orderOf(['new_customer_name' => 'زبون جديد'], $this->phone),
        $wrong(),
    ])->assertSessionHasErrors();

    expect(Transaction::count())->toBe(0)->and(Customer::where('name', 'زبون جديد')->exists())->toBeFalse();
})->with([
    'no customer' => [fn () => orderOf([], test()->phone)],
    'a customer who is gone' => [fn () => orderOf(['customer_id' => 999], test()->phone)],
    'a new name already taken' => [fn () => orderOf(['new_customer_name' => 'حمزة'], test()->phone)],
    'no items' => [fn () => ['customer_id' => test()->hamza->id, 'items' => []]],
    'no price' => [fn () => ['customer_id' => test()->hamza->id, 'items' => [['price_item_id' => test()->phone->id, 'description' => 'جوال', 'quantity' => 1, 'unit_price' => '']]]],
    'the walk-in on account' => [fn () => orderOf(['customer_id' => Customer::walkIn()->id], test()->drink)],
]);

test('a failure half way takes back what was already written', function () {
    $written = 0;
    Transaction::creating(function () use (&$written) {
        throw_if(++$written === 3, new RuntimeException('The database went away.'));
    });

    sendGroup([
        orderOf(['new_customer_name' => 'زبون جديد'], $this->phone),
        orderOf(['customer_id' => $this->kamal->id], $this->phone),
        orderOf(['customer_id' => $this->hamza->id], $this->phone),
    ])->assertServerError();

    expect(Transaction::count())->toBe(0)->and(Customer::where('name', 'زبون جديد')->exists())->toBeFalse();
});

test('the same form sent twice is recorded once', function () {
    $orders = [orderOf(['customer_id' => $this->kamal->id], $this->phone), orderOf(['new_customer_name' => 'زبون جديد'], $this->phone)];
    $token = ['form_token' => (string) Str::uuid()];

    sendGroup($orders, $token)->assertOk();
    sendGroup($orders, $token)->assertOk()->assertSessionHasNoErrors()->assertSessionHas('status', 'هذا الشغل مسجّل من قبل.');

    expect(Transaction::count())->toBe(2)->and($this->kamal->balance())->toBe('1.00');
});

test('everyone whose work was just recorded is named in one question', function () {
    $orders = [
        orderOf(['customer_id' => $this->kamal->id], $this->phone),
        orderOf(['customer_id' => $this->hamza->id], $this->drink),
        orderOf(['customer_id' => Customer::walkIn()->id], $this->drink, paid: true),
    ];
    sendGroup($orders)->assertOk();

    $question = sendGroup([...$orders, orderOf(['new_customer_name' => 'زبون جديد'], $this->phone)])->assertStatus(409)->json('repeat');

    expect($question)->toContain('«كمال»')->toContain('«حمزة»')->not->toContain('العابر')
        ->and($this->kamal->balance())->toBe('1.00')
        ->and(Customer::where('name', 'زبون جديد')->exists())->toBeFalse();

    sendGroup($orders, ['confirm_repeat' => '1'])->assertOk();

    expect($this->kamal->balance())->toBe('2.00');
});

test('the same customer said twice, one of them paid, is no repeat', function () {
    sendGroup([
        orderOf(['customer_id' => $this->kamal->id], $this->phone),
        orderOf(['customer_id' => $this->kamal->id], $this->phone, paid: true),
        orderOf(['new_customer_name' => 'زبون جديد'], $this->phone),
        orderOf(['new_customer_name' => 'زبون جديد'], $this->drink),
    ])->assertOk()->assertSessionHas('status', 'تم تسجيل شغل زبونين، المجموع 5.50 ₪، منها 1.00 ₪ نقداً.');

    expect($this->kamal->balance())->toBe('1.00')->and(Customer::firstWhere('name', 'زبون جديد')->balance())->toBe('3.50');
});

test('on an earlier day it is recorded on that day', function () {
    $day = now()->subDays(2);

    sendGroup([orderOf(['customer_id' => $this->kamal->id], $this->phone)], ['date' => $day->format('Y-m-d')])
        ->assertJson(['location' => url('/day/'.$day->format('Y-m-d'))]);

    expect($this->kamal->transactions()->first()->occurred_at->isSameDay($day))->toBeTrue();
    sendGroup([orderOf(['customer_id' => $this->kamal->id], $this->phone)], ['date' => now()->addDay()->format('Y-m-d')])->assertSessionHasErrors('date');
});

test('refused by the server, the cards come back as they were sent', function () {
    $this->actingAs($this->user)->from('/')->followingRedirects()->post('/work/group', [
        'date' => now()->format('Y-m-d'), 'form_token' => (string) Str::uuid(),
        'orders' => [orderOf(['customer_id' => $this->kamal->id], $this->phone, 2), orderOf(['new_customer_name' => 'حمزة'], $this->drink, paid: true)],
    ])
        ->assertSee('يوجد زبون باسم «حمزة»')
        ->assertSee(e('"customer":{"id":'.$this->kamal->id), false)
        ->assertSee('data-open-on-load="false"', false);
});
