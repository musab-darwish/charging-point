<?php

use App\Actions\HandOverDevice;
use App\Actions\PlaceDevice;
use App\Actions\RecordPayment;
use App\Actions\ReverseTransaction;
use App\Actions\SaveShopMap;
use App\Models\Area;
use App\Models\Customer;
use App\Models\Device;
use App\Models\Socket;
use App\Models\Transaction;
use App\Models\User;
use App\Support\DeviceDues;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-23 10:00'));
    $this->user = User::factory()->create();
    $this->customer = Customer::factory()->create();
    app(SaveShopMap::class)->handle([drawnArea()]);
});

/** An area with one strip, B1 to B3 in a row. */
function drawnArea(array $strip = [], array $area = []): array
{
    return ['id' => null, 'name' => 'الطابق الأول', 'strips' => [[
        'id' => null, 'prefix' => 'B', 'sockets' => array_map(fn ($n) => ['number' => $n, 'col' => $n, 'row' => 0], [1, 2, 3]), ...$strip,
    ]], ...$area];
}

function placeDevice(?Socket $socket, string $price = '3.00', bool $payNow = false, ?Customer $customer = null): ?Device
{
    $item = ['price_item_id' => null, 'category' => 'charging', 'description' => 'باور', 'quantity' => 1, 'unit_price' => $price];

    return app(PlaceDevice::class)->handle(fn () => $customer ?? test()->customer, $item, $socket, null, $payNow, test()->user, (string) Str::uuid());
}

test('leaving a device puts its price on the account and takes the socket', function () {
    $device = placeDevice(Socket::first());

    expect($this->customer->balance())->toBe('3.00')
        ->and($device->socket->label())->toBe('B1')
        ->and($device->transaction->category)->toBe('charging');
});

test('a taken socket refuses a second device and leaves no charge', function () {
    placeDevice(Socket::first());
    $other = Customer::factory()->create();

    expect(placeDevice(Socket::first(), customer: $other))->toBeNull()
        ->and($other->balance())->toBe('0.00')
        ->and(Transaction::count())->toBe(1);
});

test('a ready device frees its socket and waits for its owner', function () {
    [$first, $second] = Socket::all();
    $device = placeDevice($first);

    expect($device->markReady())->toBeTrue()
        ->and($device->socket_id)->toBeNull()
        ->and($device->ready_at)->not->toBeNull()
        ->and(placeDevice($first))->not->toBeNull();

    // Not full after all: back on another socket, and not ready any more.
    expect($device->plugInto($first))->toBeFalse()
        ->and($device->plugInto($second))->toBeTrue()
        ->and($device->ready_at)->toBeNull();
});

test('handing over with payment pays for this device only', function () {
    Transaction::factory()->for($this->customer)->debit('50.00')->create(['occurred_at' => now()->subWeek()]);
    $device = placeDevice(Socket::first());

    expect(app(HandOverDevice::class)->handle($device, true, $this->user, (string) Str::uuid()))->toBe('3.00')
        ->and($this->customer->balance())->toBe('50.00')
        ->and(Device::inShop()->count())->toBe(0);

    // Pressed twice: nothing more is paid.
    expect(app(HandOverDevice::class)->handle($device, true, $this->user, (string) Str::uuid()))->toBeNull()
        ->and($this->customer->balance())->toBe('50.00');
});

test('a device already paid for is not paid again', function () {
    Transaction::factory()->for($this->customer)->debit('50.00')->create(['occurred_at' => now()->subWeek()]);
    $upfront = placeDevice(Socket::first(), payNow: true);

    $other = Customer::factory()->create();
    $overnight = placeDevice(Socket::skip(1)->first(), customer: $other);
    $this->travelTo(now()->addDay());
    app(RecordPayment::class)->handle($other, '3.00', now(), $this->user, (string) Str::uuid());

    expect(DeviceDues::for(Device::with('transaction')->get())->all())->toBe([$upfront->id => '0.00', $overnight->id => '0.00']);
    expect(app(HandOverDevice::class)->handle($overnight, true, $this->user, (string) Str::uuid()))->toBe('0.00');
});

test('part of the price paid leaves the rest due', function () {
    $device = placeDevice(Socket::first(), '5.00');
    app(RecordPayment::class)->handle($this->customer, '2.00', now(), $this->user, (string) Str::uuid());

    expect(DeviceDues::for(collect([$device]))->first())->toBe('3.00');
});

test('a pickup pressed by mistake can be undone', function () {
    $device = placeDevice(Socket::first());
    $device->pickUp($this->user);

    expect($device->putBack())->toBeTrue()
        ->and($device->fresh()->picked_up_at)->toBeNull()
        ->and($device->fresh()->ready_at)->not->toBeNull()
        ->and($device->fresh()->putBack())->toBeFalse();
});

test('cancelling the work takes the device off the map', function () {
    $device = placeDevice(Socket::first());

    app(ReverseTransaction::class)->handle($device->transaction, 'سُجّلت بالخطأ', $this->user, (string) Str::uuid());

    expect(Device::count())->toBe(0)
        ->and($this->customer->balance())->toBe('0.00')
        ->and(placeDevice(Socket::first()))->not->toBeNull();
});

test('redrawing moves sockets with their devices', function () {
    $device = placeDevice(Socket::first());
    $area = Area::first();
    $shape = [['number' => 1, 'col' => 5, 'row' => 5], ['number' => 2, 'col' => 5, 'row' => 6], ['number' => 4, 'col' => 6, 'row' => 6]];

    $busy = app(SaveShopMap::class)->handle([
        ['id' => null, 'name' => 'الخزانة', 'strips' => [['id' => $area->strips()->first()->id, 'prefix' => 'C', 'sockets' => $shape]]],
    ]);

    $socket = $device->fresh()->socket;

    expect($busy)->toBeEmpty()
        ->and([$socket->label(), $socket->col, $socket->row])->toBe(['C1', 5, 5])
        ->and(Socket::pluck('number')->sort()->values()->all())->toBe([1, 2, 4])
        ->and(Area::pluck('name')->all())->toBe(['الخزانة']);
});

test('a socket with a device on it is not removed, and nothing else changes', function () {
    placeDevice(Socket::skip(1)->first());

    expect(app(SaveShopMap::class)->handle([])->all())->toBe(['B2'])
        ->and(Socket::count())->toBe(3)
        ->and(Area::count())->toBe(1);
});
