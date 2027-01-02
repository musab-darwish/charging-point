import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { addOrder, bestReading, heardText, readSpokenWork, sureCustomer } from '../../resources/js/behaviors/spoken-work.js';

const { items: names, cases, several, names: customers, named } = JSON.parse(readFileSync(new URL('../Fixtures/spoken-work.json', import.meta.url), 'utf8'));
const items = names.map((name, index) => ({ id: index + 1, name, price: '1.00' }));

/** «2 جوال», with @ before a price that was said, and | between items it could be. */
const written = ({ item, choices, quantity, price }) =>
    `${quantity} ${(item ? [item] : choices).map(({ name }) => name).join(' | ')}${price === null ? '' : ` @${price}`}`;

for (const { said, lines, customer, paid = false, unknown = [] } of cases) {
    test(`«${said}»`, () => {
        const read = readSpokenWork(said, items).map((order) => ({ ...order, lines: order.lines.map(written) }));

        assert.deepEqual(read, [{ said: read[0].said, lines, customer, paid, unknown }]);
    });
}

for (const { said, orders, known = [] } of [...several, ...named.map((one) => ({ ...one, known: customers }))]) {
    test(`«${said}», for ${known.length > 0 ? 'customers it knows' : 'several customers'}`, () => {
        const read = readSpokenWork(said, items, known).map(({ customer, lines, unknown, paid }) =>
            [`${customer}:`, lines.map(written).join(' + '), ...unknown.map((part) => `(${part})`)].filter(Boolean).join(' ') + (paid ? '، واصل' : ''));

        assert.deepEqual(read, orders);
    });
}

test('an item called by its full name wins over a shorter one', () => {
    const list = ['جوال مع شاحن', 'جوال بدون شاحن'].map((name, id) => ({ id, name }));
    const read = (said) => readSpokenWork(said, list)[0].lines.map(written);

    assert.deepEqual(read('جوال مع شاحن على حمزة'), ['1 جوال مع شاحن']);
    assert.deepEqual(read('حمزة جاب جوال من غير شاحن'), ['1 جوال بدون شاحن']);
    assert.deepEqual(read('حمزة جاب جوالين من دون الشاحن'), ['2 جوال بدون شاحن']);
    assert.deepEqual(read('حمزة جاب جوال مع شاحنه'), ['1 جوال مع شاحن']);
    assert.deepEqual(read('جوال على حمزة'), ['1 جوال مع شاحن | جوال بدون شاحن']);
});

test('a spoken name is a customer only when it can be no one else', () => {
    const list = ['كمال البستاني', 'كمال الحداد', 'حمزة', 'أبو حمزة', 'إسلام النورس', 'زبون عابر'].map((name) => ({ name }));
    const sure = (said) => sureCustomer(list, said)?.name ?? null;

    assert.equal(sure('كمال البستاني'), 'كمال البستاني');
    assert.equal(sure('البستاني'), 'كمال البستاني');
    assert.equal(sure('حمزه'), 'حمزة');
    assert.equal(sure('اسلام'), 'إسلام النورس');
    assert.equal(sure('العابر'), 'زبون عابر');
    assert.equal(sure('العابد'), null);
    assert.equal(sure('كمال'), null);
    assert.equal(sure('اسلام النرس'), null);
    assert.equal(sure('سعيد'), null);
    assert.equal(sure(''), null);
});

test('the heard text is the sentence once, however the phone sends it', () => {
    const results = (...texts) => texts.map((transcript) => [{ transcript }]);

    assert.equal(heardText(results('سجل جوال', ' على حمزة')), 'سجل جوال على حمزة');
    assert.equal(heardText(results('سجل', 'سجل جوال', 'سجل جوال على حمزة')), 'سجل جوال على حمزة');
    assert.equal(heardText([]), '');
});

test('of the sentences it may have been, the one that makes sense is used', () => {
    assert.equal(bestReading(['سجل جمال على حمزة', 'سجل جوال على حمزة'], items).said, 'سجل جوال على حمزة');
    assert.equal(bestReading(['جوال على حمزة', 'جوالين على حمزة'], items).said, 'جوال على حمزة');
});

test('of two names that sound the same, the one who is a customer is used', () => {
    assert.equal(bestReading(['باور على أبو سامي عوضة', 'باور على أبو سامي عودة'], items, customers).said, 'باور على أبو سامي عودة');
    assert.equal(bestReading(['باور على سعيد', 'باور على سعد'], items, customers).said, 'باور على سعيد');
});

test('work that lost its name is not put on the customer before', () => {
    const orders = [];
    ['كمال جاب جوال', 'عبير باور', 'راديو وشراب ومسجل'].forEach((part) => readSpokenWork(part, items).forEach((order) => addOrder(orders, order)));

    assert.deepEqual(orders.map(({ customer, lines }) => `${customer}: ${lines.map(written)}`), ['كمال: 1 جوال', 'عبير: 1 بوربانك', ': 1 شراب']);
});

test('a pause in the middle of an order does not cut it in two', () => {
    const heard = (...parts) => {
        const orders = [];
        parts.flatMap((part) => readSpokenWork(part, items)).forEach((order) => addOrder(orders, order));

        return orders.map(({ customer, lines, paid }) => `${customer}: ${lines.map(written).join(' + ')}${paid ? '، واصل' : ''}`);
    };

    assert.deepEqual(heard('على كمال', 'جوالين', 'وشراب', 'على حمزة شراب'), ['كمال: 2 جوال + 1 شراب', 'حمزة: 1 شراب']);
    assert.deepEqual(heard('سجل جوالين', 'على كمال', 'واصل'), ['كمال: 2 جوال، واصل']);
    assert.deepEqual(heard('كمال جاب جوال', 'وشراب', 'وحمزة جاب', 'باور'), ['كمال: 1 جوال + 1 شراب', 'حمزة: 1 بوربانك']);
    assert.deepEqual(heard('على كمال جوال', 'وجوالين على حمزة'), ['كمال: 1 جوال', 'حمزة: 2 جوال']);
});
