import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { CLOSE, RELATED, searchItems, searchRank } from '../../resources/js/behaviors/search-text.js';

const cases = JSON.parse(readFileSync(new URL('../Fixtures/name-search.json', import.meta.url), 'utf8'));
const kind = (rank) => (rank === null ? null : rank < CLOSE ? 'match' : rank < RELATED ? 'close' : 'related');

test('names are found as the server finds them', () => {
    for (const { name, typed, found } of cases) {
        assert.equal(kind(searchRank(name, typed)), found, `«${typed}» in «${name}»`);
    }
});

test('a list shows close names only when none has what was typed', () => {
    const list = ['محمد علي 0599123456', 'محمود', 'إسلام النورس'];
    const shown = (typed) => [...searchItems(list, typed, (item) => item)];

    assert.deepEqual(shown('محمد'), ['محمد علي 0599123456']);
    assert.deepEqual(shown('محمت'), ['محمد علي 0599123456', 'محمود']);
    assert.deepEqual(shown('إسلام الديك'), ['إسلام النورس']);
    assert.deepEqual(shown('0599 123'), ['محمد علي 0599123456']);
    assert.deepEqual(shown('+970 599 123 456'), ['محمد علي 0599123456']);
    assert.deepEqual(shown('0598'), []);
    assert.deepEqual(shown(''), list);
});
