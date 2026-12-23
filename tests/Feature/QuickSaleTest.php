<?php

use App\Models\Customer;
use App\Models\PriceItem;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Str;

/*
 * A drink over the counter, paid in cash: the day page's quick sale window.
 */

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    $this->juice = PriceItem::factory()->create(['name' => 'شراب', 'category' => 'drink', 'price' => '1.50']);
    $this->water = PriceItem::factory()->create(['name' => 'بكيت مي', 'category' => 'drink', 'price' => '1.00']);
});

function quickSale(array $overrides = []): array
{
    return [
        'date' => now()->format('Y-m-d'),
        'customer_id' => Customer::walkIn()->id,
        'pay_now' => '1',
        'form_token' => (string) Str::uuid(),
        'items' => [
            ['price_item_id' => test()->juice->id, 'description' => 'شراب', 'quantity' => 2, 'unit_price' => '1.50'],
            ['price_item_id' => test()->water->id, 'description' => 'بكيت مي', 'quantity' => 1, 'unit_price' => '1.00'],
        ],
        ...$overrides,
    ];
}

test('the window offers active drinks with a price, and nothing else', function () {
    PriceItem::factory()->create(['name' => 'لابتوب', 'category' => 'charging', 'price' => '2.00']);
    PriceItem::factory()->create(['name' => 'عصير قديم', 'category' => 'drink', 'price' => '2.00', 'is_active' => false]);
    PriceItem::factory()->create(['name' => 'شراب حر', 'category' => 'drink', 'price' => null]);

    $window = Str::between($this->get('/')->assertOk()->getContent(), 'data-quick-sale-form', '</form>');

    expect(substr_count($window, 'data-sale-item='))->toBe(2)
        ->and($window)->toContain('شراب')->toContain('بكيت مي')
        ->not->toContain('لابتوب')->not->toContain('عصير قديم')
        ->toContain('المشروبات بلا سعر ثابت');
});

test('without drinks it says so', function () {
    PriceItem::query()->delete();

    $this->get('/')->assertOk()->assertSee('لا توجد مشروبات بسعر ثابت');
});

test('a sale is recorded as sold and paid in cash, and says how much to take', function () {
    $this->post('/work', quickSale())->assertRedirect('/')->assertSessionHas('status', 'بيع: شراب ×2 + بكيت مي، 4.00 ₪ نقداً.');

    $payment = Transaction::credits()->sole();

    expect(Transaction::debits()->pluck('category')->unique()->all())->toBe(['drink'])
        ->and($payment->amount)->toBe('4.00')
        ->and($payment->method)->toBe('cash')
        ->and(Customer::walkIn()->balance())->toBe('0.00');
});

test('pressing twice sells once, and the next customer is a new sale', function () {
    $sale = quickSale();

    $this->post('/work', $sale);
    $this->post('/work', $sale)->assertSessionHas('status', 'هذا الشغل مسجّل من قبل.');
    expect(Transaction::credits()->count())->toBe(1);

    $this->post('/work', quickSale());
    expect(Transaction::credits()->count())->toBe(2);
});

test('a sale entered on an earlier day belongs to that day', function () {
    $day = now()->subDay()->format('Y-m-d');

    $this->get("/day/{$day}")->assertOk()->assertSee('يُسجَّل بتاريخ');
    $this->post('/work', quickSale(['date' => $day]))->assertRedirect("/day/{$day}");

    expect(Transaction::credits()->sole()->occurred_at->format('Y-m-d'))->toBe($day);
});
