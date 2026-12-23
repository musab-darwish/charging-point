<?php

use App\Models\Customer;
use App\Models\PriceItem;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/*
 * Two phones recording the same thing, or one entering it again after losing
 * the connection: asked about once, never recorded silently.
 */

beforeEach(function () {
    $this->owner = User::factory()->owner()->create(['name' => 'مصعب']);
    $this->worker = User::factory()->create();
    $this->customer = Customer::factory()->create(['name' => 'أحمد']);
    $this->item = PriceItem::factory()->create(['name' => 'جوال', 'category' => 'charging', 'price' => '1.00']);
});

function sendFrom(User $user, string $url, array $form): TestResponse
{
    return test()->actingAs($user)->post($url, ['form_token' => (string) Str::uuid(), 'date' => now()->format('Y-m-d'), ...$form], ['X-Stay' => '1']);
}

function phoneWork(array $overrides = []): array
{
    return [
        'customer_id' => test()->customer->id,
        'items' => [['price_item_id' => test()->item->id, 'description' => 'جوال', 'quantity' => 1, 'unit_price' => '1.00']],
        ...$overrides,
    ];
}

test('the same work from another phone is asked about first', function () {
    sendFrom($this->owner, '/work', phoneWork())->assertOk();

    $answer = sendFrom($this->worker, '/work', phoneWork())->assertStatus(409);

    expect($answer->json('repeat'))->toContain('الشغل نفسه لـ«أحمد»')->toContain('مصعب')
        ->and($this->customer->balance())->toBe('1.00');

    sendFrom($this->worker, '/work', phoneWork(['confirm_repeat' => '1']))->assertOk();

    expect($this->customer->balance())->toBe('2.00');
});

test('work that is not the same is recorded without asking', function (Closure $second) {
    sendFrom($this->owner, '/work', phoneWork())->assertOk();
    $form = $second();

    sendFrom($this->worker, '/work', phoneWork($form))->assertOk();
})->with([
    'another quantity' => [fn () => ['items' => [['price_item_id' => test()->item->id, 'description' => 'جوال', 'quantity' => 2, 'unit_price' => '1.00']]]],
    'something more' => [fn () => ['items' => [
        ['price_item_id' => test()->item->id, 'description' => 'جوال', 'quantity' => 1, 'unit_price' => '1.00'],
        ['price_item_id' => null, 'description' => 'طحن سكر', 'quantity' => 1, 'unit_price' => '2.00'],
    ]]],
    'another customer' => [fn () => ['customer_id' => Customer::factory()->create()->id]],
    'another day' => [fn () => ['date' => now()->subDay()->format('Y-m-d')]],
]);

test('a few minutes later it is new work', function () {
    sendFrom($this->owner, '/work', phoneWork())->assertOk();
    $this->travel(6)->minutes();

    sendFrom($this->worker, '/work', phoneWork())->assertOk();

    expect($this->customer->balance())->toBe('2.00');
});

test('work recorded again after cancelling it is not a repeat', function () {
    sendFrom($this->owner, '/work', phoneWork())->assertOk();
    sendFrom($this->owner, '/transactions/'.Transaction::sole()->id.'/reverse', ['reason' => 'سُجّلت بالخطأ'])->assertOk();

    sendFrom($this->owner, '/work', phoneWork())->assertOk();

    expect($this->customer->balance())->toBe('1.00');
});

test('the walk-in customer buys the same drink twice', function () {
    $sale = phoneWork(['customer_id' => Customer::walkIn()->id, 'pay_now' => '1']);

    sendFrom($this->owner, '/work', $sale)->assertOk();
    sendFrom($this->owner, '/work', $sale)->assertOk();

    expect(Transaction::debits()->count())->toBe(2);
});

test('the same form sent again is recorded once, and nobody is asked', function (string $url, Closure $form, string $table) {
    $form = [...$form(), 'form_token' => (string) Str::uuid()];

    sendFrom($this->owner, $url, $form)->assertOk();
    sendFrom($this->owner, $url, $form)->assertOk();

    $this->assertDatabaseCount($table, 1);
})->with([
    'work' => ['/work', fn () => phoneWork(), 'transactions'],
    'payment' => ['/payments', fn () => ['customer_id' => test()->customer->id, 'amount' => '3'], 'transactions'],
    'freezer' => ['/freezer', fn () => ['customer_id' => test()->customer->id, 'description' => 'دجاجة'], 'freeze_items'],
    'expense' => ['/expenses', fn () => ['category' => 'power', 'amount' => '50'], 'expenses'],
]);

test('the same payment, freezer item or expense again is asked about', function (string $url, Closure $form, string $table) {
    sendFrom($this->owner, $url, $form())->assertOk();
    sendFrom($this->owner, $url, $form())->assertStatus(409);
    $this->assertDatabaseCount($table, 1);

    sendFrom($this->owner, $url, [...$form(), 'confirm_repeat' => '1'])->assertOk();
    $this->assertDatabaseCount($table, 2);
})->with([
    'payment' => ['/payments', fn () => ['customer_id' => test()->customer->id, 'amount' => '3'], 'transactions'],
    'freezer' => ['/freezer', fn () => ['customer_id' => test()->customer->id, 'description' => 'دجاجة'], 'freeze_items'],
    'expense' => ['/expenses', fn () => ['category' => 'power', 'amount' => '50'], 'expenses'],
]);

test('without the page script the repeat is refused with a message', function () {
    sendFrom($this->owner, '/work', phoneWork())->assertOk();

    $this->from('/')->post('/work', [...phoneWork(), 'date' => now()->format('Y-m-d'), 'form_token' => (string) Str::uuid()])
        ->assertRedirect('/')->assertSessionHas('error');

    expect($this->customer->balance())->toBe('1.00');
});
