import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { readSpokenWork } from '../../resources/js/behaviors/spoken-work.js';

const { items: names, cases } = JSON.parse(readFileSync(new URL('../Fixtures/spoken-work.json', import.meta.url), 'utf8'));
const items = names.map((name, index) => ({ id: index + 1, name, price: '1.00' }));

/** «2 جوال», with @ before a price that was said, and | between items it could be. */
const written = ({ item, choices, quantity, price }) =>
    `${quantity} ${(item ? [item] : choices).map(({ name }) => name).join(' | ')}${price === null ? '' : ` @${price}`}`;

for (const { said, lines, customer, paid = false, unknown = [] } of cases) {
    test(`«${said}»`, () => {
        const read = readSpokenWork(said, items);

        assert.deepEqual({ ...read, lines: read.lines.map(written) }, { lines, customer, paid, unknown });
    });
}

test('an item called by its full name wins over a shorter one', () => {
    const list = ['جوال مع شاحن', 'جوال بدون شاحن'].map((name, id) => ({ id, name }));
    const read = (said) => readSpokenWork(said, list).lines.map(written);

    assert.deepEqual(read('جوال مع شاحن على حمزة'), ['1 جوال مع شاحن']);
    assert.deepEqual(read('جوال على حمزة'), ['1 جوال مع شاحن | جوال بدون شاحن']);
});
