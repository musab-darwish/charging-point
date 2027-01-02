import { leftToRight, searchRank } from './search-text';
import { sureCustomer } from './spoken-work';

const SEARCH_WAIT_MS = 200;
const FIND_WAIT_MS = 5000;

/**
 * The customer search: recent customers when empty, matches as you type,
 * the walk-in customer (only where the picker offers one, data-walk-in),
 * and "a new customer" for an unknown name, set apart at the bottom so it is
 * never taken for someone already there. It adds what is in the box when it is
 * tapped, not what the last answer from the server was about. After a pick,
 * focus moves to the picker's data-next (the work form's items by default).
 */
export function createCustomerPicker(form, onChange) {
    const root = form.querySelector('[data-customer-picker]');
    const typedName = () => input.value.trim().replace(/\s+/g, ' ');
    const searchBox = root.querySelector('[data-customer-search]');
    const input = searchBox.querySelector('input');
    const results = root.querySelector('[data-customer-results]');
    const chosenBox = root.querySelector('[data-customer-chosen]');
    const idField = form.querySelector('[data-customer-id]');
    const newField = form.querySelector('[data-new-customer]');
    const walkIn = root.dataset.walkIn ? JSON.parse(root.dataset.walkIn) : null;
    const allowNew = !('noNew' in root.dataset);

    let chosen = null;
    let options = [];
    let active = -1;
    let timer;
    let controller;

    const close = () => {
        results.hidden = true;
        input.setAttribute('aria-expanded', 'false');
    };

    const render = () => {
        results.replaceChildren(
            ...options.flatMap((option, index) => [
                ...(option.close && !options[index - 1]?.close ? [headingElement('أسماء قريبة مما كتبت')] : []),
                optionElement(option, index, index === active),
            ]),
        );

        // Existing customers only: say so instead of offering to add the name.
        if (options.length === 0 && !allowNew && input.value.trim() !== '') {
            results.replaceChildren(noMatchElement());
        }

        results.hidden = results.children.length === 0;
        input.setAttribute('aria-expanded', String(!results.hidden));
    };

    const search = async () => {
        const term = input.value.trim();
        const url = new URL(root.dataset.searchUrl, window.location.origin);

        if (term) {
            url.searchParams.set('q', term);
        }

        controller?.abort();
        controller = new AbortController();

        try {
            const response = await fetch(url, { headers: { Accept: 'application/json' }, signal: controller.signal });
            const customers = await response.json();
            // The server decides whether the name is taken, the same way it would on saving.
            const exact = customers.some((customer) => customer.exact) || walkIn?.name === term;

            options = [
                ...(walkIn && (term === '' || walkIn.name.includes(term)) ? [walkIn] : []),
                ...customers,
                ...(allowNew && typedName() && !exact ? [{ isNew: true, name: typedName() }] : []),
            ];
            // Enter takes the first one, unless it is only a name near what was typed: that takes a look.
            active = options.length && !options[0].close ? 0 : -1;
            render();
        } catch (error) {
            if (error.name !== 'AbortError') {
                close();
            }
        }
    };

    const choose = (customer, { moveOn = false } = {}) => {
        chosen = customer;
        idField.value = customer.isNew ? '' : customer.id;
        newField.value = customer.isNew ? customer.name : '';

        chosenBox.querySelector('[data-chosen-initial]').textContent = customer.isNew ? '+' : customer.name.charAt(0);
        chosenBox.querySelector('[data-chosen-name]').textContent = customer.name;
        chosenBox.toggleAttribute('data-new', Boolean(customer.isNew));
        offerInstead(customer);

        const note = chosenBox.querySelector('[data-chosen-note]');
        const [text, tone] = describe(customer);
        note.textContent = text;
        note.className = `text-xs font-medium ${tone}`;

        chosenBox.hidden = false;
        searchBox.hidden = true;
        close();
        onChange();

        // Picked by the user: go straight on to the items.
        if (moveOn) {
            form.querySelector(root.dataset.next ?? '[data-add-item], [data-add-free]')?.focus({ preventScroll: true });
        }
    };

    /** «إسل» as a new customer while there is an إسلام النورس: offer him, without asking anything. */
    const offerInstead = (customer) => {
        const box = chosenBox.querySelector('[data-chosen-instead]');
        const startsWithIt = (option) => !option.isNew && !option.walkIn && (searchRank(option.name, customer.name) ?? Infinity) <= 1;
        const likely = customer.isNew ? options.filter(startsWithIt).slice(0, 3) : [];

        box.replaceChildren(
            ...likely.map((option) => {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'inline-flex h-11 max-w-full items-center truncate rounded-lg border border-rule-strong bg-white px-3 text-sm font-bold transition hover:bg-paper active:scale-[.97]';
                button.textContent = option.name;
                button.setAttribute('aria-label', `اختيار ${option.name} بدلاً من إضافة ${customer.name}`);
                button.addEventListener('click', () => choose(option, { moveOn: true }));

                return button;
            }),
        );
        box.hidden = likely.length === 0;
    };

    const reset = (typed = '') => {
        chosen = null;
        idField.value = '';
        newField.value = '';
        chosenBox.hidden = true;
        searchBox.hidden = false;
        input.value = typed;
        onChange();
    };

    const clear = () => {
        reset();
        input.focus();
    };

    /**
     * A name that was said: chosen when it is surely one customer, otherwise
     * left in the box to pick from. Returns who it may be, when it isn't sure.
     */
    const find = async (said) => {
        reset(said);

        if (!said) {
            return [];
        }

        const url = new URL(root.dataset.searchUrl, window.location.origin);
        url.searchParams.set('q', said);

        try {
            const response = await fetch(url, { headers: { Accept: 'application/json' }, signal: AbortSignal.timeout(FIND_WAIT_MS) });
            const found = await response.json();
            const sure = sureCustomer([...found, ...(walkIn ? [walkIn] : [])], said);

            if (!sure) {
                return found;
            }

            choose(sure);
        } catch {
            // No connection: the name stays in the box.
        }

        return [];
    };

    input.addEventListener('focus', search);
    input.addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(search, SEARCH_WAIT_MS);

        // The list waits for the server; the name to add follows the typing at once.
        if (options.at(-1)?.isNew && !results.hidden) {
            options = typedName() ? [...options.slice(0, -1), { isNew: true, name: typedName() }] : options.slice(0, -1);
            active = Math.min(active, options.length - 1);
            render();
        }
    });

    input.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            active = active < 0 ? (event.key === 'ArrowDown' ? 0 : options.length - 1) : (active + (event.key === 'ArrowDown' ? 1 : -1) + options.length) % options.length;
            render();
        } else if (event.key === 'Enter' && !results.hidden && options.length) {
            event.preventDefault();

            if (options[active]) {
                choose(options[active], { moveOn: true });
            }
        } else if (event.key === 'Escape' && !results.hidden) {
            event.preventDefault();
            close();
        }
    });

    results.addEventListener('mousedown', (event) => event.preventDefault());
    results.addEventListener('click', (event) => {
        const item = event.target.closest('[data-option]');

        if (item) {
            choose(options[Number(item.dataset.option)]);
        }
    });

    input.addEventListener('blur', () => setTimeout(close, 100));
    root.querySelector('[data-change-customer]').addEventListener('click', clear);

    return { chosen: () => chosen, choose, find };
}

function headingElement(text) {
    const item = document.createElement('li');
    item.setAttribute('role', 'presentation');
    item.className = 'px-2.5 pb-1 pt-2 text-xs font-bold text-ink-muted';
    item.textContent = text;

    return item;
}

/** Set apart from the customers: no circle, smaller, under a line, and always in sight. */
function newCustomerElement(option, index, isActive) {
    const item = document.createElement('li');
    item.setAttribute('role', 'option');
    item.setAttribute('aria-selected', String(isActive));
    item.dataset.option = String(index);
    item.className = `sticky -bottom-1.5 -mx-1.5 -mb-1.5 flex min-h-12 cursor-pointer items-center gap-1.5 border-t-2 border-dashed border-rule-strong px-4 py-2 text-sm font-medium text-ink-muted not-first:mt-1.5 ${isActive ? 'bg-brand-soft' : 'bg-sheet hover:bg-paper'}`;

    const name = document.createElement('b');
    name.className = 'min-w-0 truncate text-ink';
    name.textContent = option.name;

    item.append('+ زبون جديد باسم:', name);

    return item;
}

function optionElement(option, index, isActive) {
    if (option.isNew) {
        return newCustomerElement(option, index, isActive);
    }

    const item = document.createElement('li');
    item.setAttribute('role', 'option');
    item.setAttribute('aria-selected', String(isActive));
    item.dataset.option = String(index);
    item.className = `flex cursor-pointer items-center gap-3 rounded-lg px-2.5 py-2 ${isActive ? 'bg-brand-soft' : 'hover:bg-paper'}`;

    const badge = document.createElement('span');
    badge.className = `flex size-9 shrink-0 items-center justify-center rounded-full text-sm font-bold ${option.walkIn ? 'bg-paper text-ink-muted' : 'bg-brand text-white'}`;
    badge.textContent = option.name.charAt(0);

    const text = document.createElement('span');
    text.className = 'min-w-0 flex-1';

    const name = document.createElement('span');
    name.className = 'block truncate font-bold';
    name.textContent = option.name;
    text.append(name);

    const [note, tone] = describe(option);
    if (note) {
        const detail = document.createElement('span');
        detail.className = `block truncate text-xs ${tone}`;
        detail.textContent = option.phone ? `${leftToRight(option.phone)} · ${note}` : note;
        text.append(detail);
    }

    item.append(badge, text);

    return item;
}

function noMatchElement() {
    const item = document.createElement('li');
    item.setAttribute('role', 'option');
    item.setAttribute('aria-disabled', 'true');
    item.className = 'px-3 py-3 text-sm text-ink-muted';
    item.textContent = 'لا يوجد زبون بهذا الاسم أو الرقم. أضفه من صفحة الزبائن أولاً.';

    return item;
}

/**
 * A short line about the customer's account, and its colour.
 */
function describe(customer) {
    if (customer.isNew) {
        return ['زبون جديد، يُضاف عند التسجيل', 'text-brand'];
    }

    if (customer.walkIn) {
        return ['يدفع فوراً، أو باسمه لمرة واحدة', 'text-ink-muted'];
    }

    const [text, tone] = describeBalance(customer.balance);

    // When they were last here helps tell them from a stranger with the same name.
    const visit = customer.lastSeen ? `لمرة واحدة، آخر مرة ${customer.lastSeen}` : 'لمرة واحدة';

    return [customer.oneTime ? `${visit} · ${text}` : text, tone];
}

function describeBalance(amount) {
    const balance = Number(amount);

    if (balance > 0) {
        return [`عليه ${amount} ₪ من قبل`, 'text-debit'];
    }

    if (balance < 0) {
        return [`له ${amount.replace('-', '')} ₪`, 'text-credit'];
    }

    return ['حسابه مسكّر', 'text-ink-muted'];
}
