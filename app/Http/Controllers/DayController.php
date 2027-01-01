<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Device;
use App\Models\PaymentAccount;
use App\Models\PriceItem;
use App\Models\Socket;
use App\Support\BackupStatus;
use App\Support\DaySheet;
use App\Support\ShopMap;
use App\Support\UnplacedDevices;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

class DayController extends Controller
{
    /**
     * Today's work: the main screen.
     */
    public function today(): View
    {
        return $this->render(CarbonImmutable::today());
    }

    /**
     * An earlier day, like turning back the pages of the daily notebook.
     */
    public function show(string $date): View|RedirectResponse
    {
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date);

        abort_unless($day && $day->format('Y-m-d') === $date, 404);

        if ($day->isToday() || $day->isFuture()) {
            return redirect()->route('day.today');
        }

        return $this->render($day);
    }

    private function render(CarbonImmutable $day): View
    {
        $sheet = new DaySheet($day);

        // Devices are put on the map on the day they came, once the shop is drawn.
        $unplaced = $day->isToday() && Socket::exists() ? UnplacedDevices::on($sheet) : collect();

        return view('day.show', [
            'sheet' => $sheet,
            'backup' => $day->isToday() && Gate::allows('see-backups') ? BackupStatus::current() : null,
            'unplaced' => $unplaced,
            'shopMap' => $unplaced->isNotEmpty() ? new ShopMap : null,
            'onSockets' => $unplaced->isNotEmpty() ? Device::whereNotNull('socket_id')->with('customer')->get()->keyBy('socket_id') : collect(),
            'priceGroups' => PriceItem::active()->ordered()->get()->groupBy('category'),
            'walkIn' => Customer::walkIn(),
            'workToken' => (string) Str::uuid(),
            'groupToken' => (string) Str::uuid(),
            'saleToken' => (string) Str::uuid(),
            'paymentToken' => (string) Str::uuid(),
            'reverseToken' => (string) Str::uuid(),
            'paymentAccounts' => PaymentAccount::active()->ordered()->get(),
        ]);
    }
}
