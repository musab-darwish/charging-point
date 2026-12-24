<?php

use App\Actions\MergeCustomers;
use App\Models\Customer;
use App\Models\CustomerMerge;
use App\Models\Device;
use App\Models\FreezeItem;
use App\Models\Transaction;
use App\Models\User;

beforeEach(function () {
    $this->owner = User::factory()->owner()->create();
    $this->wrong = Customer::factory()->withoutPhone()->create(['name' => 'إسل']);
    $this->right = Customer::factory()->withoutPhone()->create(['name' => 'إسلام النورس']);
});

function mergeInto(Customer $wrong, Customer $right)
{
    return test()->actingAs(test()->owner)->post(route('customers.merge', $wrong), ['into_id' => $right->id]);
}

test('everything moves to the right name and the two balances add up', function () {
    $work = Transaction::factory()->for($this->wrong)->debit('7.50')->create(['occurred_at' => '2026-11-14 11:08:02', 'user_id' => $this->owner->id]);
    $paid = Transaction::factory()->for($this->wrong)->credit('2.00')->create();
    Transaction::factory()->for($this->right)->debit('5.00')->create();
    $item = new FreezeItem(['description' => 'دجاجة', 'stored_at' => now(), 'user_id' => $this->owner->id]);
    $this->wrong->freezeItems()->save($item);
    $device = Device::forceCreate(['customer_id' => $this->wrong->id, 'transaction_id' => $work->id, 'placed_at' => now(), 'user_id' => $this->owner->id]);

    mergeInto($this->wrong, $this->right)->assertRedirect(route('customers.show', $this->right))->assertSessionHas('status');

    expect(Customer::find($this->wrong->id))->toBeNull()
        ->and($this->right->balance())->toBe('10.50')
        ->and($item->fresh()->customer_id)->toBe($this->right->id)
        ->and($device->fresh()->customer_id)->toBe($this->right->id)
        ->and($work->fresh()->only(['amount', 'user_id']))->toBe(['amount' => '7.50', 'user_id' => $this->owner->id])
        ->and($work->fresh()->occurred_at->format('Y-m-d H:i:s'))->toBe('2026-11-14 11:08:02');

    expect(CustomerMerge::sole())
        ->customer_id->toBe($this->right->id)
        ->old_id->toBe($this->wrong->id)
        ->name->toBe('إسل')
        ->user_id->toBe($this->owner->id)
        ->moved->toBe(['transactions' => [$work->id, $paid->id], 'freeze_items' => [$item->id], 'devices' => [$device->id]]);

    $this->get(route('customers.show', $this->right))->assertOk()->assertSee('دُمج معه');
});

test('cancelled work stays cancelled under the right name', function () {
    $work = Transaction::factory()->for($this->wrong)->debit('1.00')->create();
    $this->actingAs($this->owner)->post(route('transactions.reverse', $work), ['reason' => 'سُجّلت بالخطأ', 'form_token' => fake()->uuid()]);
    Transaction::factory()->for($this->right)->debit('5.00')->create();

    mergeInto($this->wrong, $this->right);

    expect($this->right->balance())->toBe('5.00')
        ->and($work->fresh()->canBeReversed())->toBeFalse();
    $this->get(route('customers.show', $this->right))->assertOk()->assertSee('سُجّلت بالخطأ');
});

test('phone and notes fill what the right name lacks, and never replace it', function () {
    $this->wrong->update(['phone' => '970599111222', 'notes' => 'جار المحل']);
    $this->right->update(['notes' => 'صاحب البقالة']);

    mergeInto($this->wrong, $this->right);

    expect($this->right->fresh()->only(['phone', 'notes']))->toBe(['phone' => '970599111222', 'notes' => 'صاحب البقالة'])
        ->and(CustomerMerge::sole()->notes)->toBe('جار المحل');
});

test('a regular customer merged into a one-time name stays regular', function () {
    $visitor = Customer::factory()->oneTime()->create();

    mergeInto($this->wrong, $visitor);

    expect($visitor->fresh()->is_one_time)->toBeFalse();
});

test('the old address and a repeated form lead to who they are now, through later merges too', function () {
    $third = Customer::factory()->create();
    mergeInto($this->wrong, $this->right);

    mergeInto($this->wrong, $this->right)->assertRedirect(route('customers.show', $this->right));
    mergeInto($this->right, $third);

    $this->get('/customers/'.$this->wrong->id)->assertRedirect(route('customers.show', $third));
    $this->get('/customers/999999')->assertNotFound();
    expect($third->merges()->count())->toBe(2);
});

test('nobody is merged with themselves, the walk-in or someone who is gone', function () {
    $walkIn = Customer::walkIn();

    mergeInto($this->wrong, $this->wrong)->assertSessionHasErrors('into_id');
    mergeInto($this->wrong, $walkIn)->assertSessionHasErrors('into_id');
    $this->post(route('customers.merge', $this->wrong), ['into_id' => 999999])->assertSessionHasErrors('into_id');
    $this->post(route('customers.merge', $this->wrong))->assertSessionHasErrors('into_id');
    mergeInto($walkIn, $this->right)->assertNotFound();

    expect(app(MergeCustomers::class)->handle($this->wrong, $walkIn, $this->owner))->toBeFalse()
        ->and(CustomerMerge::count())->toBe(0)
        ->and($this->wrong->fresh())->not->toBeNull();
});

test('only the owner merges', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('customers.merge', $this->wrong))->assertForbidden();
    $this->post(route('customers.merge', $this->wrong), ['into_id' => $this->right->id])->assertForbidden();
    $this->get(route('customers.show', $this->wrong))->assertOk()->assertDontSee(route('customers.merge', $this->wrong));
});

test('the merge page suggests who it probably is, and the search leaves out the customer', function () {
    Customer::factory()->create(['name' => 'كمال البستاني']);

    $this->actingAs($this->owner)->get(route('customers.merge', $this->wrong))
        ->assertOk()
        ->assertViewHas('likely', fn ($likely) => $likely->pluck('id')->all() === [$this->right->id]);

    $names = collect($this->getJson(route('customers.search', ['q' => 'إسل', 'without' => $this->wrong->id]))->json())->pluck('name');
    expect($names->all())->toBe(['إسلام النورس']);
});
