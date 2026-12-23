<?php

namespace App\Support;

use App\Exceptions\PossibleRepeat;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\FreezeItem;
use App\Models\Transaction;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Two people recording the same thing on two phones, or one entering it again
 * after losing the connection. A form token can't catch these (they are
 * different forms), so the same entry within a few minutes is asked about.
 *
 * Call inside a database transaction. The customer's row is held, so of two
 * entries at the same moment the second one sees the first. The very same form
 * arriving again passes: its token makes the save itself do nothing.
 */
final class RepeatGuard
{
    private const MINUTES = 5;

    /**
     * @param  list<array{price_item_id: int|null, description: string, quantity: int, unit_price: string}>  $items
     *
     * @throws PossibleRepeat when every item was just recorded for this customer
     */
    public static function work(Customer $customer, array $items, CarbonInterface $day, string $formToken): void
    {
        self::hold($customer);

        if (self::sent(Transaction::query(), $formToken)) {
            return;
        }

        $recent = self::recent(Transaction::debits()->counted()->onDay($day)->where('customer_id', $customer->id));
        $left = $recent->sharedLock()->get();
        $last = null;

        foreach ($items as $item) {
            $found = $left->search(fn (Transaction $work) => $work->price_item_id === $item['price_item_id']
                && $work->description === $item['description']
                && $work->quantity === $item['quantity']);

            if ($found === false) {
                return;
            }

            $last = $left->pull($found);
        }

        if ($last) {
            self::ask($last, 'الشغل نفسه لـ«'.$customer->name.'»', 'هل هذا شغل آخر؟');
        }
    }

    /**
     * @throws PossibleRepeat when the same amount was just paid by this customer
     */
    public static function payment(Customer $customer, string $amount, CarbonInterface $day, string $formToken): void
    {
        self::hold($customer);

        if (self::sent(Transaction::query(), $formToken)) {
            return;
        }

        $payment = self::recent(Transaction::credits()->counted()->onDay($day)->where('customer_id', $customer->id)->where('amount', $amount))->sharedLock()->first();

        if ($payment) {
            self::ask($payment, 'دفعة '.$payment->amount.' ₪ من «'.$customer->name.'»', 'هل هذه دفعة أخرى؟');
        }
    }

    /**
     * @throws PossibleRepeat when the same thing was just put in the freezer for this customer
     */
    public static function freezeItem(Customer $customer, string $description, string $formToken): void
    {
        self::hold($customer);

        if (self::sent(FreezeItem::query(), $formToken)) {
            return;
        }

        $item = self::recent(FreezeItem::whereNull('picked_up_at')->where('customer_id', $customer->id)->where('description', $description))->sharedLock()->first();

        if ($item) {
            self::ask($item, 'غرض «'.$description.'» لـ«'.$customer->name.'»', 'هل هذا غرض آخر؟');
        }
    }

    /**
     * @throws PossibleRepeat when the same expense was just recorded
     */
    public static function expense(string $category, string $amount, CarbonInterface $day, string $formToken): void
    {
        if (self::sent(Expense::query(), $formToken)) {
            return;
        }

        $expense = self::recent(Expense::whereNull('cancelled_at')->where('category', $category)->where('amount', $amount)->whereDate('spent_on', $day))->first();

        if ($expense) {
            self::ask($expense, 'مصروف '.$expense->amount.' ₪ ('.$expense->categoryName().')', 'هل هذا مصروف آخر؟');
        }
    }

    private static function hold(Customer $customer): void
    {
        Customer::whereKey($customer->id)->lockForUpdate()->first();
    }

    /**
     * Read with a lock, to see what was saved while waiting for the customer.
     */
    private static function sent(Builder $query, string $formToken): bool
    {
        return $query->where('form_token', $formToken)->sharedLock()->first() !== null;
    }

    private static function recent(Builder $query): Builder
    {
        return $query->with('user')->where('created_at', '>=', now()->subMinutes(self::MINUTES))->latest('id');
    }

    private static function ask(Model $entry, string $what, string $question): never
    {
        throw new PossibleRepeat('سُجّل '.$what.' '.$entry->created_at->diffForHumans().' ('.$entry->user->name.'). '.$question);
    }
}
