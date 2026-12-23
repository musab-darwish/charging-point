import { createCustomerPicker } from './customer-picker';
import { amountProblem, clearFieldError, guardForm } from './forms';
import { showOnMap, showWholeMaps } from './map-zoom';
import { openEntryOnSocket } from './work-entry';
import { matchesSearch } from './search-text';

/**
 * The shop map. An empty socket opens the recording window for a device on it; a
 * busy one shows whose device it is, with what can be done to it. Moving a
 * device lights up the empty sockets, and the next one pressed takes it.
 */
export function initShopMap() {
    const page = document.querySelector('[data-shop-map]');

    if (!page?.querySelector('[data-place-dialog]')) {
        return;
    }

    const move = initMove(page);
    const place = initPlaceDialog(page);

    initDeviceDialog(page, move.start);
    initDeviceSearch(page);

    page.querySelectorAll('[data-socket]').forEach((button) => {
        const socket = { id: button.dataset.socket, label: button.dataset.label };

        button.addEventListener('click', () => (move.active() ? move.finish(socket) : openEntryOnSocket(socket)));
    });

    page.querySelectorAll('[data-place]').forEach((button) => button.addEventListener('click', () => place(null)));
}

function initMove(page) {
    const bar = page.querySelector('[data-move-bar]');
    const form = bar.querySelector('[data-move-form]');

    const stop = () => {
        bar.hidden = true;
        delete page.dataset.moving;
    };

    bar.querySelector('[data-move-cancel]').addEventListener('click', stop);
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            stop();
        }
    });

    return {
        active: () => page.dataset.moving === 'true',
        start: (device) => {
            form.action = device.moveUrl;
            bar.querySelector('[data-move-label]').textContent = `${device.label} (${device.customer})`;
            bar.hidden = false;
            page.dataset.moving = 'true';
            // All the empty sockets to choose from.
            showWholeMaps();
            page.querySelector('[data-map]')?.scrollIntoView({ block: 'center', behavior: 'smooth' });
        },
        finish: (socket) => {
            form.querySelector('[data-move-socket]').value = socket.id;
            form.requestSubmit();
        },
    };
}

function initDeviceDialog(page, startMove) {
    const dialog = page.querySelector('[data-device-dialog]');
    const pickUp = dialog.querySelector('[data-pickup-form]');
    const paid = dialog.querySelector('[data-pickup-paid]');
    const only = dialog.querySelector('[data-pickup-only]');
    const ready = dialog.querySelector('[data-ready-form]');
    const moveButton = dialog.querySelector('[data-start-move]');
    const payment = dialog.querySelector('[data-device-payment]');
    let current = null;

    const open = (device) => {
        current = device;
        dialog.querySelectorAll('[data-field]').forEach((field) => (field.textContent = device[field.dataset.field] ?? ''));
        dialog.querySelector('[data-device-customer]').href = device.customerUrl;

        const owes = Number(device.due) > 0;
        payment.textContent = owes ? `لم يُدفع بعد، ${device.due} ₪` : 'مدفوع';
        payment.className = `font-bold tabular-nums ${owes ? 'text-debit' : 'text-credit'}`;

        pickUp.action = device.pickUpUrl;
        paid.hidden = !owes;
        paid.textContent = `استُلم وواصل ${device.due} ₪ كاش`;
        only.textContent = owes ? 'استُلم، والمبلغ على حسابه' : 'استُلم';

        ready.action = device.readyUrl;
        ready.hidden = device.ready;
        moveButton.textContent = device.place ? 'نقل لإبريز آخر' : 'وضع على إبريز';

        dialog.showModal();
    };

    page.querySelectorAll('[data-device]').forEach((button) => button.addEventListener('click', () => open(JSON.parse(button.dataset.device))));
    moveButton.addEventListener('click', () => {
        dialog.close();
        startMove(current);
    });
    closeButtons(dialog, '[data-device-close]');
}

function initPlaceDialog(page) {
    const dialog = page.querySelector('[data-place-dialog]');
    const form = dialog.querySelector('[data-place-form]');
    const price = form.querySelector('#device-price');
    const items = [...form.querySelectorAll('[data-device-item]')];
    const oneTime = form.querySelector('[data-device-one-time]');

    const picker = createCustomerPicker(form, () => {
        const chosen = picker.chosen();

        // Only someone new can be "for one visit".
        oneTime.hidden = !chosen?.isNew;
        if (oneTime.hidden) {
            oneTime.querySelector('input').checked = false;
        }

        if (chosen) {
            clearFieldError(form, 'device-customer-search');
        }
    });

    const open = (socket) => {
        form.querySelector('[data-place-socket]').value = socket?.id ?? '';
        form.querySelector('[data-place-where]').textContent = socket ? `على الإبريز ${socket.label}` : 'بدون إبريز الآن، ينتظر حتى يفرغ واحد';
        dialog.showModal();

        if (!picker.chosen()) {
            form.querySelector('#device-customer-search').focus({ preventScroll: true });
        }
    };

    items.forEach((item) =>
        item.addEventListener('change', () => {
            price.value = item.dataset.price;
            clearFieldError(form, 'device-price');

            if (price.value === '') {
                price.focus();
            }
        }),
    );

    guardForm(form, () => {
        if (!picker.chosen()) {
            return { id: 'device-customer-search', message: 'اختر الزبون أولاً، أو اكتب اسمه لإضافته.' };
        }

        if (!items.some((item) => item.checked)) {
            return { id: 'device-item', message: 'اختر نوع الجهاز.' };
        }

        const problem = amountProblem(price.value, { label: 'السعر', empty: 'اكتب السعر.', max: 9999.99 });

        return problem ? { id: 'device-price', message: problem } : null;
    });

    closeButtons(dialog, '[data-place-close]');

    // Refused by the server: open it again as it was sent.
    const old = JSON.parse(form.dataset.old);

    if (old) {
        const wasOneTime = oneTime.querySelector('input').checked;

        if (old.customer) {
            picker.choose(old.customer);
        } else if (old.newCustomer) {
            picker.choose({ isNew: true, name: old.newCustomer });
            oneTime.querySelector('input').checked = wasOneTime;
        }

        setTimeout(() => open(old.socket), 0);
    }

    return open;
}

/** "Where is so-and-so's device?": light it up on the map and say where. */
function initDeviceSearch(page) {
    const input = page.querySelector('[data-device-search]');
    const result = page.querySelector('[data-search-result]');
    const devices = [...page.querySelectorAll('[data-device]')];
    let shown = null;

    const apply = () => {
        const typed = input.value.trim();
        const found = devices.filter((device) => typed !== '' && matchesSearch(device.dataset.search, typed));

        devices.forEach((device) => {
            if (typed === '') {
                delete device.dataset.found;
            } else {
                device.dataset.found = String(found.includes(device));
            }
        });

        // One folded under its owner's name comes into view.
        found.forEach((device) => device.closest('details')?.setAttribute('open', ''));

        // Come closer to the first one on the map, and back when the search is cleared.
        const first = found.find((device) => device.closest('[data-map]')) ?? null;

        if (first !== shown) {
            showWholeMaps();
            if (first) {
                showOnMap(first);
            }
            shown = first;
        }

        result.hidden = typed === '';
        result.textContent = found.length
            ? found
                  .map((device) => JSON.parse(device.dataset.device))
                  .map((device) => `${device.label} باسم ${device.customer}: ${device.state}`)
                  .join('، ')
            : `لا جهاز في المحل باسم «${typed}».`;
    };

    input.addEventListener('input', apply);
    window.addEventListener('pageshow', apply);
}

function closeButtons(dialog, selector) {
    dialog.querySelector(selector).addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) {
            dialog.close();
        }
    });
}
