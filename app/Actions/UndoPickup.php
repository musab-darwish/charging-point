<?php

namespace App\Actions;

use App\Models\Device;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Take back a pickup pressed by mistake: the device waits for its owner
 * again, and the cash recorded with that pickup is cancelled. Any other
 * payment of theirs stays.
 */
class UndoPickup
{
    public function __construct(private ReverseTransaction $reverse) {}

    /**
     * @return string|null what was cancelled ("0.00" for nothing), or null when it wasn't handed over
     */
    public function handle(Device $device, User $user): ?string
    {
        return DB::transaction(function () use ($device, $user) {
            // Two phones at once: the second waits here, then finds it already back.
            $device = Device::whereKey($device->id)->lockForUpdate()->firstOrFail();
            $payment = $device->pickupPayment;

            if (! $device->putBack()) {
                return null;
            }

            // It may have been cancelled already, from the customer's page.
            return $payment && $this->reverse->handle($payment, 'تراجع عن تسليم '.$device->label(), $user, (string) Str::uuid())
                ? $payment->amount
                : '0.00';
        });
    }
}
