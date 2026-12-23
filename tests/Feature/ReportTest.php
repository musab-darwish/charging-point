<?php

use App\Actions\ReverseTransaction;
use App\Models\Customer;
use App\Models\PriceItem;
use App\Models\Transaction;
use App\Models\User;
use App\Support\DaySheet;
use App\Support\Report;
use App\Support\ReportPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

// A Wednesday, in a week that began on Saturday the 19th.
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-23 14:00'));
    $this->customer = Customer::factory()->create();
});

function worked(string $amount, string $at, array $more = []): Transaction
{
    return Transaction::factory()->for(test()->customer)->debit($amount)->create(['occurred_at' => $at, ...$more]);
}

function paid(string $amount, string $at, array $more = []): Transaction
{
    return Transaction::factory()->for(test()->customer)->credit($amount)->create(['occurred_at' => $at, ...$more]);
}

function thisWeek(): Report
{
    return new Report(ReportPeriod::week(today()));
}

test('a week runs from Saturday to Friday', function () {
    foreach (['2026-12-19', '2026-12-23', '2026-12-25'] as $day) {
        $week = ReportPeriod::week(CarbonImmutable::parse($day));

        expect($week->start->toDateTimeString())->toBe('2026-12-19 00:00:00')
            ->and($week->end->toDateTimeString())->toBe('2026-12-25 23:59:59')
            ->and($week->days())->toHaveCount(7);
    }

    expect($week->previous()->start->toDateString())->toBe('2026-12-12')
        ->and($week->next()->start->toDateString())->toBe('2026-12-26');
});

test('months follow each other whatever their length', function () {
    $march = ReportPeriod::month(CarbonImmutable::parse('2026-03-31'));

    expect($march->days())->toHaveCount(31)
        ->and($march->previous()->start->toDateString())->toBe('2026-02-01')
        ->and($march->previous()->days())->toHaveCount(28)
        ->and($march->next()->start->toDateString())->toBe('2026-04-01');
});

test('an unfinished period is compared with as many days of the one before', function () {
    expect(ReportPeriod::month(today())->comparison()->end->toDateTimeString())->toBe('2026-11-23 23:59:59')
        ->and(ReportPeriod::week(today())->comparison()->end->toDateString())->toBe('2026-12-16');
});

test('a finished period is compared with the whole one before', function () {
    $november = ReportPeriod::month(CarbonImmutable::parse('2026-11-10'));

    expect($november->comparison()->start->toDateString())->toBe('2026-10-01')
        ->and($november->comparison()->end->toDateString())->toBe('2026-10-31');
});

test('the comparison never runs past the end of a shorter month', function () {
    $this->travelTo(CarbonImmutable::parse('2026-03-30 10:00'));

    expect(ReportPeriod::month(today())->comparison()->end->toDateString())->toBe('2026-02-28');
});

test('it adds up work, payments by method, and how debts changed', function () {
    worked('10.50', '2026-12-19 00:00:00');
    worked('4.25', '2026-12-23 13:00');
    paid('3.00', '2026-12-20 10:00');
    paid('5.00', '2026-12-21 10:00', ['method' => Transaction::TRANSFER]);
    paid('2.00', '2026-12-21 11:00', ['method' => Transaction::TRANSFER])->verify();

    $report = thisWeek();

    expect($report->work)->toBe('14.75')
        ->and($report->paid)->toBe('10.00')
        ->and($report->cash)->toBe('3.00')
        ->and($report->transfers)->toBe('7.00')
        ->and($report->awaiting)->toBe('5.00')
        ->and($report->debtChange)->toBe('4.75');
});

test('debts shrink when more is paid than worked', function () {
    worked('2.00', '2026-12-20 10:00');
    paid('9.00', '2026-12-20 11:00');

    expect(thisWeek()->debtChange)->toBe('-7.00');
});

test('only the period itself counts, to its last second', function () {
    worked('100.00', '2026-12-18 23:59:59');
    worked('1.00', '2026-12-25 23:59:59');
    worked('100.00', '2026-12-26 00:00:00');

    expect(thisWeek()->work)->toBe('1.00');
});

test('cancelled movements and balances from the notebook are left out', function () {
    $user = User::factory()->create();
    worked('6.00', '2026-12-21 10:00');
    worked('50.00', '2026-12-21 10:00', ['category' => Transaction::OPENING]);
    $wrongItem = worked('30.00', '2026-12-21 10:00');
    $wrongPayment = paid('20.00', '2026-12-21 12:00', ['method' => Transaction::TRANSFER]);

    foreach ([$wrongItem, $wrongPayment] as $wrong) {
        app(ReverseTransaction::class)->handle($wrong, 'خطأ', $user, (string) Str::uuid());
    }

    $report = thisWeek();

    expect($report->work)->toBe('6.00')
        ->and($report->paid)->toBe('0.00')
        ->and($report->awaiting)->toBe('0.00')
        ->and($report->categories->all())->toBe(['charging' => '6.00']);
});

test('every day is listed, and matches that day\'s own page', function () {
    $user = User::factory()->create();
    worked('6.00', '2026-12-19 09:00');
    worked('1.50', '2026-12-21 10:00');
    worked('8.00', '2026-12-21 10:00', ['category' => Transaction::OPENING]);
    paid('4.00', '2026-12-21 18:00');
    app(ReverseTransaction::class)->handle(worked('9.00', '2026-12-21 11:00'), 'خطأ', $user, (string) Str::uuid());

    $report = thisWeek();

    expect($report->days)->toHaveCount(7);

    foreach ($report->days as $day) {
        $sheet = new DaySheet($day->day);

        expect([$day->work, $day->paid])->toBe([$sheet->work, $sheet->paid]);
    }
});

test('work is split by category, highest first', function () {
    worked('2.00', '2026-12-20 10:00');
    worked('9.00', '2026-12-20 10:00', ['category' => 'freezing']);
    worked('10.00', '2026-12-21 10:00', ['category' => 'drink']);
    worked('3.00', '2026-12-22 10:00');

    expect(thisWeek()->categories->all())->toBe(['drink' => '10.00', 'freezing' => '9.00', 'charging' => '5.00']);
});

test('the totals before stop at the same point of the week', function () {
    worked('7.00', '2026-12-16 20:00');
    paid('2.00', '2026-12-12 09:00');
    worked('40.00', '2026-12-17 09:00');

    $report = thisWeek();

    expect($report->workBefore)->toBe('7.00')
        ->and($report->paidBefore)->toBe('2.00');
});

test('a quiet period is all zeros', function () {
    $report = thisWeek();

    expect([$report->work, $report->paid, $report->cash, $report->transfers, $report->awaiting, $report->debtChange, $report->workBefore])
        ->each->toBe('0.00')
        ->and($report->categories)->toBeEmpty();
});

test('the items that brought in the most come first', function () {
    [$phone, $laptop, $water] = PriceItem::factory()->count(3)->create();

    worked('2.00', '2026-12-20 10:00', ['price_item_id' => $phone->id, 'quantity' => 2]);
    worked('1.00', '2026-12-21 10:00', ['price_item_id' => $phone->id, 'quantity' => 1]);
    worked('10.00', '2026-12-21 10:00', ['price_item_id' => $laptop->id, 'quantity' => 1]);
    worked('2.50', '2026-12-22 10:00', ['price_item_id' => $water->id, 'quantity' => 5]);
    worked('99.00', '2026-12-22 10:00'); // «بند آخر»: no price item
    worked('99.00', '2026-12-10 10:00', ['price_item_id' => $water->id]); // another week

    $top = thisWeek()->topItems(limit: 2);

    expect($top->pluck('price_item_id')->all())->toBe([$laptop->id, $phone->id])
        ->and((int) $top[1]->times)->toBe(3)
        ->and((float) $top[1]->total)->toBe(3.0);
});
