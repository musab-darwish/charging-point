import { CLOSE, normalizeSearch, searchRank } from './search-text.js';

/**
 * Reads spoken work like «سجل 3 جوالات وشراب على كمال» into what it asks for,
 * by plain rules: numbers, the price list's own names, and whose account. One
 * breath may hold the work of several customers («على كمال جوالين وعلى حمزة
 * شراب»). Something not on the price list is taken when its price is said with
 * it («طحن سكر على كمال 5 شيكل»). It never guesses: what could be two items
 * comes back as choices, and what it didn't understand in `unknown`, to be seen.
 * tests/Fixtures/spoken-work.json holds the sentences it must understand.
 */

/** Said around the work, and no part of it. */
const FILLER = /^(و|(نزل|زيد|قيد)(لي|ي|ت)?|لي|له|لو|سمحت|كمان|برضه|بعدين|ثم|معه|معاه|طيب|يلا|بدي)$/;

/** Asks for something new: after one customer's work, it begins the next one's. */
const VERB = /^(ا|ن|ب)?(سجل|ضيف|ضف|حط|كتب)(لي|ي|ت|و)?$/;

/** «كمال جاب جوالين», «أم خالد جابت شراب», «جاب حمزة باور»: says whose it is without «على». */
const BROUGHT = /^((جاب|ترك)(ت|و|وا)?(لي|لنا)?|جايب(ه|ين)?|عنده|عندها)$/;

/** The longest name looked for before «جاب», in words. */
const LONGEST_NAME = 6;

/** Names that begin with a و of their own; before any other it is «and». */
const AND_NAMES = ['وليد', 'وائل', 'واءل', 'وايل', 'وسام', 'وسيم', 'وجدي', 'وجيه', 'وحيد', 'وديع', 'وداد', 'ورد', 'ورده', 'وصفي', 'وضاح', 'وعد', 'وفاء', 'وفا', 'وفيق', 'وهبه', 'وهيب', 'واصف', 'واصل'];

/** Things that begin with a و of their own. */
const AND_THINGS = ['ورق', 'ورقه', 'وصله', 'وصلات', 'وجبه', 'وجبات', 'وايت', 'واير'];

/** «جاب» as it may be written after a name, or before «بجوال». */
const NEARLY_BROUGHT = /^(جيب|جاي|جايه|جا|جات|جت|اجا|اجت|جاو)$/;

/** «على» as it may be written before a name. */
const NEARLY_ON = /^و?(عل|علا|عا|الي)$/;

/** Words of a name that say nothing about who it is. */
const COMMON = ['ابو', 'ام', 'ابن', 'عبد'];

/** What comes before the customer's name. */
const ON = ['علي', 'ع', 'عند', 'باسم'];

const PAID = ['واصل', 'كاش', 'نقدا', 'مدفوع', 'دفع'];

const SHEKEL = ['شيكل', 'شيقل', 'شواكل', 'شواقل'];
const TWO_SHEKELS = ['شيكلين', 'شيقلين'];

/** The same thing by other names; any of them may be the one on the price list. */
const SAME_NOUN = [
    ['جوال', 'موبايل', 'تلفون', 'محمول'],
    ['بوربانك', 'باوربانك', 'باوربنك', 'بوربنك', 'باور'],
    ['لابتوب', 'لاب'],
    ['مي', 'ميه', 'مويه'],
];

const SAME_WORD = [
    ['بدون', 'بلا'],
    ['شاحن', 'شواحن', 'الشاحن', 'شاحنه', 'شاحنها'],
    ['صغير', 'صغيره', 'صغار', 'زغيره', 'زغار'],
    ['كبير', 'كبيره', 'كبار'],
    ['وسط', 'متوسط', 'متوسطه'],
];

/** Written apart but one word: [first, beginning of the second, as one]. */
const JOINED = [
    [/^(و?)(باور|بور)$/, /^(بانك|بنك)/, null],
    [/^(و?)لاب$/, /^توب/, null],
    [/^(و?)من$/, /^(غير|دون)$/, 'بدون'],
];

const NUMBERS = new Map(
    [
        [1, 'واحد واحده وحده'],
        [2, 'اثنين اتنين تنين ثنتين تنتين اثنان'],
        [3, 'ثلاث ثلاثه تلات تلاته تلت ثلث'],
        [4, 'اربع اربعه'],
        [5, 'خمس خمسه'],
        [6, 'ست سته'],
        [7, 'سبع سبعه'],
        [8, 'ثمان ثماني ثمانيه تمان تمنيه تمانيه تمن ثمن'],
        [9, 'تسع تسعه'],
        [10, 'عشر عشره'],
        [11, 'احدعش احدعشر حداعش حداشر'],
        [12, 'اثناعش اثناعشر اطنعش طنعش اتناشر'],
        [13, 'ثلاثطعش تلتطعش تلاتاشر'],
        [14, 'اربعطعش اربعتاشر'],
        [15, 'خمسطعش خمستاشر'],
        [16, 'سطعش ستاشر'],
        [17, 'سبعطعش سبعتاشر'],
        [18, 'ثمنطعش تمنطعش تمنتاشر'],
        [19, 'تسعطعش تسعتاشر'],
        [20, 'عشرين'],
        [30, 'ثلاثين تلاتين'],
        [40, 'اربعين'],
        [50, 'خمسين'],
        [60, 'ستين'],
        [70, 'سبعين'],
        [80, 'ثمانين تمانين'],
        [90, 'تسعين'],
        [100, 'مئه'],
    ].flatMap(([value, said]) => said.split(' ').map((word) => [word, value])),
);

/**
 * @param {string} said
 * @param {{id: number, name: string}[]} items the price list
 * @param {string[]} names the customers: with them a name is found even when
 *   the phone wrote the «على» before it wrong, joined to it, or not at all
 * @returns {{
 *   said: string, customer: string, paid: boolean, unknown: string[],
 *   lines: {item: object|null, choices: object[], quantity: number, price: number|null}[],
 * }[]} one for each customer, in order; a line has either its item (without an id when it is not
 *   on the price list), or the choices it could be
 */
export function readSpokenWork(said, items, names = []) {
    const catalogue = items.map(describeItem);
    const known = knownNames(names);
    const orders = [];
    let words = tidyWords(splitWords(said), known, catalogue);

    while (words.length > 0) {
        // Where the next customer's work begins is only known once it is reached,
        // so this one's is read again up to there.
        const { end } = readOrder([...words], catalogue, known);
        const { order } = readOrder(words.slice(0, end), catalogue, known);

        addOrder(orders, order);
        words = words.slice(end);
    }

    return orders;
}

/**
 * Puts what was said next with the orders so far. It is a new one, unless it
 * completes the last: «على كمال جوالين … وشراب», or «جوالين … على كمال» with a
 * pause in the middle. Work with something in it that wasn't understood may
 * have lost its name, so it is never put on the customer before.
 */
export function addOrder(orders, order) {
    const last = orders.at(-1);

    const nameless = !order.customer && order.lines.length > 0 && order.unknown.length > 0;

    if (!last || (last.customer && nameless) || (order.customer && (last.customer || order.lines.length > 0))) {
        orders.push(order);
        return;
    }

    last.said += ` ${order.said}`;
    last.customer ||= order.customer;
    last.lines.push(...order.lines);
    last.unknown.push(...order.unknown);
    last.paid ||= order.paid;
}

/** Reads one customer's work, and where it ends: at the next one's, or with the words. */
function readOrder(words, catalogue, known) {
    const said = words.map((part) => part.raw).join(' ');
    const lines = [];
    const name = [];
    const unknown = [];
    let paid = false;
    let price = null;
    let i = 0;

    /** «جوال على كمال …»: what follows the name may be his, or the beginning of the next one's. */
    let workFirst = false;
    let afterName = null;
    let end = null;

    /** Where the «على» of the name is, and where the name ends. */
    let nameAt = null;
    let nameTo = null;

    /** Where the first item was said. */
    let firstLine = null;

    /** Where the last item was said, while nothing else can be its price. */
    let lastLine = null;

    /** Right after a «جاب». */
    let afterBrought = null;

    const word = (index) => words[index]?.word ?? '';
    const raw = (from, to) => words.slice(from, to).map((part) => part.raw).join(' ');

    /** Words missed in a row are shown as one. */
    const miss = (from, to) => {
        const last = unknown.at(-1);

        if (last?.to === from) {
            last.to = to;
        } else {
            unknown.push({ from, to });
        }

        i = to;
    };

    const isVerb = (index) => withoutAnd(word(index)).some((part) => VERB.test(part));
    const isPaid = (index) => withoutAnd(word(index)).some((part) => PAID.includes(part));
    const isFiller = (index) => withoutAnd(word(index)).some((part) => FILLER.test(part));
    const isBrought = (index) => withoutAnd(word(index)).some((part) => BROUGHT.test(part));

    /** «علي حسن جاب جوال»: written like «على», but his name; not after «سجل», or items waiting for an owner. */
    const isNamedLikeOn = (index) =>
        withoutAnd(word(index)).some((part) => ['علي', 'باسم'].includes(part)) &&
        !isVerb(index - 1) &&
        (((name.length > 0 || lines.length === 0) && nameEnd(index) !== null) || (!/ى$/.test(words[index].raw) && bareName(index) !== null));

    const isOn = (index) => withoutAnd(word(index)).some((part) => ON.includes(part)) && index + 1 < words.length && !isNamedLikeOn(index);

    /** «على الحساب» is how it is paid, not who owes it. */
    const isOnAccount = (index) => ON.includes(word(index)) && ['الحساب', 'حسابه', 'حسابها'].includes(word(index + 1));

    /**
     * A quantity (if any) and an item, like «3 جوالات»; the word may carry a و.
     * An item without its noun («بدون شاحن») only starts a list or follows a و.
     */
    const readLine = (index, { inName = false } = {}) => {
        for (const first of withoutAnd(word(index))) {
            const headless = !inName && (unknown.at(-1)?.to !== index || first !== word(index)) && (lines.length === 0 || first !== word(index) || word(index - 1) === 'و');
            const number = readNumber(words, index, first);
            const quantity = number && Number.isInteger(number.value) && number.value > 0 ? number.value : null;
            const at = quantity ? number.next : index;
            const found = readItem(words, at, quantity ? word(at) : first, catalogue, headless);

            if (found) {
                return { ...found, quantity: quantity ?? found.quantity };
            }
        }

        return null;
    };

    /** Where «جاب» is, when the words from `index` up to it are a name; or null. */
    const nameEnd = (index) => {
        let at = index + 1;

        while (at < words.length && at - index <= LONGEST_NAME && !isBrought(at)) {
            at++;
        }

        // «… وجاب شراب»: the same customer, who brought more.
        if (at - index > LONGEST_NAME || !BROUGHT.test(word(at))) {
            return null;
        }

        for (let i = index + 1; i < at; i++) {
            const item = !['ابو', 'ام'].includes(word(i - 1)) && readLine(i, { inName: true });

            if (isVerb(i) || readPrice(words, i) || (isPaid(i) && i + 1 < at) || (item && item.next < at)) {
                return null;
            }
        }

        const item = readLine(index);

        // «مي جابت شراب»: an item's name, and hers. Right after «جاب» it is what he brought.
        return !item || (item.next === at && index !== afterBrought && readLine(at + 1)) ? at : null;
    };

    /**
     * A customer's name with no «على» or «جاب» to say so. One word of it must
     * have the work right after it: «سكر» may be a customer, or what was ground.
     */
    const bareName = (index) => {
        const run = knownRun(words, index, known);
        const next = index + (run?.length ?? 0);

        if (!run || isBrought(next) || (withoutAnd(word(next)).some((part) => ON.includes(part)) && next + 1 < words.length)) {
            return null;
        }

        const line = readLine(index);

        if (line && line.next >= next) {
            return null;
        }

        if (run.length > 1) {
            return run;
        }

        const alone = !isPaid(index) && !isFiller(index) && !isVerb(index) && (run.full || unknown.at(-1)?.to !== index);

        return alone && (next === words.length || isPaid(next) || readLine(next)) ? run : null;
    };

    /** «… طحن سكر بخمسة»: words up to a price, so work and not more of the name. */
    const isPricedWork = (index) => {
        for (let at = index; at < words.length && at - index < LONGEST_NAME; at++) {
            if (readPrice(words, at)) {
                return at > index;
            }

            if (isOn(at) || isVerb(at) || isBrought(at) || isPaid(at) || readLine(at, { inName: true })) {
                return false;
            }
        }

        return false;
    };

    /** «باور على كمال شراب على حمزة»: items with «على» after them are the next one's. */
    const isWorkForNext = (index) => {
        let line = readLine(index, { inName: true });

        for (let next = line; next; next = readLine(next.next, { inName: true })) {
            line = next;
        }

        return Boolean(line) && (isOn(line.next) || bareName(line.next) !== null);
    };

    /** «طحن سكر»: said with a price, so it is work that is not on the price list. Null when it begins with a number. */
    const freeItem = (from, to) => {
        if (readNumber(words, from)) {
            return null;
        }

        const and = /^و../.test(word(from)) && !AND_THINGS.includes(word(from));
        const said = raw(from, to);

        return { id: null, name: and ? said.slice(1) : said, price: null };
    };

    /**
     * Gives a price to what was said in words of its own up to `index`, if that
     * is what is there: «طحن سكر», or «طحن قهوة» with an item's name in it.
     */
    const priceFree = (index, value) => {
        const before = unknown.at(-1);
        const withItem = before && lastLine?.to === index && lastLine.from === before.to && !word(lastLine.from).startsWith('و') && lines.at(-1).quantity === 1;
        const item = before && (before.to === index || withItem) ? freeItem(before.from, index) : null;

        // «بطارية وطحن سكر على كمال بخمسة»: it may be the battery's.
        if (!item || (index === nameAt && lines.some((line) => line.price === null && line.item?.price === null && !withItem))) {
            return false;
        }

        if (withItem) {
            lines.pop();
        }

        unknown.pop();
        lines.push({ item, choices: [], quantity: 1, price: value });
        lastLine = null;

        return true;
    };

    const readName = () => {
        workFirst = lines.length > 0;

        if (['حساب', 'الزبون'].includes(word(i)) && i + 1 < words.length) {
            i++;
        }

        const start = i;
        const run = knownRun(words, start, known);

        while (i < words.length) {
            const startsWithAnd = word(i).startsWith('و');
            // «على كمال بدون شاحن»: about the phone, and it changes the price, so it must not pass as his name.
            const ended = name.length > 0 && (sameWord(word(i), 'بدون') || isPaid(i) || isBrought(i) || isOnAccount(i) || readPrice(words, i));

            // Once there is work, only «و» can bring more of it: a name may have any word in it.
            const more = startsWithAnd || lines.length === 0;
            const at = word(i) === 'و' ? i + 1 : i;

            // Exactly a customer's name so far: what may be something else is.
            const whole = run?.full && i - start === run.length;

            if (whole && (readLine(at, { inName: true }) || bareName(i) || (run.length > 1 && isPricedWork(at)))) {
                return;
            }

            const next = name.length > 0 && (isVerb(at) || (startsWithAnd && isOn(at)) || isWorkForNext(at));

            if (ended || next || (name.length > 0 && more && readLine(at, { inName: true }))) {
                return;
            }

            name.push(words[i++].raw);
            nameTo = i;
        }
    };

    while (i < words.length && end === null) {
        if (isOnAccount(i)) {
            i += 2;
            continue;
        }

        if (isOn(i)) {
            if (name.length > 0) {
                // «جوال على كمال وشراب على حمزة»: said that way round, the شراب is حمزة's.
                // «وعلى حمزة» begins there, whatever came before it.
                end = word(i).startsWith('و') ? i : (afterName ?? i);
                continue;
            }

            nameAt = i++;
            readName();
            continue;
        }

        if (isVerb(i)) {
            if (name.length > 0 && lines.length > 0) {
                end = i;
            } else {
                i++;
            }

            continue;
        }

        if (isBrought(i)) {
            let next = i + 1;

            while (next < words.length && isFiller(next)) {
                next++;
            }

            const more = next === words.length || readLine(next) || isOn(next) || isPaid(next) || readPrice(words, next) || (name.length > 0 && lines.length === 0);

            if (!more && name.length > 0) {
                // «كمال جاب باور، جاب حمزة شراب»
                end = i;
                continue;
            }

            i = next;
            afterBrought = i;

            if (!more) {
                // «جاب حمزة شراب»
                readName();
            }

            continue;
        }

        // «كمال جاب …». «زيد» is «add» and a name; «واصل» is paid and, right before «جاب», a name.
        const free = !readPrice(words, i) && (!isFiller(i) || withoutAnd(word(i)).includes('زيد'));
        const brought = free ? nameEnd(i) : null;

        if (brought !== null && (!isPaid(i) || brought === i + 1)) {
            if (name.length > 0 || lines.length > 0) {
                end = i;
                continue;
            }

            const and = word(i).startsWith('و') && word(i).length > 2 && !AND_NAMES.includes(word(i));

            name.push(and ? words[i].raw.slice(1) : words[i].raw, ...words.slice(i + 1, brought).map((part) => part.raw));
            i = brought + 1;
            afterBrought = i;
            continue;
        }

        const bare = bareName(i);

        if (bare) {
            if (name.length > 0) {
                end = bare.and ? i : (afterName ?? i);
                continue;
            }

            // «محمد أبو سامي» while أبو سامي is a customer: all of it is the name, or it would be taken for him.
            if (unknown.at(-1)?.to === i) {
                name.push(raw(unknown.pop().from, i));
            }

            if (bare.and) {
                words[i] = { raw: words[i].raw.slice(1), word: word(i).slice(1) };
            }

            nameAt = i;
            readName();
            continue;
        }

        const line = readLine(i);

        if (line) {
            firstLine ??= i;

            if (name.length > 0 && workFirst) {
                afterName ??= i;
            }

            const from = i;
            i = line.next;
            lastLine = { from, to: i };
            const own = readPrice(words, i);

            if (own && line.quantity === 1) {
                line.price = own.value;
                i = own.next;
            }

            lines.push({ item: line.item, choices: line.choices, quantity: line.quantity, price: line.price ?? null });

            if (own && line.price) {
                // «طحن قهوة بخمسة»: one thing, not a قهوة.
                priceFree(lastLine.to, own.value);
                lastLine = null;
            }

            continue;
        }

        const cost = readPrice(words, i);

        if (cost) {
            const ofName = name.length > 0 && nameAt !== null && i === nameTo;

            if (priceFree(ofName ? nameAt : i, cost.value)) {
                // «طحن سكر على كمال 5 شيكل وكشاف …»: what comes now may be the next one's.
                workFirst ||= ofName;
                i = cost.next;
                continue;
            }

            if (price) {
                unknown.push(price);
            }

            price = { value: cost.value, from: i, to: cost.next };
            i = cost.next;
            continue;
        }

        if (isPaid(i)) {
            paid = true;
            i++;
            continue;
        }

        const to = nameAfterTo(words[i]);

        if (isFiller(i)) {
            i++;
        } else if (to && name.length > 0) {
            end = word(i).startsWith('و') ? i : (afterName ?? i);
        } else if (to) {
            nameAt = i;
            words[i] = to;
            readName();
        } else {
            if (name.length > 0 && workFirst && lines.at(-1)?.item?.id === null) {
                afterName ??= i;
            }

            miss(i, i + 1);
        }
    }

    // A price at the end is the item's only when there is one of one item: «جوالين بثلاثة» may be for both or each.
    if (price && lines.length === 1 && lines[0].quantity === 1 && lines[0].price === null) {
        lines[0].price = price.value;
    } else if (price) {
        unknown.push(price);
    }

    // «كمال باور», «باور كمال»: one thing not understood, where a name is said. The user sees whose it is taken for.
    const [only] = unknown;

    if (name.length === 0 && firstLine !== null && unknown.length === 1 && only.to - only.from <= LONGEST_NAME) {
        const inPlace = only.to <= firstLine || (only.to === words.length && !word(only.from).startsWith('و'));
        const asName = words.slice(only.from, only.to).every((part, index) => !sameWord(part.word, 'بدون') && !/\d/.test(part.word) && !readNumber(words, only.from + index));

        if (inPlace && asName && only !== price) {
            name.push(raw(only.from, only.to).replace(/^و(?=\S{3})/, (and) => (AND_NAMES.includes(word(only.from)) ? and : '')));
            unknown.pop();
        }
    }

    return {
        end: end ?? words.length,
        order: {
            said,
            lines,
            customer: name.join(' '),
            paid,
            unknown: unknown.sort((a, b) => a.from - b.from).map(({ from, to }) => raw(from, to)),
        },
    };
}

/**
 * The one customer a spoken name surely means: the only one called exactly
 * that, or the only one with its words. With two it could be, or a name only
 * close to it, null: the user picks.
 */
export function sureCustomer(customers, said) {
    const ranked = customers.map((customer) => ({ customer, rank: searchRank(customer.name, said) })).filter(({ rank }) => rank !== null);
    // The very name, then its words, then its words but for an ال («الحلاق» for حلاق): the first that anyone has.
    const levels = [(rank) => rank === 0, (rank) => rank <= 2, (rank) => rank === CLOSE];
    const found = levels.map((fits) => ranked.filter(({ rank }) => fits(rank))).find((some) => some.length > 0) ?? [];

    return said && found.length === 1 ? found[0].customer : null;
}

/**
 * What was heard, from the browser's recognition results. Some phones repeat
 * the sentence so far in each result instead of only what was added.
 */
export function heardText(results) {
    return results
        .map((result) => result[0].transcript.trim())
        .reduce((text, part) => (normalizeSearch(part).startsWith(normalizeSearch(text)) ? part : `${text} ${part}`), '')
        .trim();
}

/** «جاب جوالين», said after a pause: the name came before it. */
export const startsWithBrought = (said) => BROUGHT.test(splitWords(said)[0]?.word ?? '');

/** The reading with most sense in it, of the sentences it may have been; the likeliest first. */
export function bestReading(sentences, items, names = []) {
    const known = knownNames(names);

    /** «أبو حليم» and «أبو حليب» sound the same: the one who is a customer was meant. */
    const nameSense = (customer) => {
        const run = knownRun(splitWords(customer), 0, known);

        return names.length === 0 || (run && run.length === splitWords(customer).length) ? 2 + (run?.full ? 1 : 0) : 1;
    };
    const sense = ({ orders }) => orders.reduce((sum, { lines, customer, unknown }) => sum + (lines.length > 0 ? 2 : -1) + (customer ? nameSense(customer) : -1) - unknown.length, 0);

    return sentences
        .map((said) => ({ said, orders: readSpokenWork(said, items, names) }))
        .reduce((best, reading) => (sense(reading) > sense(best) ? reading : best));
}

/**
 * The customers' names by their letters alone («ابوحليب» = أبو حليب), and every
 * part of them in a row: «أبو سامي» of أبو سامي الطويل. True for a whole name.
 */
function knownNames(names) {
    const known = new Map();

    for (const name of names) {
        const parts = normalizeSearch(name).split(' ').filter(Boolean);

        parts.forEach((first, from) => {
            for (let to = from + 1; to <= Math.min(parts.length, from + LONGEST_NAME); to++) {
                const run = parts.slice(from, to);
                const letters = run.join('');

                if (letters.length < 3 || run.every((part) => COMMON.includes(part) || /^\d+$/.test(part))) {
                    continue;
                }

                known.set(letters, known.get(letters) || to - from === parts.length);

                if (first.startsWith('ال') && letters.length > 4) {
                    known.set(letters.slice(2), known.get(letters.slice(2)) || false);
                }
            }
        });
    }

    return known;
}

/** The longest of the customers' names that begins at `index`, or null; `and` when it is said with a و. */
function knownRun(words, index, known) {
    for (let length = Math.min(LONGEST_NAME, words.length - index); known.size > 0 && length > 0; length--) {
        const letters = words.slice(index, index + length).map(({ word }) => word).join('');

        for (const [and, part] of [[false, letters], ...(/^و.{3}/.test(letters) ? [[true, letters.slice(1)]] : [])]) {
            if (known.has(part)) {
                return { length, full: known.get(part), and };
            }
        }
    }

    return null;
}

/** Puts right what the phone writes wrong around a customer's name: «علابو سامي», «أبو سامي جيب باور», «جاء بجوال». */
function tidyWords(words, known, catalogue) {
    const tidy = [];
    const rest = [...words];

    while (rest.length > 0) {
        const run = knownRun(rest, 0, known);

        if (run) {
            tidy.push(...rest.splice(0, run.length));

            if (NEARLY_BROUGHT.test(rest[0]?.word ?? '')) {
                rest[0] = { ...rest[0], word: 'جاب' };
            }

            // «جاب» itself is looked at next.
            if (!BROUGHT.test(rest[0]?.word ?? '')) {
                continue;
            }
        }

        const part = rest.shift();
        const next = rest[0];
        const brings = /^ب../.test(next?.word ?? '') && catalogue.some(({ noun }) => countOf(next.word.slice(1), noun) !== null);

        if (brings && (BROUGHT.test(part.word) || NEARLY_BROUGHT.test(part.word))) {
            tidy.push({ ...part, word: 'جاب' });
            rest[0] = { ...next, word: next.word.slice(1) };
            continue;
        }

        if (NEARLY_ON.test(part.word) && knownRun(rest, 0, known)) {
            tidy.push({ raw: part.raw, word: part.word.startsWith('و') ? 'وعلي' : 'علي' });
            continue;
        }

        const on = ['علي', 'عل', 'ع'].flatMap((joined) => [joined, `و${joined}`]).find((joined) => {
            const name = { raw: part.raw.slice(joined.length), word: part.word.slice(joined.length) };
            const found = part.word.startsWith(joined) && name.word.length >= 3 && knownRun([name, ...rest], 0, known);

            return found && !found.and && (found.full || found.length > 1 || name.word.length > 3);
        });

        if (on) {
            tidy.push({ raw: part.raw.slice(0, on.length), word: on.startsWith('و') ? 'وعلي' : 'علي' });
            rest.unshift({ raw: part.raw.slice(on.length), word: part.word.slice(on.length) });
            continue;
        }

        tidy.push(part);
    }

    return tidy;
}

/** Each word as it was said (for names) and as it is compared. */
function splitWords(said) {
    const text = String(said ?? '').replace(/₪\s*([\d٠-٩.,٫]+)|₪/g, (sign, amount) => (amount ? `${amount} شيكل` : ' شيكل'));
    const parts = (text.match(/[\d٠-٩]+[.,٫][\d٠-٩]+|[\d٠-٩]+(?=[ء-ي])|[\p{L}\p{M}\p{N}ـ]+/gu) ?? [])
        .map((raw) => ({ raw, word: /[.,٫]/.test(raw) ? latin(raw).replace(/[,٫]/, '.') : normalizeSearch(raw) }))
        .filter(({ word }) => word !== '');

    return parts.reduce((words, part) => {
        const before = words.at(-1);
        const joined = before && JOINED.find(([first, second]) => first.test(before.word) && second.test(part.word));

        if (joined) {
            const and = before.word.match(joined[0])[1];

            words[words.length - 1] = { raw: `${before.raw} ${part.raw}`, word: joined[2] ? and + joined[2] : before.word + part.word };
        } else {
            words.push(part);
        }

        return words;
    }, []);
}

const latin = (text) => text.replace(/[٠-٩]/g, (digit) => String(digit.charCodeAt(0) - 0x0660));

/** The word itself first: «وسط» and «واحد» begin with a و of their own. */
const withoutAnd = (word) => (word.startsWith('و') && word.length > 2 ? [word, word.slice(1)] : [word]);

/** «لكمال» = على كمال, «للحلاق» and «عالحلاق» = على الحلاق; with a و too, unless it may be a name (وليد). */
function nameAfterTo({ raw, word }) {
    if (/^و(لل|عال|ل.{4})/.test(word)) {
        return nameAfterTo({ raw: raw.slice(1), word: word.slice(1) });
    }

    if (/^(لل|عال)..+/.test(word)) {
        const rest = raw.replace(/^(لل|عال)/, 'ال');

        return { raw: rest, word: normalizeSearch(rest) };
    }

    return word.startsWith('ل') && word.length > 3 ? { raw: raw.slice(1), word: word.slice(1) } : null;
}

/** A number in digits or words, from `index` on; `first` is that word without its و. */
function readNumber(words, index, first = words[index]?.word) {
    if (/^\d+(\.\d+)?$/.test(first ?? '')) {
        return { value: Number(first), next: index + 1 };
    }

    const value = NUMBERS.get(first);

    if (value === undefined) {
        return null;
    }

    const after = words[index + 1]?.word ?? '';

    if (value < 10 && ['عشر', 'عشره'].includes(after)) {
        return { value: value + 10, next: index + 2 };
    }

    const tens = after.startsWith('و') ? NUMBERS.get(after.slice(1)) : undefined;

    return value < 10 && tens >= 20 && tens < 100 ? { value: value + tens, next: index + 2 } : { value, next: index + 1 };
}

/** «بثلاثة», «ب 3», «3 شيكل», «بشيكلين ونص». */
function readPrice(words, index) {
    const first = words[index]?.word ?? '';
    const by = first.startsWith('ب');
    const amount = by ? first.slice(1) : first;
    const at = amount === '' ? index + 1 : index;
    let price = null;

    if (TWO_SHEKELS.includes(amount) || (by && SHEKEL.includes(amount))) {
        price = { value: TWO_SHEKELS.includes(amount) ? 2 : 1, next: index + 1 };
    } else if (first !== '') {
        const number = readNumber(words, at, amount || undefined);

        price = number && (by || SHEKEL.includes(words[number.next]?.word)) ? number : null;
    }

    if (!price) {
        return null;
    }

    let { value, next } = price;

    for (let more = 0; more < 2; more++) {
        const word = words[next]?.word;

        if (word === 'ونص' || word === 'وربع') {
            value += word === 'ونص' ? 0.5 : 0.25;
            next++;
        } else if (SHEKEL.includes(word)) {
            next++;
        }
    }

    return { value, next };
}

/** «بطارية 18A» is a بطاريه, told from the others by 18. */
function describeItem(item) {
    const [noun, ...rest] = splitWords(item.name).map(({ word }) => sizeOf(word));
    const or = rest.indexOf('او');

    return {
        item,
        noun,
        rest: rest.filter((word) => word !== 'او'),
        // What the item is called for short: «مي» or «عصير», «ثلج», «بدون شاحن».
        short: [rest[0], or >= 0 ? rest[or + 1] : undefined].filter((word) => word && !/^\d/.test(word)),
    };
}

const sizeOf = (word) => word.replace(/^(\d+)(a|امبير)$/, '$1');

/**
 * The item at `index`, by its noun and then the words that tell it from others
 * with the same noun. Without the noun only when `headless` («واثنين بدون شاحن»).
 */
function readItem(words, index, first, catalogue, headless) {
    let count = null;
    let group = catalogue.filter(({ noun }) => {
        const found = countOf(first, noun);
        count ??= found;

        return found !== null;
    });
    let next = index + 1;
    const named = group.length > 0;

    if (!named) {
        group = headless ? catalogue.filter(({ short }) => short.some((word) => sameWord(first, word) || countOf(first, word) !== null)) : [];

        if (group.length === 0) {
            return null;
        }

        next = index;
        count = 1;
    } else {
        // «جوال واحد», «جوالين اثنين»: the number only repeats it.
        const again = readNumber(words, next);

        if (again && again.value === count && !SHEKEL.includes(words[again.next]?.word)) {
            next = again.next;
        }
    }

    const told = [];

    while (next < words.length) {
        const size = readNumber(words, next);
        const word = next === index ? first : size ? String(size.value) : sizeOf(words[next].word);
        const matching = group.filter(({ rest }) => rest.some((part) => !told.includes(part) && sameWord(word, part)));

        if (matching.length === 0) {
            break;
        }

        told.push(...matching[0].rest.filter((part) => sameWord(word, part)));
        group = matching;
        next = size && next !== index ? size.next : next + 1;

        if (words[next]?.word === 'امبير') {
            next++;
        }
    }

    // With its charger is the plain item, unless the price list says otherwise.
    if (told.length === 0 && words[next]?.word === 'مع' && sameWord(words[next + 1]?.word ?? '', 'شاحن')) {
        next += 2;
    }

    // «بطارية» is the item called just that, if there is one; «مي» alone is any of them.
    const exact = group.filter(({ rest }) => named && rest.length === told.length);
    const found = (exact.length > 0 ? exact : group).map(({ item }) => item);

    return { item: found.length === 1 ? found[0] : null, choices: found.length === 1 ? [] : found, quantity: count, next };
}

const sameWord = (word, other) => word === other || SAME_WORD.some((same) => same.includes(word) && same.includes(other));

/** How many a noun says by itself: جوال 1, جوالين 2, جوالات 1 (the number comes before it); null for another noun. */
function countOf(said, noun) {
    const word = said.startsWith('ال') && said.length > 4 ? said.slice(2) : said;

    for (const name of SAME_NOUN.find((same) => same.includes(noun)) ?? [noun]) {
        const stem = name.endsWith('ه') ? name.slice(0, -1) : name;
        const joint = name.endsWith('ه') ? `${stem}ت` : stem;

        if ([`${joint}ين`, `${joint}ان`].includes(word)) {
            return 2;
        }

        if ([name, `${stem}ات`].includes(word)) {
            return 1;
        }
    }

    return null;
}
