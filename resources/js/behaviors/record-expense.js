import { amountProblem, guardForm } from './forms';

/**
 * «تسجيل مصروف» on the expenses page: a window with the amount, kind, date
 * and note. Checked here first in the same words as the server, which still
 * checks everything.
 */
export function initRecordExpense() {
    const dialog = document.querySelector('[data-record-expense]');
    const form = dialog?.querySelector('[data-expense-form]');

    if (!form) {
        return;
    }

    const amount = form.querySelector('#expense-amount');
    const date = form.querySelector('#expense-date');
    const categories = [...form.querySelectorAll('[data-expense-category]')];

    const open = () => {
        if (!dialog.open) {
            dialog.showModal();
        }

        amount.focus({ preventScroll: true });
    };

    document.querySelectorAll('[data-open-expense]').forEach((button) => button.addEventListener('click', open));
    form.querySelectorAll('[data-expense-cancel]').forEach((button) => button.addEventListener('click', () => dialog.close()));

    // A click on the dimmed backdrop closes it.
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) {
            dialog.close();
        }
    });

    guardForm(form, () => {
        const problem = amountProblem(amount.value, { label: 'المبلغ', empty: 'اكتب مبلغ المصروف.', max: 99999.99 });

        if (problem) {
            return { id: 'expense-amount', message: problem };
        }

        if (!categories.some((category) => category.checked)) {
            return { id: 'expense-category', message: 'اختر نوع المصروف.' };
        }

        if (date.value === '') {
            return { id: 'expense-date', message: 'اختر تاريخ المصروف.' };
        }

        if (date.max && date.value > date.max) {
            return { id: 'expense-date', message: 'لا يمكن تسجيل مصروف بتاريخ لم يأتِ بعد.' };
        }

        return null;
    });

    // After a refused form, reopen it as it was sent.
    if (dialog.dataset.openOnLoad === 'true') {
        setTimeout(open, 0);
    }
}
