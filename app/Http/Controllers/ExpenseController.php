<?php

namespace App\Http\Controllers;

use App\Http\Requests\ExpenseRequest;
use App\Http\Requests\ReverseTransactionRequest;
use App\Models\Expense;
use App\Support\ExpenseTotals;
use App\Support\RepeatGuard;
use App\Support\ReportPeriod;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ExpenseController extends Controller
{
    /**
     * A month's expenses, the latest first, cancelled ones crossed out.
     */
    public function index(Request $request): View|RedirectResponse
    {
        $request->validate(['month' => ['nullable', 'date_format:Y-m']]);

        $month = CarbonImmutable::parse($request->query('month', now()->format('Y-m')).'-01');

        if ($month->isFuture()) {
            return redirect()->route('expenses.index');
        }

        $period = ReportPeriod::month($month);

        return view('expenses.index', [
            'period' => $period,
            'expenses' => Expense::during($period)->with('user')->orderByDesc('spent_on')->orderByDesc('id')->get(),
            'totals' => new ExpenseTotals($period),
            'expenseToken' => (string) Str::uuid(),
            'cancelToken' => (string) Str::uuid(),
        ]);
    }

    public function store(ExpenseRequest $request): RedirectResponse
    {
        $day = CarbonImmutable::parse($request->validated('date'));

        if (! $request->boolean('confirm_repeat')) {
            RepeatGuard::expense($request->validated('category'), $request->validated('amount'), $day, $request->validated('form_token'));
        }

        try {
            $expense = Expense::create([
                ...$request->safe()->only(['category', 'amount', 'note', 'form_token']),
                'spent_on' => $day,
                'user_id' => $request->user()->id,
            ]);
        } catch (UniqueConstraintViolationException) {
            return $this->toMonth($day)->with('status', 'هذا المصروف مسجّل من قبل.');
        }

        return $this->toMonth($day)->with('status', 'سُجّل مصروف '.$expense->amount.' ₪ ('.$expense->categoryName().').');
    }

    public function cancel(ReverseTransactionRequest $request, Expense $expense): RedirectResponse
    {
        if (! $expense->cancel($request->validated('reason'), $request->user())) {
            return $this->toMonth($expense->spent_on)->with('error', 'هذا المصروف ملغى من قبل.');
        }

        return $this->toMonth($expense->spent_on)
            ->with('status', 'أُلغي مصروف '.$expense->amount.' ₪ ('.$expense->categoryName().').');
    }

    /**
     * The page of the month the expense is in, so it is there to see.
     */
    private function toMonth(CarbonInterface $day): RedirectResponse
    {
        return redirect()->route('expenses.index', $day->isCurrentMonth() ? [] : ['month' => $day->format('Y-m')]);
    }
}
