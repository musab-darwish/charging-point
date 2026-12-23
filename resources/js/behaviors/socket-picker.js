/** Long enough to see the last device land before the page moves on. */
const SAVE_AFTER_MS = 350;

/**
 * Which socket each device went on. One tap per device, in order; the last
 * one saves. Tapping a chosen socket takes it back, and tapping a device
 * places that one next. The work itself is already recorded, so leaving
 * this for later loses nothing.
 */
export function initSocketPicker() {
    const dialog = document.querySelector('[data-sockets-dialog]');

    if (!dialog) {
        return;
    }

    const form = dialog.querySelector('[data-sockets-form]');
    const list = dialog.querySelector('[data-sockets-units]');
    const save = dialog.querySelector('[data-sockets-save]');
    const cells = [...dialog.querySelectorAll('[data-pick]')];
    const buttons = [...document.querySelectorAll('[data-place-devices]')];

    let units = [];
    let next = null;
    let timer = null;

    const render = () => {
        const chosen = units.filter((unit) => unit.cell);

        list.replaceChildren(
            ...units.map((unit) => {
                const chip = document.createElement('button');
                chip.type = 'button';
                chip.setAttribute('aria-pressed', String(unit === next));
                chip.className =
                    'h-11 shrink-0 rounded-xl border-2 border-rule-strong bg-white px-3.5 text-sm font-bold transition aria-pressed:border-credit aria-pressed:bg-credit-soft';
                chip.textContent = unit.cell ? `${unit.label}: ${unit.cell.dataset.label}` : unit.label;
                chip.addEventListener('click', () => {
                    next = unit;
                    render();
                });

                return chip;
            }),
        );
        list.querySelector('[aria-pressed="true"]')?.scrollIntoView({ block: 'nearest', inline: 'center' });

        cells.forEach((cell) => {
            const unit = units.find((one) => one.cell === cell);
            cell.setAttribute('aria-pressed', String(Boolean(unit)));
            cell.querySelector('[data-pick-device]').textContent = unit?.label ?? '';
        });

        save.disabled = chosen.length === 0;
        save.textContent = chosen.length ? `حفظ ${chosen.length} من ${units.length}` : 'حفظ';
    };

    const tap = (cell) => {
        clearTimeout(timer);

        if (form.dataset.submitting === 'true') {
            return;
        }

        const there = units.find((unit) => unit.cell === cell);

        if (there) {
            there.cell = null;
            next = there;
            return render();
        }

        if (!next) {
            return;
        }

        next.cell = cell;
        next = units.find((unit) => !unit.cell) ?? null;
        render();

        if (!next) {
            timer = setTimeout(() => form.requestSubmit(), SAVE_AFTER_MS);
        }
    };

    const open = (work, justSaved) => {
        clearTimeout(timer);
        units = work.units.map((unit) => ({ ...unit, cell: null }));
        next = units[0];
        form.action = work.url;
        dialog.querySelector('[data-sockets-customer]').textContent = work.name;
        dialog.querySelector('[data-sockets-saved]').hidden = !justSaved;
        render();
        dialog.showModal();
    };

    // Before it is read to be sent (stay.js).
    form.addEventListener(
        'submit',
        () => {
            clearTimeout(timer);

            const field = (name, value) => Object.assign(document.createElement('input'), { type: 'hidden', name, value });

            form.querySelector('[data-sockets-fields]').replaceChildren(
                ...units
                    .filter((unit) => unit.cell)
                    .flatMap((unit, index) => [
                        field(`placements[${index}][transaction_id]`, unit.transaction),
                        field(`placements[${index}][socket_id]`, unit.cell.dataset.pick),
                    ]),
            );
        },
        { capture: true },
    );

    cells.forEach((cell) => cell.addEventListener('click', () => tap(cell)));
    dialog.querySelector('[data-sockets-later]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => clearTimeout(timer));

    const works = buttons.map((button) => JSON.parse(button.dataset.placeDevices));
    buttons.forEach((button, index) => button.addEventListener('click', () => open(works[index], false)));

    // Just recorded, or a socket was taken meanwhile.
    const waiting = works.find((work) => String(work.customer) === dialog.dataset.openFor);

    if (waiting) {
        open(waiting, !dialog.querySelector('[role="alert"]'));
    }
}
