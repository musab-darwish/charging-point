<?php

namespace App\Actions;

use App\Models\Device;
use App\Models\Transaction;
use App\Models\User;
use App\Support\DeviceDues;
use Illuminate\Support\Facades\DB;

/**
 * Give a device back to its owner, and when they pay for it then ("استُلم
 * وواصل"), record the cash.
 */
class HandOverDevice
{
    public function __construct(private RecordPayment $recordPayment) {}

    /**
     * @return string|null what was paid ("0.00" for nothing), or null when it was already handed over
     */
    public function handle(Device $device, bool $payNow, User $user, string $formToken): ?string
    {
        return DB::transaction(function () use ($device, $payNow, $user, $formToken) {
            if (! $device->pickUp($user)) {
                return null;
            }

            $due = $payNow ? DeviceDues::for(collect([$device]))->first() : '0.00';

            if (bccomp($due, '0', 2) > 0 && $this->recordPayment->handle($device->customer, $due, now(), $user, $formToken)) {
                // Undoing the pickup cancels this payment (UndoPickup).
                $device->forceFill(['pickup_payment_id' => Transaction::where('form_token', $formToken)->value('id')])->save();
            }

            return $due;
        });
    }
}
