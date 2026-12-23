const MAX_QUANTITY = 99;

/** Selling a drink: each tap adds one, and one button takes the cash. */
export function initQuickSale() {
    const dialog = document.querySelector('[data-quick-sale]');

    if (!dialog) {
        return;
    }

    const form = dialog.querySelector('[data-quick-sale-form]');
    const error = form.querySelector('[data-sale-error]');
    const total = form.querySelector('[data-sale-total]');
    const items = [...form.querySelectorAll('[data-sale-item]')].map((element) => ({ element, ...JSON.parse(element.dataset.saleItem), quantity: 0 }));
    const chosen = () => items.filter((item) => item.quantity > 0);

    const render = () => {
        items.forEach((item) => {
            item.element.dataset.chosen = String(item.quantity > 0);
            item.element.querySelector('[data-sale-count]').textContent = item.quantity ? `×${item.quantity}` : '';
        });

        // In agorot, so 1.10 × 3 is 3.30.
        const sum = chosen().reduce((all, item) => all + Math.round(Number(item.price) * 100) * item.quantity, 0) / 100;
        total.textContent = sum ? `${sum.toFixed(2)} ₪` : '';
    };

    const add = (item, by) => {
        // What is being sent is what is shown.
        if (form.dataset.submitting === 'true') {
            return;
        }

        item.quantity = Math.min(MAX_QUANTITY, Math.max(0, item.quantity + by));
        error.hidden = true;
        render();
    };

    items.forEach((item) => {
        item.element.querySelector('[data-sale-add]').addEventListener('click', () => add(item, 1));
        item.element.querySelector('[data-sale-less]').addEventListener('click', () => add(item, -1));
    });

    // Before the submit lock and the sending (stay.js).
    form.addEventListener(
        'submit',
        (event) => {
            if (form.dataset.submitting === 'true') {
                return;
            }

            if (chosen().length === 0) {
                event.preventDefault();
                event.stopImmediatePropagation();
                error.hidden = false;
                return;
            }

            const field = (index, name, value) => Object.assign(document.createElement('input'), { type: 'hidden', name: `items[${index}][${name}]`, value });

            form.querySelector('[data-sale-fields]').replaceChildren(
                ...chosen().flatMap((item, index) => [
                    field(index, 'price_item_id', item.id),
                    field(index, 'description', item.name),
                    field(index, 'quantity', item.quantity),
                    field(index, 'unit_price', item.price),
                ]),
            );
        },
        { capture: true },
    );

    document.querySelectorAll('[data-open-quick-sale]').forEach((button) =>
        button.addEventListener('click', () => {
            // Opened anew: what was tapped for someone who walked away is gone.
            if (form.dataset.submitting !== 'true') {
                items.forEach((item) => (item.quantity = 0));
                if (error) {
                    error.hidden = true;
                    render();
                }
            }

            dialog.showModal();
        }),
    );

    dialog.querySelector('[data-quick-sale-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) {
            dialog.close();
        }
    });
}
