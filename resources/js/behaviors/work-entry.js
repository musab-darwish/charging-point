import { createCustomerPicker } from './customer-picker';
import { clearFieldError, latinDigits, showFieldError, toNumber } from './forms';

const MAX_QUANTITY = 99;

/** Open the window for a device going on an empty socket ({ id, label }); see shop-map.js. */
export let openEntryOnSocket = () => {};

/** Start the window over with work that was said, ready to open; see voice-entry.js. Null on pages without the window. */
export let fillEntry = null;

/**
 * Today's work form, in a dialog: pick a customer, tap items to build the
 * list, then record it (on account, or paid on the spot). Full screen on a
 * phone, a large window on a laptop. Validation still happens on the server.
 */
export function initWorkEntry() {
    const panel = document.querySelector('[data-work-entry]');
    const form = panel?.querySelector('[data-work-form]');

    if (!form) {
        return;
    }

    const saveOnAccount = form.querySelector('[data-save-on-account]');
    const savePaid = form.querySelector('[data-save-paid]');
    const walkInNote = form.querySelector('[data-walk-in-note]');
    const oneTime = form.querySelector('[data-one-time]');
    const oneTimeToggle = oneTime.querySelector('[data-one-time-toggle]');
    const oneTimeFields = oneTime.querySelector('[data-one-time-fields]');

    const errorBox = form.querySelector('[data-entry-error]');
    const pickerRoot = form.querySelector('[data-customer-picker]');

    const showError = (message, focus) => {
        errorBox.querySelector('[data-entry-error-text]').textContent = message;
        errorBox.hidden = false;
        focus?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        focus?.focus({ preventScroll: true });
    };

    const update = () => {
        const chosen = picker.chosen();
        const walkIn = Boolean(chosen?.walkIn);
        const named = walkIn && oneTimeToggle.checked;

        // "For one visit" belongs to the walk-in customer alone. Its fields are
        // only sent while they apply (a disabled field is left out of the form).
        oneTime.hidden = !walkIn;
        oneTimeToggle.disabled = !walkIn;
        oneTimeFields.hidden = !named;
        oneTimeFields.querySelectorAll('input, select').forEach((field) => {
            field.disabled = !named;
        });

        // Only the walk-in customer can't go on account, unless named for one
        // visit; anything else that is missing is explained when a button is pressed.
        saveOnAccount.disabled = walkIn && !named;
        walkInNote.hidden = !walkIn || named;

        if (chosen) {
            pickerRoot.dataset.missing = 'false';
        }

        errorBox.hidden = true;
    };

    // Say what is missing instead of submitting (runs before the submit lock).
    form.addEventListener(
        'submit',
        (event) => {
            const problem = findProblem(form, picker);

            if (!problem) {
                return;
            }

            event.preventDefault();
            event.stopImmediatePropagation();

            if (problem.field === 'items') {
                form.removeAttribute('data-brief');
            }

            if (problem.field === 'customer') {
                pickerRoot.dataset.missing = 'true';
            } else if (problem.field === 'one_time') {
                showFieldError(form, problem.input.id, problem.message);
            } else {
                problem.input?.setAttribute('aria-invalid', 'true');
            }

            showError(problem.message, problem.input);
        },
        { capture: true },
    );

    form.addEventListener('input', (event) => {
        event.target.removeAttribute?.('aria-invalid');

        if (event.target.closest?.('[data-one-time-fields]')) {
            clearFieldError(form, event.target.id);
        }
    });

    // Ticking "for one visit" goes straight to the name.
    oneTimeToggle.addEventListener('change', () => {
        update();

        if (oneTimeToggle.checked) {
            oneTimeFields.querySelector('#one_time_name')?.focus();
        }
    });

    const picker = createCustomerPicker(form, update);
    const cart = createCart(panel, form, update);
    const setSocket = createSocketField(form);
    const modal = createModal(panel, form, picker, setSocket);

    openEntryOnSocket = (socket) => modal.open(socket);

    fillEntry = async ({ lines, customer }) => {
        cart.clear();
        oneTimeToggle.checked = false;
        lines.forEach(({ item, quantity, price }) => cart.addItem(item, { quantity, unitPrice: price }));
        form.toggleAttribute('data-brief', lines.length > 0);
        await picker.find(customer);

        return { addItem: cart.addItem, open: () => modal.open() };
    };

    form.querySelector('[data-show-items]').addEventListener('click', () => form.removeAttribute('data-brief'));

    // An Enter key in a field must never submit the form by surprise.
    form.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && event.target instanceof HTMLInputElement) {
            event.preventDefault();
        }
    });

    form.querySelectorAll('[data-add-item]').forEach((button) => {
        button.addEventListener('click', () => cart.addItem(JSON.parse(button.dataset.addItem)));
    });

    form.querySelector('[data-add-free]')?.addEventListener('click', () => cart.addFree());

    // Digits 1-9 add the matching item, unless typing in a field.
    document.addEventListener('keydown', (event) => {
        const typing = event.target.closest?.('input:not([type="hidden"]), textarea, select');

        if (typing || event.ctrlKey || event.metaKey || event.altKey) {
            return;
        }

        // "+" opens the recording window from the day page.
        if (event.key === '+' && !document.querySelector('dialog[open]')) {
            event.preventDefault();
            modal.open();
            return;
        }

        const tile = /^[1-9]$/.test(event.key) && form.querySelector(`[data-shortcut="${event.key}"]`);

        if (tile && panel.open && document.querySelectorAll('dialog[open]').length === 1) {
            event.preventDefault();
            tile.click();
            tile.focus({ preventScroll: true });
        }
    });

    // "+ إضافة" on a customer's card: start a new entry for them.
    document.querySelectorAll('[data-entry-customer]').forEach((button) => {
        button.addEventListener('click', () => {
            picker.choose(JSON.parse(button.dataset.entryCustomer));
            modal.open();
        });
    });

    restoreOldInput(form, picker, cart);
    update();
}

/**
 * The socket the first device goes on, when the window was opened from the
 * shop map. Its fields are only sent then.
 */
function createSocketField(form) {
    const field = form.querySelector('[data-entry-socket]');
    const id = field.querySelector('[data-entry-socket-id]');

    return (socket) => {
        field.hidden = !socket;
        field.querySelectorAll('input').forEach((input) => (input.disabled = !socket));
        id.value = socket?.id ?? '';
        form.querySelector('[data-entry-socket-label]').textContent = socket ? `على الإبريز ${socket.label}` : '';
    };
}

/**
 * The first thing stopping the form from being recorded, if any.
 */
function findProblem(form, picker) {
    if (!picker.chosen()) {
        return { field: 'customer', message: 'اختر الزبون أولاً.', input: form.querySelector('#entry-customer-search') };
    }

    const oneTimeProblem = findOneTimeProblem(form, picker);

    if (oneTimeProblem) {
        return oneTimeProblem;
    }

    const onSocket = !form.querySelector('[data-entry-socket-id]').disabled;
    const oneTime = form.querySelector('[data-one-time-toggle]');

    if (onSocket && picker.chosen().walkIn && !oneTime.checked) {
        return { field: 'line', message: 'الجهاز على الإبريز يحتاج اسم صاحبه. اختر زبوناً، أو علّم «لمرة واحدة» واكتب اسمه.', input: oneTime };
    }

    const unsettled = form.querySelector('[data-heard-choice] button');

    if (unsettled) {
        return { field: 'choice', message: 'حدّد الصنف المقصود من الخيارات، أو تجاهله.', input: unsettled };
    }

    const lines = [...form.querySelectorAll('[data-line]')];

    if (lines.length === 0) {
        return { field: 'items', message: 'أضف صنفاً واحداً على الأقل.', input: form.querySelector('[data-add-item], [data-add-free]') };
    }

    const devices = [...form.querySelectorAll('[data-item-category="charging"] [data-add-item]')];

    if (onSocket && !lines.some((line) => devices.some((item) => String(JSON.parse(item.dataset.addItem).id) === line.dataset.itemId))) {
        return { field: 'items', message: 'أضف الجهاز الذي على الإبريز من أصناف الشحن.', input: devices[0] };
    }

    for (const line of lines) {
        const description = line.querySelector('[data-field="description"]');

        if (description.type !== 'hidden' && !/\p{L}/u.test(description.value)) {
            return { field: 'line', message: 'اكتب وصفاً للبند بالكلمات، مثل: طحن سكر.', input: description };
        }

        const price = line.querySelector('[data-field="unit_price"]');

        if (!(toNumber(price.value) > 0)) {
            return { field: 'line', message: 'اكتب سعر كل بند، أكبر من صفر.', input: price };
        }
    }

    return null;
}

/**
 * A walk-in named for one visit needs a name in letters, and a phone (if
 * one is typed) the usual shape. Same words as the server's messages.
 */
function findOneTimeProblem(form, picker) {
    const toggle = form.querySelector('[data-one-time-toggle]');

    if (!picker.chosen()?.walkIn || !toggle.checked) {
        return null;
    }

    const name = form.querySelector('#one_time_name');

    if (name.value.trim() === '') {
        return { field: 'one_time', message: 'اكتب اسم الزبون ليُعرف عند استلام غرضه.', input: name };
    }

    if (!/\p{L}/u.test(name.value) || name.value.trim().length < 2) {
        return { field: 'one_time', message: 'اكتب اسم الزبون بالحروف.', input: name };
    }

    const phone = form.querySelector('#one_time_phone');
    const digits = latinDigits(phone.value).replace(/\D/g, '');

    if (digits !== '' && !/^0?5\d{8}$/.test(digits)) {
        return { field: 'one_time', message: 'رقم الجوال غير صحيح. اكتبه هكذا: 0599123456', input: phone };
    }

    return null;
}

/**
 * The list of items being recorded, with quantity and price per line. Its
 * fields are sent under `name`; `panel` holds the template of a line.
 */
export function createCart(panel, form, onChange, name = 'items') {
    const list = form.querySelector('[data-cart]');
    const empty = form.querySelector('[data-cart-empty]');
    const totalEl = form.querySelector('[data-cart-total]');
    const template = panel.querySelector('[data-line-template]');
    let nextIndex = 0;

    const recalculate = () => {
        let total = 0;

        list.querySelectorAll('[data-line]').forEach((line) => {
            const quantity = toNumber(line.querySelector('[data-field="quantity"]').value) || 0;
            const price = toNumber(line.querySelector('[data-field="unit_price"]').value) || 0;
            const lineTotal = Math.round(quantity * price * 100) / 100;

            line.querySelector('[data-line-total]').textContent = lineTotal.toFixed(2);
            total += lineTotal;
        });

        totalEl.textContent = total.toFixed(2);
        empty.hidden = list.children.length > 0;
        onChange();
    };

    const addLine = ({ id = null, name: itemName = '', price = null, description = null, quantity = 1, unitPrice = null }) => {
        const line = template.content.firstElementChild.cloneNode(true);
        const index = nextIndex++;
        const field = (key) => line.querySelector(`[data-field="${key}"]`);

        line.querySelectorAll('[data-field]').forEach((input) => {
            input.name = `${name}[${index}][${input.dataset.field}]`;
        });

        field('price_item_id').value = id ?? '';
        field('quantity').value = quantity;
        field('unit_price').value = unitPrice ?? price ?? '';

        const nameEl = line.querySelector('[data-line-name]');
        const descriptionInput = field('description');

        if (id) {
            nameEl.textContent = itemName;
            descriptionInput.type = 'hidden';
            descriptionInput.value = itemName;
        } else {
            nameEl.remove();
            descriptionInput.value = description ?? '';
        }

        line.dataset.itemId = id ?? '';

        const setQuantity = (value) => {
            field('quantity').value = Math.min(MAX_QUANTITY, Math.max(1, value));
            recalculate();
        };

        line.querySelector('[data-qty-up]').addEventListener('click', () => setQuantity((toNumber(field('quantity').value) || 1) + 1));
        line.querySelector('[data-qty-down]').addEventListener('click', () => setQuantity((toNumber(field('quantity').value) || 1) - 1));
        field('quantity').addEventListener('input', recalculate);
        field('unit_price').addEventListener('input', recalculate);
        line.querySelector('[data-remove-line]').addEventListener('click', () => {
            line.remove();
            recalculate();
        });

        list.append(line);
        recalculate();

        return line;
    };

    const addItem = (item, { quantity = 1, unitPrice = null } = {}) => {
        // Not on the price list («طحن سكر»): a line of its own.
        if (!item.id) {
            addLine({ description: item.name, quantity, unitPrice });
            return;
        }

        // Tapping the same item again raises its quantity.
        const existing = [...list.querySelectorAll('[data-line]')].find(
            (line) => line.dataset.itemId === String(item.id),
        );

        if (existing) {
            const field = existing.querySelector('[data-field="quantity"]');
            field.value = Math.min(MAX_QUANTITY, (toNumber(field.value) || 1) + quantity);
            recalculate();
            existing.classList.remove('animate-rise');
            void existing.offsetWidth;
            existing.classList.add('animate-rise');
            return;
        }

        const line = addLine({ ...item, quantity: Math.min(MAX_QUANTITY, quantity), unitPrice });

        // An item without a fixed price asks for one right away.
        if (item.price === null && unitPrice === null) {
            line.querySelector('[data-field="unit_price"]').focus();
        }
    };

    const addFree = () => addLine({}).querySelector('[data-field="description"]').focus();

    const clear = () => {
        list.replaceChildren();
        recalculate();
    };

    /** The lines as they are now, to put in another cart. */
    const lines = () =>
        [...list.querySelectorAll('[data-line]')].map((line) => {
            const value = (key) => line.querySelector(`[data-field="${key}"]`).value;

            return { id: Number(value('price_item_id')) || null, name: value('description'), description: value('description'), quantity: toNumber(value('quantity')) || 1, unitPrice: value('unit_price') };
        });

    return { addItem, addFree, addLine, clear, lines, count: () => list.children.length };
}

/**
 * The recording dialog: opened by "تسجيل شغل", the "+" key or a card's
 * "إضافة". Closing keeps what was entered, so reopening carries on.
 */
function createModal(dialog, form, picker, setSocket) {
    const open = (socket = null) => {
        setSocket(socket);

        if (!dialog.open) {
            dialog.showModal();
        }

        document.documentElement.classList.add('overflow-hidden');

        // Start where the work starts: the customer, or the items once one is chosen.
        const start = picker.chosen()
            ? form.querySelector('[data-add-item], [data-add-free]')
            : form.querySelector('#entry-customer-search');
        start?.focus({ preventScroll: true });
    };

    dialog.addEventListener('close', () => document.documentElement.classList.remove('overflow-hidden'));

    // A click on the dimmed backdrop (laptop) closes it.
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) {
            dialog.close();
        }
    });

    document.querySelectorAll('[data-open-entry]').forEach((button) => button.addEventListener('click', () => open()));
    dialog.querySelector('[data-close-entry]')?.addEventListener('click', () => dialog.close());

    // After a validation error, show the form again with what was sent
    // (once the old input has been put back).
    if (dialog.dataset.openOnLoad === 'true') {
        setTimeout(() => open(JSON.parse(form.dataset.old || '{}').socket), 0);
    }

    return { open };
}

/**
 * After a validation error, rebuild the form as it was sent.
 */
function restoreOldInput(form, picker, cart) {
    const old = JSON.parse(form.dataset.old || '{}');

    if (old.customer) {
        picker.choose(old.customer);
    } else if (old.newCustomer) {
        picker.choose({ isNew: true, name: old.newCustomer });
    }

    Object.values(old.items ?? {}).forEach((item) => {
        const button = item.price_item_id ? form.querySelector(`[data-add-item*='"id":${Number(item.price_item_id)},']`) : null;
        const known = button ? JSON.parse(button.dataset.addItem) : null;

        cart.addLine({
            id: item.price_item_id || null,
            name: known?.name ?? item.description,
            price: known?.price ?? null,
            description: item.description,
            quantity: item.quantity || 1,
            unitPrice: item.unit_price,
        });
    });
}
