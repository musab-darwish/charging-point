<?php

use App\Models\Customer;
use App\Models\Expense;
use App\Models\Transaction;
use App\Models\User;
use App\Support\ExpenseTotals;
use App\Support\Report;
use App\Support\ReportPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-23 14:00'));
    $this->owner = User::factory()->owner()->create();
});

function expenseForm(array $overrides = []): array
{
    return ['amount' => '120', 'category' => 'power', 'date' => '2026-12-23', 'note' => '', 'form_token' => (string) Str::uuid(), ...$overrides];
}

test('only the owner opens, records or cancels expenses', function () {
    $worker = User::factory()->create();
    $expense = Expense::factory()->create();

    $this->actingAs($worker);
    $this->get(route('expenses.index'))->assertForbidden();
    $this->post(route('expenses.store'), expenseForm())->assertForbidden();
    $this->post(route('expenses.cancel', $expense), ['reason' => 'سُجّل بالخطأ', 'form_token' => (string) Str::uuid()])->assertForbidden();
    $this->get(route('customers.index'))->assertDontSee(route('expenses.index'));

    expect(Expense::count())->toBe(1)->and($expense->fresh()->isCancelled())->toBeFalse();
});

test('an expense is recorded and touches no customer balance', function () {
    $this->actingAs($this->owner)->post(route('expenses.store'), expenseForm(['amount' => '٤٥٫٥', 'note' => '  اشتراك   المولد ']))
        ->assertRedirect(route('expenses.index'))
        ->assertSessionHas('status', 'سُجّل مصروف 45.50 ₪ (الكهرباء والاشتراك).');

    $expense = Expense::sole();

    expect($expense->amount)->toBe('45.50')
        ->and($expense->note)->toBe('اشتراك المولد')
        ->and($expense->spent_on->toDateString())->toBe('2026-12-23')
        ->and($expense->user_id)->toBe($this->owner->id)
        ->and(Transaction::count())->toBe(0);
});

test('an old expense goes to its own month', function () {
    $this->actingAs($this->owner)->post(route('expenses.store'), expenseForm(['date' => '2026-11-10', 'note' => 'فاتورة قديمة']))
        ->assertRedirect(route('expenses.index', ['month' => '2026-11']));

    $this->get(route('expenses.index'))->assertOk()->assertDontSee('فاتورة قديمة');
    $this->get(route('expenses.index', ['month' => '2026-11']))->assertSeeInOrder(['نوفمبر 2026', '120.00', 'فاتورة قديمة']);
});

test('the same form sent twice is recorded once', function () {
    $form = expenseForm();

    $this->actingAs($this->owner)->post(route('expenses.store'), $form);
    $this->post(route('expenses.store'), $form)->assertSessionHas('status', 'هذا المصروف مسجّل من قبل.');

    expect(Expense::count())->toBe(1);
});

test('wrong values are refused in plain words', function (array $change, string $field, string $message) {
    $this->actingAs($this->owner)->post(route('expenses.store'), expenseForm($change))->assertSessionHasErrors([$field => $message]);

    expect(Expense::count())->toBe(0);
})->with([
    'no amount' => [['amount' => ''], 'amount', 'اكتب مبلغ المصروف.'],
    'zero' => [['amount' => '0'], 'amount', 'المبلغ يجب أن يكون أكبر من صفر.'],
    'not a number' => [['amount' => 'مئة'], 'amount', 'اكتب المبلغ بالأرقام، مثل 3 أو 2.50.'],
    'no category' => [['category' => ''], 'category', 'اختر نوع المصروف.'],
    'unknown category' => [['category' => 'gift'], 'category', 'اختر نوع المصروف.'],
    'tomorrow' => [['date' => '2026-12-24'], 'date', 'لا يمكن تسجيل مصروف بتاريخ لم يأتِ بعد.'],
]);

test('a cancelled expense stays listed with its reason but no longer counts', function () {
    $expense = Expense::factory()->create(['amount' => '70.00']);
    $cancel = fn (string $reason) => $this->actingAs($this->owner)
        ->post(route('expenses.cancel', $expense), ['reason' => $reason, 'form_token' => (string) Str::uuid()]);

    $cancel('')->assertSessionHasErrors('reason');
    $cancel('المبلغ خطأ')->assertSessionHas('status');
    $cancel('سبب آخر')->assertSessionHas('error', 'هذا المصروف ملغى من قبل.');

    expect($expense->fresh()->cancel_reason)->toBe('المبلغ خطأ')
        ->and($expense->fresh()->cancelled_by)->toBe($this->owner->id)
        ->and((new ExpenseTotals(ReportPeriod::month(today())))->total)->toBe('0.00');

    $this->get(route('expenses.index'))->assertOk()->assertSee('أُلغي: المبلغ خطأ')->assertSee('70.00');
});

test('a month counts its first and last day, and not its neighbours', function () {
    foreach (['2026-10-31' => '100', '2026-11-01' => '1', '2026-11-30' => '2', '2026-12-01' => '100'] as $day => $amount) {
        Expense::factory()->create(['spent_on' => $day, 'amount' => $amount]);
    }

    expect((new ExpenseTotals(ReportPeriod::month(CarbonImmutable::parse('2026-11-15'))))->total)->toBe('3.00');
});

test('equipment is left out of the profit but not of the money in hand', function () {
    $customer = Customer::factory()->create();
    Transaction::factory()->for($customer)->debit('500.00')->create();
    Transaction::factory()->for($customer)->credit('300.00')->create();
    Expense::factory()->create(['amount' => '120.50']);
    Expense::factory()->create(['amount' => '1000.00', 'category' => Expense::EQUIPMENT]);

    $report = new Report(ReportPeriod::month(today()));

    expect($report->expenses->running)->toBe('120.50')
        ->and($report->expenses->equipment)->toBe('1000.00')
        ->and($report->profit)->toBe('379.50')
        ->and($report->inHand)->toBe('-820.50');
});

test('the profit shows in the month\'s report, not the week\'s', function () {
    Expense::factory()->create(['amount' => '33.00']);

    $this->actingAs($this->owner);
    $this->get(route('reports.index'))->assertSee('الباقي بيدك')->assertSee('33.00');
    $this->get(route('reports.index', ['period' => 'week']))->assertOk()->assertDontSee('الباقي بيدك');
});
