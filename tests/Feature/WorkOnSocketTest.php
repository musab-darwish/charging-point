<?php

use App\Actions\SaveShopMap;
use App\Models\Customer;
use App\Models\Device;
use App\Models\PriceItem;
use App\Models\Socket;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/*
 * Pressing an empty socket opens the recording window: the work and the
 * device on that socket are saved together.
 */

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    $this->customer = Customer::factory()->create(['name' => 'أحمد']);
    $this->phone = PriceItem::factory()->create(['name' => 'جوال', 'category' => 'charging', 'price' => '1.00']);
    $this->water = PriceItem::factory()->create(['name' => 'مي', 'category' => 'drink', 'price' => '1.00']);
    app(SaveShopMap::class)->handle([['id' => null, 'name' => 'الطابق الأول', 'strips' => [
        ['id' => null, 'key' => 'b', 'prefix' => 'B', 'sockets' => array_map(fn ($n) => ['number' => $n, 'col' => $n, 'row' => 0], range(1, 5))],
        ['id' => null, 'key' => 'c', 'prefix' => 'C', 'parent' => ['strip' => 'b', 'number' => 5], 'sockets' => [['number' => 1, 'col' => 9, 'row' => 5]]],
    ]]]);
    $this->b = fn (int $number) => Socket::where('number', $number)->whereRelation('strip', 'prefix', 'B')->sole()->id;
});

function workOn(int $socket, array $overrides = [], int $phones = 1): TestResponse
{
    return test()->from('/sockets')->post('/work', [
        'date' => now()->format('Y-m-d'), 'customer_id' => test()->customer->id, 'form_token' => (string) Str::uuid(),
        'socket_id' => (test()->b)($socket),
        'items' => [
            ['price_item_id' => test()->water->id, 'description' => 'مي', 'quantity' => 1, 'unit_price' => '1.00'],
            ['price_item_id' => test()->phone->id, 'description' => 'جوال', 'quantity' => $phones, 'unit_price' => '1.00'],
        ],
        ...$overrides,
    ]);
}

test('the map page has the recording window', function () {
    $this->get('/sockets')->assertOk()->assertSee('data-work-entry', false)->assertSee('data-entry-socket-id', false);
});

test('a phone and a drink, with the phone on the socket pressed', function () {
    workOn(2, ['device_note' => ' سامسونج  أسود '])->assertRedirect('/sockets')
        ->assertSessionHas('status', 'تم تسجيل شغل أحمد على حسابه، والجهاز على الإبريز B2.');

    $device = Device::sole();

    expect($device->socket->label())->toBe('B2')
        ->and($device->transaction->description)->toBe('جوال')
        ->and($device->note)->toBe('سامسونج أسود')
        ->and($this->customer->balance())->toBe('2.00');
});

test('three phones: the first is placed, and the map asks about the others', function () {
    workOn(1, phones: 3)->assertRedirect('/')->assertSessionHas('place', $this->customer->id);

    expect(Device::count())->toBe(1)
        ->and($this->get('/')->viewData('unplaced')->get($this->customer->id))->toHaveCount(2);
});

test('the same form again changes nothing', function () {
    $token = ['form_token' => (string) Str::uuid()];

    workOn(1, $token);
    workOn(1, $token)->assertRedirect('/sockets')->assertSessionHas('status', 'هذا الشغل مسجّل من قبل.');

    expect(Device::count())->toBe(1)->and($this->customer->balance())->toBe('2.00');
});

test('a socket taken meanwhile keeps the work and asks for another', function () {
    workOn(1, ['customer_id' => Customer::factory()->create()->id]);

    workOn(1)->assertRedirect('/')->assertSessionHas('place', $this->customer->id)
        ->assertSessionHas('error', 'سُجّل الشغل، لكن الإبريز B1 لم يعد فارغاً. اختر غيره.');

    expect($this->customer->balance())->toBe('2.00')
        ->and(Device::where('customer_id', $this->customer->id)->exists())->toBeFalse();
});

test('two phones recording one device on one socket are asked, another free socket is not', function () {
    workOn(1);
    workOn(1)->assertSessionHas('error', fn ($error) => str_contains($error, 'هل هذا شغل آخر؟'));
    expect($this->customer->balance())->toBe('2.00');

    workOn(2)->assertRedirect('/sockets')->assertSessionHas('status');
    expect(Device::count())->toBe(2);
});

test('a device needs an owner with a name, something to charge and a usable socket', function (array $form, string $field) {
    $form = array_map(fn ($value) => $value instanceof Closure ? $value() : $value, $form);

    workOn($form['at'] ?? 1, Arr::except($form, 'at'))->assertRedirect('/sockets')->assertSessionHasErrors($field);

    expect(Transaction::count())->toBe(0);

    // The window opens again, with the reason above it.
    $this->followingRedirects();
    workOn($form['at'] ?? 1, Arr::except($form, 'at'))->assertOk()->assertSee('data-open-on-load="true"', false)->assertSee('لم يُسجَّل شيء');
})->with([
    'the walk-in' => [['customer_id' => fn () => Customer::walkIn()->id, 'pay_now' => '1'], 'customer_id'],
    'only a drink' => [['items' => fn () => [['price_item_id' => test()->water->id, 'description' => 'مي', 'quantity' => 1, 'unit_price' => '1.00']]], 'items'],
    'a socket feeding a strip' => [['at' => 5], 'socket_id'],
]);

test('someone passing by once, by name', function () {
    workOn(3, ['customer_id' => Customer::walkIn()->id, 'one_time' => '1', 'one_time_name' => 'صاحب الآيفون'])->assertSessionHasNoErrors();

    expect(Device::sole()->customer->name)->toBe('صاحب الآيفون');
});
