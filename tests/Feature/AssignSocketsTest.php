<?php

use App\Actions\SaveShopMap;
use App\Models\Customer;
use App\Models\Device;
use App\Models\PriceItem;
use App\Models\Socket;
use App\Models\Transaction;
use App\Models\User;
use App\Support\DeviceDues;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/*
 * Recording work first, then a tap on the socket of each device.
 */

beforeEach(function () {
    $this->worker = User::factory()->create();
    $this->customer = Customer::factory()->create(['name' => 'أحمد']);
    $this->phone = PriceItem::factory()->create(['name' => 'جوال', 'category' => 'charging', 'price' => '1.00']);
    $this->water = PriceItem::factory()->create(['name' => 'مي', 'category' => 'drink', 'price' => '1.00']);
    app(SaveShopMap::class)->handle([['id' => null, 'name' => 'الطابق الأول', 'strips' => [
        ['id' => null, 'prefix' => 'B', 'sockets' => array_map(fn ($n) => ['number' => $n, 'col' => $n, 'row' => 0], range(1, 5))],
    ]]]);
    $this->sockets = Socket::orderBy('number')->pluck('id');
});

function recordPhones(int $phones = 3, array $overrides = []): TestResponse
{
    return test()->actingAs(test()->worker)->post('/work', [
        'date' => now()->format('Y-m-d'), 'customer_id' => test()->customer->id, 'form_token' => (string) Str::uuid(),
        'items' => [
            ['price_item_id' => test()->phone->id, 'description' => 'جوال', 'quantity' => $phones, 'unit_price' => '1.00'],
            ['price_item_id' => test()->water->id, 'description' => 'مي', 'quantity' => 1, 'unit_price' => '1.00'],
        ],
        ...$overrides,
    ]);
}

/** Put the recorded phones on these sockets (by their number on the strip). */
function putOn(int ...$numbers): TestResponse
{
    $work = Transaction::where('category', 'charging')->latest('id')->first()->id;

    return test()->actingAs(test()->worker)->post(route('devices.assign', test()->customer), [
        'placements' => array_map(fn ($number) => ['transaction_id' => $work, 'socket_id' => test()->sockets[$number - 1]], $numbers),
    ]);
}

function stillToPlace(): ?Collection
{
    return test()->actingAs(test()->worker)->get('/')->assertOk()->viewData('unplaced')->get(test()->customer->id);
}

test('after recording, the day page asks where each device went, and not about drinks', function () {
    recordPhones()->assertSessionHas('place', $this->customer->id);

    $this->get('/')->assertOk()->assertSee('أين وضعت الأجهزة؟')->assertSee('data-open-for="'.$this->customer->id.'"', false);

    expect(stillToPlace()->pluck('label')->all())->toBe(['جوال', 'جوال', 'جوال']);
});

test('three phones go on three sockets without charging again', function () {
    recordPhones();

    putOn(1, 2, 3)->assertRedirect('/')->assertSessionHas('status', 'أجهزة أحمد على: B1، B2، B3.');

    expect(Device::count())->toBe(3)
        ->and($this->customer->balance())->toBe('4.00')
        ->and(stillToPlace())->toBeNull();
});

test('some now, the rest later', function () {
    recordPhones();
    putOn(1);

    expect(stillToPlace())->toHaveCount(2);

    putOn(2, 3);

    expect(Device::count())->toBe(3);
});

test('the same choice sent again changes nothing', function () {
    recordPhones();
    putOn(1, 2, 3);

    putOn(1, 2, 3)->assertSessionHas('status');

    expect(Device::count())->toBe(3);
});

test('no more devices than were recorded', function () {
    recordPhones(1);
    putOn(1);

    putOn(2)->assertSessionHas('error')->assertSessionHas('place', $this->customer->id);

    expect(Device::count())->toBe(1);
});

test('a socket taken meanwhile is refused, and the others are kept', function () {
    recordPhones(2);
    $other = Customer::factory()->create();
    $work = Transaction::factory()->for($other)->create(['category' => 'charging', 'description' => 'باور', 'quantity' => 1]);
    $this->post(route('devices.assign', $other), ['placements' => [['transaction_id' => $work->id, 'socket_id' => $this->sockets[0]]]]);

    $mine = Transaction::where('customer_id', $this->customer->id)->where('category', 'charging')->sole()->id;
    $this->post(route('devices.assign', $this->customer), ['placements' => [
        ['transaction_id' => $mine, 'socket_id' => $this->sockets[0]],
        ['transaction_id' => $mine, 'socket_id' => $this->sockets[1]],
    ]])->assertSessionHas('error', fn ($error) => str_contains($error, 'B1') && ! str_contains($error, 'B2'));

    expect(Device::where('customer_id', $this->customer->id)->sole()->socket->label())->toBe('B2');
});

test('only charging work of this customer that still counts can be placed', function (Closure $work) {
    recordPhones();
    $transaction = $work();

    $this->post(route('devices.assign', $this->customer), ['placements' => [['transaction_id' => $transaction, 'socket_id' => $this->sockets[0]]]])->assertSessionHas('error');

    expect(Device::count())->toBe(0);
})->with([
    'a drink' => [fn () => Transaction::where('category', 'drink')->sole()->id],
    'someone else\'s' => [fn () => Transaction::factory()->create(['category' => 'charging', 'quantity' => 1])->id],
    'cancelled work' => [function () {
        $phones = Transaction::where('category', 'charging')->sole();
        test()->post(route('transactions.reverse', $phones), ['reason' => 'سُجّلت بالخطأ', 'form_token' => (string) Str::uuid()]);

        return $phones->id;
    }],
]);

test('each phone of three is handed over for its own price', function () {
    recordPhones();
    putOn(1, 2, 3);
    $devices = Device::with('transaction')->get();

    expect(DeviceDues::for($devices)->unique()->values()->all())->toBe(['1.00']);

    foreach ($devices as $device) {
        $this->post(route('devices.pickup', $device), ['pay_now' => '1', 'form_token' => (string) Str::uuid()]);
    }

    // The water is still to be paid.
    expect($this->customer->balance())->toBe('1.00');
});

test('cancelling the work takes all its devices off the map', function () {
    recordPhones();
    putOn(1, 2, 3);

    $this->post(route('transactions.reverse', Transaction::where('category', 'charging')->sole()), ['reason' => 'سُجّلت بالخطأ', 'form_token' => (string) Str::uuid()]);

    expect(Device::count())->toBe(0);
});

test('the walk-in customer is never asked', function () {
    recordPhones(1, ['customer_id' => Customer::walkIn()->id, 'pay_now' => '1']);

    expect($this->get('/')->viewData('unplaced'))->toBeEmpty();
});

test('nothing is asked while the shop is not drawn', function () {
    Socket::query()->delete();
    recordPhones();

    $this->get('/')->assertOk()->assertDontSee('أين وضعت الأجهزة؟');
});
