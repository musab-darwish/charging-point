<?php

use App\Models\Customer;
use App\Models\User;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    $this->find = fn (string $typed) => collect($this->getJson(route('customers.search', ['q' => $typed]))->assertOk()->json());
});

test('a wrong letter still finds the customer, marked as only close', function () {
    Customer::factory()->withoutPhone()->create(['name' => 'كمال البستاني']);
    Customer::factory()->withoutPhone()->create(['name' => 'زياد']);

    expect(($this->find)('كامل')->sole())->name->toBe('كمال البستاني')->close->toBeTrue()
        ->and(($this->find)('كامل'))->toHaveCount(1)
        ->and(($this->find)('كمال')->sole()['close'])->toBeFalse()
        ->and(($this->find)('خديجة'))->toHaveCount(0);

    $this->get('/customers?q=كامل')->assertSee('كمال البستاني')->assertSee('أسماء قريبة مما كتبت')->assertDontSee('زياد');
});

test('close names come last, and only while few have what was typed', function () {
    foreach (['محمود سالم', 'محمد علي', 'محمد خالد'] as $name) {
        Customer::factory()->withoutPhone()->create(['name' => $name]);
    }

    expect(($this->find)('محمد')->pluck('name')->all())->toBe(['محمد خالد', 'محمد علي', 'محمود سالم']);

    Customer::factory()->withoutPhone()->create(['name' => 'محمد زياد']);
    expect(($this->find)('محمد')->pluck('name')->contains('محمود سالم'))->toBeFalse();
});

test('spaces, hamzas and Arabic digits do not hide anyone', function () {
    Customer::factory()->create(['name' => 'عبد المنعم زيدان', 'phone' => '970599123456']);

    foreach (['عبدالمنعم', 'زيدان عبد', '٠٥٩٩ ١٢٣', '+970 599 123 456'] as $typed) {
        expect(($this->find)($typed)->sole())->name->toBe('عبد المنعم زيدان')->close->toBeFalse();
    }
});

test('searching the customer list finds one-time customers too', function () {
    Customer::factory()->oneTime()->create(['name' => 'صاحب الآيفون']);

    $this->get('/customers')->assertDontSee('صاحب الآيفون');
    $this->get('/customers?q=ايفون')->assertSee('صاحب الآيفون');
});

test('the names for the voice reading are those work can be recorded for, and only names', function () {
    Customer::factory()->create(['name' => 'كمال', 'phone' => '970599123456']);
    Customer::factory()->create(['name' => 'زبون قديم', 'is_one_time' => true]);

    $this->actingAs(User::factory()->create())->getJson('/customers/names')
        ->assertOk()->assertExactJson([Customer::walkIn()->name, 'كمال']);

    auth()->logout();
    $this->get('/customers/names')->assertRedirect('/login');
});
