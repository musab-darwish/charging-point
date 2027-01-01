<?php

namespace App\Http\Controllers;

use App\Actions\RecordWorkGroup;
use App\Http\Requests\RecordWorkGroupRequest;
use App\Support\WorkDay;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;

class WorkGroupController extends Controller
{
    /**
     * Record the work of several customers at once (said by voice on the day page).
     */
    public function __invoke(RecordWorkGroupRequest $request, RecordWorkGroup $recordGroup): RedirectResponse
    {
        $day = $request->day();

        if ($request->alreadyRecorded()) {
            return $this->recordedBefore($day);
        }

        $orders = $request->orders();
        $recorded = $recordGroup->handle($orders, $day, $request->user(), $request->validated('form_token'), $request->boolean('confirm_repeat'));

        return $recorded
            ? WorkDay::redirect($day)->with('status', $this->summary($orders))
            : $this->recordedBefore($day);
    }

    private function recordedBefore(CarbonImmutable $day): RedirectResponse
    {
        return WorkDay::redirect($day)->with('status', 'هذا الشغل مسجّل من قبل.');
    }

    /**
     * «تم تسجيل شغل 3 زبائن، المجموع 9.00 ₪، منها 2.00 ₪ نقداً.»
     */
    private function summary(array $orders): string
    {
        $total = fn ($orders) => collect($orders)->flatMap(fn (array $order) => $order['items'])
            ->reduce(fn (string $sum, array $item) => bcadd($sum, bcmul($item['unit_price'], (string) $item['quantity'], 2), 2), '0.00');

        $count = collect($orders)->unique(fn (array $order) => $order['customer_id'] ?? $order['new_customer_name'])->count();
        $customers = match (true) {
            $count === 1 => 'زبون واحد',
            $count === 2 => 'زبونين',
            $count <= 10 => $count.' زبائن',
            default => $count.' زبوناً',
        };
        $paid = $total(array_filter($orders, fn (array $order) => $order['pay_now']));

        return 'تم تسجيل شغل '.$customers.'، المجموع '.$total($orders).' ₪'.($paid !== '0.00' ? '، منها '.$paid.' ₪ نقداً.' : '.');
    }
}
