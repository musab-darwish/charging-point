import { createCustomerPicker } from './customer-picker';
import { leftToRight } from './search-text';

/**
 * Merging a customer written under a wrong name into the right one: pick who
 * they really are, see the balance the two make together, then confirm.
 */
export function initMergeCustomers() {
    const form = document.querySelector('[data-merge-form]');

    if (!form) {
        return;
    }

    const wrong = JSON.parse(form.dataset.merge);
    const preview = form.querySelector('[data-merge-preview]');
    const phoneNote = form.querySelector('[data-merge-phone]');
    const submit = form.querySelector('[data-merge-submit]');
    const likely = form.querySelector('[data-merge-likely]');

    const picker = createCustomerPicker(form, () => {
        const right = picker.chosen();

        preview.hidden = !right;
        submit.disabled = !right;

        if (likely) {
            likely.hidden = Boolean(right);
        }

        if (!right) {
            return;
        }

        const [text, tone] = balanceOf(Number(wrong.balance) + Number(right.balance));
        const balance = form.querySelector('[data-merge-balance]');
        balance.textContent = text;
        balance.classList.remove('text-debit', 'text-credit', 'text-ink');
        balance.classList.add(tone);
        form.querySelector('[data-merge-into]').textContent = right.name;

        const [note, shown] = phoneAfter(wrong.phone, right.phone);
        phoneNote.textContent = note;
        phoneNote.hidden = !shown;

        form.dataset.confirm = `سينتقل كل ما على «${wrong.name}» إلى «${right.name}»، ثم يختفي اسم «${wrong.name}». لا يمكن التراجع عن ذلك.`;
    });

    form.querySelectorAll('[data-merge-pick]').forEach((button) => {
        button.addEventListener('click', () => picker.choose(JSON.parse(button.dataset.mergePick), { moveOn: true }));
    });
}

function balanceOf(amount) {
    const text = `${Math.abs(amount).toFixed(2)} ₪`;

    if (Math.abs(amount) < 0.005) {
        return ['مسكّر', 'text-ink'];
    }

    return amount > 0 ? [`عليه ${text}`, 'text-debit'] : [`له ${text}`, 'text-credit'];
}

/** One phone is kept: the right name's, or the other's when it has none. */
function phoneAfter(wrong, right) {
    if (!wrong || wrong === right) {
        return ['', false];
    }

    return [right ? `يبقى رقم الجوال ${leftToRight(right)}، ولا ينتقل الرقم ${leftToRight(wrong)}.` : `ينتقل إليه رقم الجوال ${leftToRight(wrong)}.`, true];
}
