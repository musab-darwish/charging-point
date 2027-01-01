/** «بطارية» with two on the price list: a tap says which. */
export function choiceElement({ choices, quantity, price }, addItem, onSettled = () => {}) {
    const group = document.createElement('div');
    group.dataset.heardChoice = '';
    group.setAttribute('role', 'group');

    const question = document.createElement('p');
    question.className = 'mb-1.5 text-sm font-bold';
    question.textContent = quantity > 1 ? `أي صنف تقصد؟ (الكمية ${quantity})` : 'أي صنف تقصد؟';
    group.setAttribute('aria-label', question.textContent);

    const row = document.createElement('div');
    row.className = 'flex flex-wrap gap-2';

    const button = (label, tone, onClick) => {
        const element = document.createElement('button');
        element.type = 'button';
        element.className = `inline-flex min-h-11 items-center rounded-lg px-3 text-sm font-bold transition active:scale-[.97] ${tone}`;
        element.textContent = label;
        element.addEventListener('click', () => {
            group.remove();
            onClick?.();
            onSettled();
        });

        return element;
    };

    row.append(
        ...choices.map((item) => button(item.name, 'border-2 border-brand bg-white text-brand hover:bg-brand-soft', () => addItem(item, { quantity, unitPrice: price }))),
        button('تجاهل', 'text-ink-muted hover:bg-white'),
    );
    group.append(question, row);

    return group;
}

/** «لم يُفهم: «راديو»، «بثلاثة»» */
export const missedText = (unknown) => `لم يُفهم: ${unknown.map((part) => `«${part}»`).join('، ')}.`;
