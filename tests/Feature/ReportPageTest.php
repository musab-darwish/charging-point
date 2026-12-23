<?php

use App\Models\Customer;
use App\Models\PriceItem;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-23 14:00'));
    $this->owner = User::factory()->owner()->create();
    $this->customer = Customer::factory()->create();
});

test('only the owner sees the reports', function () {
    $worker = User::factory()->create();

    $this->get(route('reports.index'))->assertRedirect(route('login'));
    $this->actingAs($worker)->get(route('reports.index'))->assertForbidden();
    $this->actingAs($worker)->get(route('customers.index'))->assertDontSee('التقارير');
    $this->actingAs($this->owner)->get(route('customers.index'))->assertSee(route('reports.index'));
});

test('it opens on this month with its totals, categories and items', function () {
    $laptop = PriceItem::factory()->create(['name' => 'لابتوب كبير']);
    Transaction::factory()->for($this->customer)->debit('12.50')->create(['occurred_at' => '2026-12-20 10:00', 'price_item_id' => $laptop->id]);
    Transaction::factory()->for($this->customer)->debit('4.00')->create(['occurred_at' => '2026-12-20 10:00', 'category' => 'freezing']);
    Transaction::factory()->for($this->customer)->credit('5.00')->create(['occurred_at' => '2026-12-21 10:00', 'method' => 'transfer']);

    $this->actingAs($this->owner)->get(route('reports.index'))
        ->assertOk()
        ->assertSeeInOrder(['ديسمبر 2026', '16.50', '5.00', 'لم يتأكد وصولها', 'زاد على الديون', '11.50', 'الشحن', 'التجميد', 'لابتوب كبير'])
        ->assertSee(route('day.show', '2026-12-20'))
        ->assertDontSee(route('day.show', '2026-12-24'));
});

test('a week can be opened by any of its days', function () {
    $this->actingAs($this->owner)->get(route('reports.index', ['period' => 'week', 'date' => '2026-12-16']))
        ->assertOk()
        ->assertSee('من 12 إلى 18 ديسمبر')
        ->assertSee('لا شغل ولا دفعات في هذه الفترة');
});

test('it compares only when the days before were recorded too', function () {
    Transaction::factory()->for($this->customer)->debit('3.00')->create(['occurred_at' => '2026-11-08 10:00']);

    $this->actingAs($this->owner)->get(route('reports.index'))->assertDontSee('مقابل');

    Transaction::factory()->for($this->customer)->debit('4.00')->create(['occurred_at' => '2026-10-20 10:00']);

    $this->actingAs($this->owner)->get(route('reports.index'))->assertSee('مقابل')->assertSee('من 1 إلى 23 نوفمبر');
});

test('a day to come goes back to the current period, and nonsense is refused', function () {
    $this->actingAs($this->owner);

    $this->get(route('reports.index', ['period' => 'week', 'date' => '2027-01-05']))->assertRedirect(route('reports.index', ['period' => 'week']));
    $this->get(route('reports.index', ['period' => 'year']))->assertSessionHasErrors('period');
    $this->get(route('reports.index', ['date' => 'yesterday']))->assertSessionHasErrors('date');
});
