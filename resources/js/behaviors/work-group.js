import { askConfirm } from './confirm';
import { createCustomerPicker } from './customer-picker';
import { toNumber } from './forms';
import { choiceElement, missedText } from './item-choice';
import { normalizeSearch } from './search-text';
import { createCart } from './work-entry';

const MOST = 20;

/** Names offered when it isn't sure who was meant. */
const MOST_PERHAPS = 4;

/** Add orders (see spoken-work.js) to the group window and open it. Null on pages without it. */
export let openGroup = null;

/**
 * The work of several customers, looked over before it is recorded together:
 * a card for each, and one button for all. What isn't settled yet (who, which
 * item, what price) stops it, so nobody is left out without notice.
 */
export function initWorkGroup() {
    const dialog = document.querySelector('[data-group]');
    const entry = document.querySelector('[data-work-entry]');

    if (!dialog || !entry) {
        return;
    }

    const form = dialog.querySelector('[data-group-form]');
    const list = form.querySelector('[data-orders]');
    const error = form.querySelector('[data-group-error]');
    const template = dialog.querySelector('[data-order-template]');
    const items = [...entry.querySelectorAll('[data-add-item]')].map((button) => JSON.parse(button.dataset.addItem));
    const cards = new Map();
    let next = 0;

    const say = (message = '') => {
        error.textContent = message;
        error.hidden = message === '';
    };

    const update = () => {
        const totals = [...list.querySelectorAll('[data-cart-total]')].map((total) => Math.round(Number(total.textContent) * 100));

        form.querySelector('[data-group-total]').textContent = (totals.reduce((sum, total) => sum + total, 0) / 100).toFixed(2);
        form.querySelector('[data-group-count]').textContent = countText(cards.size);
    };

    const remove = (card) => {
        cards.delete(card.element);
        card.element.remove();
        update();
    };

    /** «على كمال جوال … وعلى كمال شراب»: one card, unless only one of the two was paid. */
    const join = (card) => {
        const key = card.key();
        const same = key && !card.pending() && [...cards.values()].find((other) => other !== card && !other.pending() && other.key() === key && other.paid() === card.paid());

        if (!same || !cards.has(card.element)) {
            return;
        }

        card.moveTo(same);
        remove(card);
        same.element.scrollIntoView({ block: 'nearest' });
    };

    const addCard = ({ said = '', unknown = [], paid = false }) => {
        const holder = document.createElement('template');
        const index = next++;
        holder.innerHTML = template.innerHTML.replaceAll('__order__', index);

        const element = holder.content.firstElementChild;
        const part = (name) => element.querySelector(`[data-${name}]`);
        const choices = part('order-choices');
        const pickerRoot = part('customer-picker');
        const [onAccount, payNow] = element.querySelectorAll('input[type="radio"]');
        let heard = [];

        const changed = () => {
            const chosen = picker.chosen();

            // The walk-in customer only pays on the spot.
            onAccount.disabled = Boolean(chosen?.walkIn);

            if (chosen?.walkIn) {
                payNow.checked = true;
            }

            part('order-name').textContent = chosen?.name ?? 'لمن هذا الشغل؟';
            part('order-name').classList.toggle('text-debit', !chosen);
            part('order-paid').hidden = !payNow.checked;
            part('order-total').textContent = part('cart-total').textContent;
            part('order-items').textContent = itemsText(cart.lines(), card.pending());
            part('order-who').hidden = Boolean(chosen);
            part('order-perhaps').hidden = Boolean(chosen) || part('order-perhaps').children.length === 0;
            pickerRoot.dataset.missing = String(!chosen);
            say();
            update();
            queueMicrotask(() => join(card));
        };

        const hear = (text, missed) => {
            heard = [...heard, ...missed];
            part('order-said').textContent = [part('order-said').textContent, text && `«${text}»`].filter(Boolean).join(' ');
            part('order-unknown').textContent = missedText(heard);
            part('order-unknown').hidden = heard.length === 0;
        };

        const picker = createCustomerPicker(element, () => changed());
        const cart = createCart(entry, element, () => changed(), `orders[${index}][items]`);

        const card = {
            element,
            picker,
            cart,
            hear,
            paid: () => payNow.checked,
            show: (open) => {
                element.toggleAttribute('data-open', open);
                part('order-body').hidden = !open;
                part('order-toggle').setAttribute('aria-expanded', String(open));
            },
            /** «هل تقصد؟»: a tap on who was meant, instead of looking for them. */
            offer: (customers) => {
                part('order-perhaps').replaceChildren(
                    'هل تقصد؟',
                    ...customers.slice(0, MOST_PERHAPS).map((customer) => {
                        const button = document.createElement('button');
                        button.type = 'button';
                        button.className = 'inline-flex min-h-11 max-w-full items-center rounded-lg border-2 border-brand bg-white px-3 text-start text-sm font-bold text-brand transition hover:bg-brand-soft active:scale-[.97]';
                        button.textContent = customer.name;
                        button.addEventListener('click', () => picker.choose(customer));

                        return button;
                    }),
                );
                part('order-perhaps').hidden = customers.length === 0 || Boolean(picker.chosen());
            },
            /** Something in it to settle, or to look at. */
            unsettled: () => findProblem([card]) !== null || heard.length > 0,
            pending: () => choices.children.length > 0,
            key: () => {
                const chosen = picker.chosen();

                return chosen && (chosen.isNew ? `new ${normalizeSearch(chosen.name)}` : `id ${chosen.id}`);
            },
            ask: (line) => choices.append(choiceElement(line, cart.addItem, changed)),
            moveTo: (other) => {
                cart.lines().forEach((line) => (line.id ? other.cart.addItem(items.find(({ id }) => id === line.id) ?? line, line) : other.cart.addLine(line)));
                other.hear(part('order-said').textContent.replace(/^«|»$/g, ''), heard);
            },
        };

        payNow.checked = paid;
        hear(said, unknown);
        cards.set(element, card);
        list.append(element);

        part('order-toggle').addEventListener('click', () => card.show(!element.hasAttribute('data-open')));
        [onAccount, payNow].forEach((choice) => choice.addEventListener('change', changed));
        part('remove-order').addEventListener('click', () => {
            remove(card);

            if (cards.size === 0) {
                dialog.close();
            }
        });

        part('order-add').addEventListener('change', ({ target }) => {
            const item = items.find(({ id }) => String(id) === target.value);
            target.value = '';

            if (item) {
                cart.addItem(item);
            }
        });

        element.addEventListener('input', ({ target }) => {
            target.removeAttribute('aria-invalid');
            say();
        });

        changed();

        return card;
    };

    const open = () => {
        if (!dialog.open) {
            dialog.showModal();
        }

        document.documentElement.classList.add('overflow-hidden');
    };

    openGroup = async (orders) => {
        // Asked for together: each answer is a few milliseconds of the same server.
        const added = orders.map((order) => {
            const card = addCard(order);

            order.lines.forEach((line) => (line.item ? card.cart.addItem(line.item, { quantity: line.quantity, unitPrice: line.price }) : card.ask(line)));

            return { card, order };
        });

        say();
        await Promise.all(added.map(async ({ card, order }) => card.offer(await card.picker.find(order.customer))));
        added.forEach(({ card }) => card.show(card.unsettled()));

        return () => {
            open();
            (added.find(({ card }) => card.unsettled()) ?? added[0]).card.element.scrollIntoView({ block: 'nearest' });
        };
    };

    // Say what is missing instead of sending (before the submit lock).
    form.addEventListener(
        'submit',
        (event) => {
            const problem = findProblem([...cards.values()]);

            if (!problem) {
                return;
            }

            event.preventDefault();
            event.stopImmediatePropagation();
            say(problem.message);
            problem.card?.show(true);
            problem.card?.element.scrollIntoView({ behavior: 'smooth', block: 'center' });
            problem.input?.setAttribute('aria-invalid', 'true');
            problem.input?.focus({ preventScroll: true });
        },
        { capture: true },
    );

    // An Enter key in a field must never submit the form by surprise.
    form.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && event.target instanceof HTMLInputElement) {
            event.preventDefault();
        }
    });

    const leave = async () => {
        if (form.dataset.submitting === 'true') {
            return;
        }

        if (cards.size > 0 && !(await askConfirm({ title: 'تجاهل القائمة؟', message: 'لم يُسجَّل منها شيء بعد، وستُحذف كلها.', action: 'نعم، تجاهلها', cancel: 'العودة إليها' }))) {
            return;
        }

        dialog.close();
    };

    form.querySelector('[data-group-close]').addEventListener('click', leave);

    // Escape, or Back on a phone.
    dialog.addEventListener('cancel', (event) => {
        if (event.target === dialog) {
            event.preventDefault();
            leave();
        }
    });

    dialog.addEventListener('close', (event) => {
        if (event.target === dialog) {
            document.documentElement.classList.remove('overflow-hidden');
            [...cards.values()].forEach(remove);
        }
    });

    restore(JSON.parse(form.dataset.old), addCard, items, open);
}

/** The server found something wrong: show the cards again as they were sent. */
function restore(old, addCard, items, open) {
    const message = document.querySelector('[data-group-error]').textContent;

    old.forEach(({ customer, newCustomer, paid, items: lines }) => {
        const card = addCard({ paid });

        if (customer || newCustomer) {
            card.picker.choose(customer ?? { isNew: true, name: newCustomer });
        }

        lines.forEach((line) => {
            const item = items.find(({ id }) => id === Number(line.price_item_id));

            card.cart.addLine({ ...(item ?? {}), description: line.description, quantity: line.quantity, unitPrice: line.unit_price });
        });

        card.show(true);
    });

    if (old.length > 0) {
        // Once the cards have settled: a change in them clears the message.
        setTimeout(() => {
            const error = document.querySelector('[data-group-error]');
            error.textContent = message;
            error.hidden = message === '';
            open();
        }, 0);
    }
}

/** The first thing stopping the group from being recorded, if any. */
function findProblem(cards) {
    if (cards.length === 0) {
        return { message: 'أضف زبوناً واحداً على الأقل.' };
    }

    if (cards.length > MOST) {
        return { message: `يمكن تسجيل ${MOST} زبوناً معاً على الأكثر. سجّل بعضهم أولاً.` };
    }

    for (const card of cards) {
        const { element, picker } = card;

        if (!picker.chosen()) {
            return { card, message: 'حدّد صاحب هذا الشغل، أو أزله من القائمة.', input: element.querySelector('[data-customer-search] input') };
        }

        const { name } = picker.chosen();

        if (card.pending()) {
            return { card, message: `حدّد الصنف المقصود لـ«${name}»، أو تجاهله.` };
        }

        const lines = [...element.querySelectorAll('[data-line]')];

        if (lines.length === 0) {
            return { card, message: `أضف صنفاً لـ«${name}»، أو أزله من القائمة.` };
        }

        const price = lines.map((line) => line.querySelector('[data-field="unit_price"]')).find((input) => !(toNumber(input.value) > 0));

        if (price) {
            return { card, message: `اكتب سعر كل بند لـ«${name}»، أكبر من صفر.`, input: price };
        }
    }

    return null;
}

/** «2 جوال، 1 شراب», and what is still missing. */
function itemsText(lines, pending) {
    const parts = lines.map(({ name, quantity, unitPrice }) => `${quantity} ${name}${toNumber(unitPrice) > 0 ? '' : ' (بدون سعر)'}`);

    return [...parts, ...(pending ? ['صنف غير محدّد'] : [])].join('، ') || 'بدون أصناف';
}

function countText(count) {
    if (count === 1) {
        return 'زبون واحد';
    }

    return count === 2 ? 'زبونان' : `${count} ${count <= 10 ? 'زبائن' : 'زبوناً'}`;
}
