<?php

use App\Models\Area;
use App\Models\Customer;
use App\Models\Device;
use App\Models\PriceItem;
use App\Models\Socket;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->owner = User::factory()->owner()->create();
    $this->worker = User::factory()->create();
    $this->item = PriceItem::factory()->create(['name' => 'باور', 'category' => 'charging', 'price' => '3.00']);
});

function strip(string $prefix, int $count, int $row = 0, ?int $id = null): array
{
    return ['id' => $id, 'prefix' => $prefix, 'sockets' => array_map(fn ($n) => ['number' => $n, 'col' => $n, 'row' => $row], range(1, $count))];
}

function saveMap(array ...$strips)
{
    return test()->actingAs(test()->owner)->put(route('sockets.update'), [
        'map' => json_encode([['id' => Area::first()?->id, 'name' => 'الطابق الأول', 'strips' => $strips]]),
    ]);
}

function leaveDevice(array $overrides = [])
{
    return test()->actingAs(test()->worker)->post(route('devices.store'), [
        'new_customer_name' => 'محمد النجار', 'price_item_id' => test()->item->id, 'unit_price' => '3',
        'socket_id' => Socket::first()?->id, 'form_token' => (string) Str::uuid(), ...$overrides,
    ]);
}

test('only the owner draws the shop, and everyone uses it', function () {
    $this->actingAs($this->worker);
    $this->get(route('sockets.edit'))->assertForbidden();
    $this->put(route('sockets.update'), ['map' => '[]'])->assertForbidden();
    $this->get(route('sockets.index'))->assertOk()->assertSee('لم يُرسم المحل بعد')->assertDontSee(route('sockets.edit'));

    saveMap(strip('B', 3))->assertRedirect(route('sockets.index'))->assertSessionHasNoErrors();

    $this->get(route('sockets.edit'))->assertOk()->assertSee('&quot;number&quot;:3', false);
    $this->actingAs($this->worker)->get(route('sockets.index'))->assertOk()->assertSee('B3: فارغ');
});

test('a drawing with two sockets of one name or place is refused', function () {
    saveMap(strip('b', 2), strip('B', 2, row: 1))->assertSessionHasErrors(['map' => 'الإبريز B1 مكرر. أعطِ كل مشترك حرفاً مختلفاً.']);
    saveMap(strip('A', 2), strip('B', 2))->assertSessionHasErrors(['map' => 'الإبريزان A1 وB1 في المكان نفسه.']);
    saveMap(strip('B1', 2))->assertSessionHasErrors();
    saveMap(['id' => null, 'prefix' => 'B', 'sockets' => [['number' => 1, 'col' => 40, 'row' => 0]]])->assertSessionHasErrors();
    $this->put(route('sockets.update'), ['map' => 'nonsense'])->assertSessionHasErrors();

    expect(Socket::count())->toBe(0);
});

test('a device shows on its socket with whose it is', function () {
    saveMap(strip('B', 3));

    leaveDevice(['note' => 'أسود كبير', 'unit_price' => '٣'])
        ->assertRedirect(route('sockets.index'))
        ->assertSessionHas('status', 'باور (أسود كبير) باسم محمد النجار على الإبريز B1، وسُجّل 3.00 ₪ على حسابه.');

    expect(Customer::where('name', 'محمد النجار')->sole()->balance())->toBe('3.00');
    $this->get(route('sockets.index'))->assertOk()->assertSee('B1: باور (أسود كبير) باسم محمد النجار');
    $this->get(route('day.today'))->assertOk()->assertSee('محمد النجار');
});

test('a taken socket adds neither a customer nor a charge', function () {
    saveMap(strip('B', 3));
    leaveDevice();

    leaveDevice(['new_customer_name' => 'سعيد'])->assertSessionHas('error');

    expect(Device::count())->toBe(1)
        ->and(Customer::where('name', 'سعيد')->exists())->toBeFalse()
        ->and(Transaction::count())->toBe(1);
});

test('the same form sent twice leaves one device', function () {
    $token = (string) Str::uuid();
    leaveDevice(['form_token' => $token, 'socket_id' => null]);
    leaveDevice(['form_token' => $token, 'socket_id' => null])->assertSessionHas('status', 'هذا الجهاز مسجّل من قبل.');

    expect(Device::count())->toBe(1);
});

test('a device needs a named owner, a charging item and a price', function () {
    leaveDevice(['new_customer_name' => '', 'customer_id' => Customer::walkIn()->id])->assertSessionHasErrors('customer_id');
    leaveDevice(['price_item_id' => PriceItem::factory()->create(['category' => 'drink'])->id])->assertSessionHasErrors('price_item_id');
    leaveDevice(['unit_price' => '0'])->assertSessionHasErrors(['unit_price' => 'السعر يجب أن يكون أكبر من صفر.']);

    expect(Device::count())->toBe(0)->and(Transaction::count())->toBe(0);
});

test('a one-time customer can share a regular name', function () {
    Customer::factory()->create(['name' => 'محمد النجار']);

    leaveDevice(['socket_id' => null])->assertSessionHasErrors('new_customer_name');
    leaveDevice(['socket_id' => null, 'one_time' => '1'])->assertSessionHasNoErrors();

    expect(Device::sole()->customer->is_one_time)->toBeTrue();
});

test('from the socket to its owner, paid', function () {
    saveMap(strip('B', 2));
    leaveDevice();
    $device = Device::sole();
    [$first, $second] = Socket::all();

    $this->patch(route('devices.move', $device), ['socket_id' => $second->id])->assertSessionHas('status');
    expect($device->fresh()->socket_id)->toBe($second->id);

    $this->patch(route('devices.ready', $device))->assertSessionHas('status');
    $this->get(route('sockets.index'))->assertOk()->assertSee('B2: فارغ')->assertSee('جاهز للاستلام');

    $pickUp = ['pay_now' => '1', 'form_token' => (string) Str::uuid()];
    $this->post(route('devices.pickup', $device), $pickUp)->assertSessionHas('status', 'سُلّم باور باسم محمد النجار، ودفع 3.00 ₪.');
    $this->post(route('devices.pickup', $device), $pickUp)->assertSessionHas('status', 'سُلّم هذا الجهاز من قبل، ولم يُسجَّل شيء جديد.');
    expect($device->customer->balance())->toBe('0.00')->and(Transaction::count())->toBe(2);

    $this->get(route('sockets.index'))->assertOk()->assertSee('استُلمت اليوم (1)');
    $this->patch(route('devices.put-back', $device))->assertSessionHas('status');
    expect($device->fresh()->picked_up_at)->toBeNull();
});

test('the drawing keeps a socket that holds a device', function () {
    saveMap(strip('B', 3));
    leaveDevice(['socket_id' => Socket::where('number', 3)->sole()->id]);
    $id = Area::first()->strips()->sole()->id;

    saveMap(strip('B', 2, id: $id))->assertSessionHas('error', 'على هذه الأباريز أجهزة: B3. أفرغها قبل حذفها أو وصل مشترك بها.');

    expect(Socket::count())->toBe(3);
});

/** Strips in one drawing, by key: a branch says which strip and socket it is plugged into. */
function branch(string $key, ?array $parent, int $count, int $row, string $prefix = '', bool $adapter = false, ?int $id = null): array
{
    return [...strip($prefix, $count, $row, $id), 'key' => $key, 'parent' => $parent ? ['strip' => $parent[0], 'number' => $parent[1]] : null, 'adapter' => $adapter];
}

/** 1 to 20; A plugged into 20 by its cable, C into A5, and a triple adapter on 15. */
function branchedShop(): array
{
    return [
        branch('main', null, 20, 0),
        branch('a', ['main', 20], 6, 2, 'A'),
        branch('c', ['a', 5], 4, 4, 'C'),
        branch('t', ['main', 15], 3, 6, adapter: true),
    ];
}

function socketNamed(string $label): Socket
{
    return Socket::all()->first(fn (Socket $socket) => $socket->label() === $label);
}

test('strips branch off sockets, by cable or as an adapter', function () {
    saveMap(...branchedShop())->assertSessionHasNoErrors()->assertRedirect(route('sockets.index'));

    expect(socketNamed('15-3')->strip->parentSocket->label())->toBe('15')
        ->and(socketNamed('C1')->strip->parentSocket->label())->toBe('A5');

    // 33 sockets, three of them feeding strips.
    $this->get(route('sockets.index'))->assertOk()
        ->assertViewHas('socketCount', 30)
        ->assertSee('15-3: فارغ')->assertSee('C4: فارغ')
        ->assertDontSee('aria-label="A5: فارغ"', false);
});

test('saving the same drawing again keeps every cable', function () {
    saveMap(...branchedShop());
    $before = Socket::orderBy('id')->get()->map->label()->all();
    $map = $this->get(route('sockets.edit'))->viewData('map');

    $this->put(route('sockets.update'), ['map' => json_encode($map)])->assertSessionHasNoErrors();

    expect(Socket::orderBy('id')->get()->map->label()->all())->toBe($before);
});

test('a socket feeding a strip takes no device', function () {
    saveMap(...branchedShop());

    leaveDevice(['socket_id' => socketNamed('15')->id])->assertSessionHasErrors('socket_id');
    leaveDevice(['socket_id' => socketNamed('15-2')->id])->assertSessionHas('status', 'باور باسم محمد النجار على الإبريز 15-2، وسُجّل 3.00 ₪ على حسابه.');

    $this->patch(route('devices.move', Device::sole()), ['socket_id' => socketNamed('20')->id])->assertSessionHas('error');

    expect(Device::sole()->socket->label())->toBe('15-2');
});

test('a socket with a device on it feeds no strip', function () {
    saveMap(branch('main', null, 3, 0));
    leaveDevice(['socket_id' => socketNamed('2')->id]);
    $id = Area::first()->strips()->sole()->id;

    saveMap(branch('main', null, 3, 0, id: $id), branch('t', ['main', 2], 3, 2, adapter: true))
        ->assertSessionHas('error', 'على هذه الأباريز أجهزة: 2. أفرغها قبل حذفها أو وصل مشترك بها.');

    expect(Socket::count())->toBe(3);
});

test('impossible cables are refused', function (Closure $strips) {
    saveMap(...$strips())->assertSessionHasErrors('map');

    expect(Socket::count())->toBe(0);
})->with([
    'two adapters on one socket' => [fn () => [branch('m', null, 3, 0), branch('a', ['m', 1], 2, 2, adapter: true), branch('b', ['m', 1], 2, 4, adapter: true)]],
    'a socket that is not there' => [fn () => [branch('m', null, 3, 0), branch('a', ['m', 9], 2, 2, 'A')]],
    'a strip that is not there' => [fn () => [branch('a', ['gone', 1], 2, 2, 'A')]],
    'a strip into itself' => [fn () => [branch('a', ['a', 1], 2, 2, 'A')]],
    'a circle' => [fn () => [branch('a', ['b', 1], 2, 0, 'A'), branch('b', ['a', 1], 2, 2, 'B')]],
    'an adapter on nothing' => [fn () => [branch('t', null, 3, 0, adapter: true)]],
]);

test('several strips are wired to one socket', function () {
    saveMap(
        branch('m', null, 3, 0),
        branch('b', ['m', 1], 2, 2, 'B'),
        branch('c', ['m', 1], 2, 4, 'C'),
        branch('t', ['m', 1], 2, 6, adapter: true),
    )->assertSessionHasNoErrors();

    expect(socketNamed('1')->branches->map->name()->all())->toBe(['المشترك B', 'المشترك C', 'مثلث']);

    // Nine sockets, one of them feeding the three strips.
    $this->get(route('sockets.index'))->assertOk()
        ->assertViewHas('socketCount', 8)
        ->assertSee('1: موصول به المشترك B، المشترك C، مثلث');

    leaveDevice(['socket_id' => socketNamed('1')->id])->assertSessionHasErrors('socket_id');

    // Saved again as it is, every cable stays.
    $map = $this->actingAs($this->owner)->get(route('sockets.edit'))->viewData('map');
    $this->put(route('sockets.update'), ['map' => json_encode($map)])->assertSessionHasNoErrors();
    expect(socketNamed('1')->branches)->toHaveCount(3);
});

test('the drawing page is not taken for a map to zoom', function () {
    // map-zoom.js looks for data-map: on this page it would stop the scripts and leave it blank.
    $this->actingAs($this->owner)->get(route('sockets.edit'))
        ->assertOk()
        ->assertSee('data-drawn="', false)
        ->assertDontSeeHtml(' data-map=')
        ->assertDontSeeHtml(' data-map ');
});
