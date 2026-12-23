<?php

namespace App\Http\Controllers;

use App\Models\PriceItem;
use App\Models\Transaction;
use App\Support\Report;
use App\Support\ReportPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReportController extends Controller
{
    /**
     * A week's or a month's report, the current month unless asked otherwise.
     */
    public function index(Request $request): View|RedirectResponse
    {
        $request->validate([
            'period' => ['nullable', 'in:week,month'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $kind = $request->query('period', ReportPeriod::MONTH);
        $day = CarbonImmutable::parse($request->query('date', 'today'));

        if ($day->isFuture()) {
            return redirect()->route('reports.index', ['period' => $kind]);
        }

        $period = $kind === ReportPeriod::WEEK ? ReportPeriod::week($day) : ReportPeriod::month($day);
        $report = new Report($period);
        $topItems = $report->topItems();

        $first = Transaction::dailyWork()->counted()->min('occurred_at');
        $firstDay = $first ? CarbonImmutable::parse($first)->startOfDay() : null;

        return view('reports.index', [
            'report' => $report,
            'period' => $period,
            'topItems' => $topItems,
            'itemNames' => PriceItem::whereKey($topItems->pluck('price_item_id'))->pluck('name', 'id'),
            'hasPrevious' => $firstDay?->lt($period->start) ?? false,
            // Days from before anything was recorded would make the comparison unfair.
            'canCompare' => $firstDay?->lte($period->comparison()->start) ?? false,
        ]);
    }
}
