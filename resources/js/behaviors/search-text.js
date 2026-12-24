/**
 * How well a text answers what was typed, the way people type in a hurry:
 * hamzas, spaces and word order don't count, and a wrong, missing, extra or
 * swapped letter still finds the name. The same as App\Support\NameSearch
 * (which searches customers on the server); tests/Fixtures/name-search.json
 * holds both to the same answers.
 */

/** From here on it isn't what was typed, only close to it. */
export const CLOSE = 10;

/** Only one of the typed words is there. */
export const RELATED = 20;

/** Words that say nothing about who it is. */
const COMMON = ['ابو', 'ام', 'ابن', 'عبد'];

/**
 * أحمد = احمد, فاطمة = فاطمه, مصطفى = مصطفي, ٠٥٩٩ = 0599; no diacritics or
 * punctuation, and one space between words.
 */
export function normalizeSearch(text) {
    return String(text ?? '')
        .toLowerCase()
        .replace(/[٠-٩]/g, (digit) => String(digit.charCodeAt(0) - 0x0660))
        .replace(/[أإآٱ]/g, 'ا')
        .replace(/ؤ/g, 'و')
        .replace(/ئ/g, 'ي')
        .replace(/ة/g, 'ه')
        .replace(/ى/g, 'ي')
        .replace(/[\p{Mn}ـء]/gu, '')
        .replace(/[^\p{L}\p{N}]+/gu, ' ')
        .trim();
}

const words = (text) => normalizeSearch(text).split(' ').filter(Boolean);

/** 0 is the very name, higher is further from it, null has nothing to do with it. */
export function searchRank(name, typed) {
    const parts = words(name);
    const terms = words(typed);

    if (terms.length === 0 || parts.length === 0) {
        return terms.length === 0 ? 0 : null;
    }

    const whole = parts.join('');
    const term = terms.join('');
    const starts = startsOf(parts);
    const begins = (part) => starts.some((start) => start.startsWith(part));

    if (whole === term) {
        return 0;
    }

    if (whole.startsWith(term)) {
        return 1;
    }

    if (terms.every(begins)) {
        return 2;
    }

    if (whole.includes(term) || terms.every((part) => whole.includes(part))) {
        return 3;
    }

    const mistakes = mistakesIn(starts, terms, term);

    if (mistakes !== null) {
        return CLOSE + mistakes;
    }

    // Some of the words are there: the fewer missing, the nearer.
    const there = terms.filter(begins);

    return there.some((part) => part.length >= 3 && !COMMON.includes(part)) ? RELATED + terms.length - there.length : null;
}

/**
 * Which items of a list on the page to show for what was typed: those that
 * have it, or when none does, those with a name close to it. A number of three
 * or more digits also finds a phone however it is spaced or prefixed. Words
 * about the item itself (data-search-also) must be typed right: جمال is no جوال.
 */
export function searchItems(items, typed, textOf = (item) => item.dataset.search, alsoOf = (item) => item.dataset?.searchAlso) {
    const digits = phoneDigits(typed);
    const ranked = items
        .map((item) => {
            const text = textOf(item);
            const rank = searchRank(text, typed);
            const phone = digits && normalizeSearch(text).replace(/\D/g, '').includes(digits);
            const also = alsoOf(item) ? searchRank(`${text} ${alsoOf(item)}`, typed) : null;

            return { item, rank: phone || (also !== null && also < CLOSE) ? Math.min(rank ?? 4, 4) : rank };
        })
        .filter(({ rank }) => rank !== null);

    const level = [CLOSE, RELATED, Infinity].find((limit) => ranked.some(({ rank }) => rank < limit));

    return new Set(ranked.filter(({ rank }) => rank < level).map(({ item }) => item));
}

function phoneDigits(typed) {
    const digits = normalizeSearch(typed).replaceAll(' ', '');

    return /^\d{3,}$/.test(digits) ? digits.replace(/^(00)?97[02](?=0?5\d{8}$)/, '').replace(/^0+/, '') : '';
}

/** The name read from each of its words on, without spaces, and also without ال. */
function startsOf(parts) {
    return parts.flatMap((part, index) => {
        const start = parts.slice(index).join('');

        return withoutThe(part) === part ? [start] : [start, start.slice(2)];
    });
}

function withoutThe(word) {
    return word.startsWith('ال') && word.length > 3 ? word.slice(2) : word;
}

/** How many letters are wrong, or null when it is more than a slip of the finger. */
function mistakesIn(starts, terms, term) {
    const apart = terms.map((part) => nearest(starts, part));
    const found = [
        apart.includes(null) ? null : apart.reduce((total, count) => total + count, 0),
        // As one word only for a space in the wrong place, so with a single slip.
        terms.length > 1 ? nearest(starts, term, 1) : null,
    ].filter((count) => count !== null);

    return found.length ? Math.min(...found) : null;
}

/**
 * ال is left out on both sides: two letters most names share. A wrong digit is
 * another number, so only words are forgiven.
 */
function nearest(starts, term, most = 2) {
    if (/^\d+$/.test(term)) {
        return null;
    }

    const part = withoutThe(term);
    const allowed = Math.min(most, part.length < 3 ? 0 : part.length < 6 ? 1 : 2);
    const distances = starts
        .map(withoutThe)
        // In a three-letter word one letter is a lot: the first must be right.
        .filter((start) => part.length !== 3 || start[0] === part[0])
        .map((start) => distance(part, start.slice(0, part.length + allowed)))
        .filter((count) => count <= allowed);

    return distances.length ? Math.min(...distances) : null;
}

/** The letters to change, add, drop or swap for what was typed to become the beginning of a name. */
function distance(typed, letters) {
    let before = [];
    let previous = Array.from({ length: letters.length + 1 }, (_, index) => index);

    for (let i = 0; i < typed.length; i++) {
        const row = [i + 1];

        for (let j = 0; j < letters.length; j++) {
            row[j + 1] = Math.min(previous[j] + (typed[i] === letters[j] ? 0 : 1), previous[j + 1] + 1, row[j] + 1);

            if (i > 0 && j > 0 && typed[i] === letters[j - 1] && typed[i - 1] === letters[j]) {
                row[j + 1] = Math.min(row[j + 1], before[j - 1] + 1);
            }
        }

        [before, previous] = [previous, row];
    }

    return Math.min(...previous);
}

/** A spaced phone (0599 123 456) inside an Arabic line, kept in its own order. */
export const leftToRight = (text) => `\u2066${text}\u2069`;
