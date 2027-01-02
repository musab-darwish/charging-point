import { choiceElement, missedText } from './item-choice';
import { addOrder, bestReading, heardText, startsWithBrought } from './spoken-work';
import { fillEntry } from './work-entry';
import { openGroup } from './work-group';

/** Palestinian Arabic first; the next when the browser doesn't know it. */
const LANGUAGES = ['ar-PS', 'ar-JO', 'ar'];

/** Sentences the browser may offer for what it heard. */
const ALTERNATIVES = 5;

/** Nothing heard this many times in a row: whoever was talking has left. */
const MOST_SILENCES = 3;

/** The names are asked for when the mic opens, so they are nearly always there first. */
const NAMES_WAIT_MS = 2000;

const MODE_KEY = 'voice-mode';

const EXAMPLES = {
    one: 'مثل: أبو سامي جاب 3 جوالات',
    several: 'مثل: أبو سامي جاب جوالين، وحمزة جاب شراب',
};

const PROBLEMS = {
    'not-allowed': 'الميكروفون غير مسموح لهذا الموقع. اسمح به من إعدادات الموقع في المتصفح، ثم أعد المحاولة.',
    'service-not-allowed': 'خدمة التعرّف على الصوت غير متاحة في هذا المتصفح. استخدم كروم.',
    'audio-capture': 'لم يُعثر على ميكروفون في هذا الجهاز.',
    network: 'تعذّر الوصول إلى خدمة التعرّف على الصوت. تحقق من الإنترنت وأعد المحاولة.',
};

/**
 * Recording work by voice: the browser turns speech into text, spoken-work.js
 * reads it, and a window opens filled in. For one customer that is the usual
 * recording window, at the first pause. For several it goes on listening
 * until «تم», then opens the group window (work-group.js). Nothing is recorded
 * until the user presses a button there.
 */
export function initVoiceEntry() {
    const Recognition = window.SpeechRecognition ?? window.webkitSpeechRecognition;
    const dialog = document.querySelector('[data-voice]');

    if (!dialog || !fillEntry || !openGroup || !Recognition) {
        return;
    }

    const title = dialog.querySelector('[data-voice-title]');
    const text = dialog.querySelector('[data-voice-text]');
    const error = dialog.querySelector('[data-voice-error]');
    const list = dialog.querySelector('[data-voice-orders]');
    const modes = dialog.querySelector('[data-voice-modes]');
    const done = dialog.querySelector('[data-voice-done]');
    const again = dialog.querySelector('[data-voice-again]');
    const entry = document.querySelector('[data-work-entry]');
    const items = [...document.querySelectorAll('[data-work-form] [data-add-item]')].map((button) => JSON.parse(button.dataset.addItem));

    let recognition = null;
    let names = [];
    let namesComing = null;
    let language = 0;
    let latest = null; // The sentence being read
    let several = false;
    let orders = []; // Gathered so far, for several customers
    let silences = 0;
    let unclear = ''; // Said last and not understood: a name, perhaps, with «جاب …» to come
    let finishing = false;

    const show = (state, heading, problem = '') => {
        dialog.dataset.state = state;
        title.textContent = heading;
        error.textContent = problem;
        error.hidden = problem === '';
        again.hidden = state !== 'stopped';
        again.textContent = orders.length > 0 ? 'متابعة' : 'إعادة المحاولة';
        done.hidden = state === 'stopped' && orders.length === 0;
    };

    const showOrders = () => {
        list.hidden = orders.length === 0;
        list.replaceChildren(...orders.map(orderElement));
        list.lastElementChild?.scrollIntoView({ block: 'nearest' });
    };

    /** Whatever the recognition still has to say is no longer wanted. */
    const drop = () => {
        latest = null;
        const dropped = recognition;
        recognition = null;
        dropped?.abort();
    };

    const openWith = async (found, said) => {
        show('reading', 'لحظة…');

        let open;

        if (several || found.length > 1) {
            open = await openGroup(found);
            entry.close();
        } else {
            const [order] = found;
            const filled = await fillEntry({ ...order, lines: order.lines.filter(({ item }) => item) });

            showHeard({ ...order, said }, filled.addItem);
            open = filled.open;
        }

        // Closed first: the window under it can't take the focus before that.
        orders = [];
        dialog.close();
        open();
    };

    const finish = () => {
        if (orders.length > 0) {
            openWith(orders);
        } else {
            show('stopped', 'لم يُسمع كلام', 'اذكر اسم الزبون وأصنافه، ثم اضغط «تم».');
        }
    };

    /** The customers' names, as they are now; without them (no connection) the last ones, or «على» and «جاب» alone. */
    const fetchNames = async () => {
        try {
            const response = await fetch(dialog.dataset.namesUrl, { headers: { Accept: 'application/json' }, signal: AbortSignal.timeout(NAMES_WAIT_MS) });

            names = response.ok ? await response.json() : names;
        } catch {
            // As said above.
        }
    };

    /** What a pause in the talking left us with. */
    const use = async (sentences) => {
        const turn = (latest = {});
        await namesComing;

        // Cancelled, or started again, while waiting.
        if (turn !== latest || !dialog.open) {
            return;
        }

        latest = null;

        const { said, orders: found } = bestReading(sentences.map((sentence) => (unclear && startsWithBrought(sentence) ? `${unclear} ${sentence}` : sentence)), items, names);
        const useful = found.filter(({ lines, customer, paid }) => lines.length > 0 || customer || (paid && orders.length > 0));

        if (!several) {
            if (useful.length === 0) {
                show('stopped', 'لم يُفهم الكلام', 'لم يُعثر على صنف ولا على اسم زبون. قل مثلاً: أبو سامي جاب جوالين.');
            } else {
                openWith(useful, said);
            }

            return;
        }

        unclear = useful.length === 0 ? said : '';
        useful.forEach((order) => addOrder(orders, order));
        showOrders();

        if (finishing) {
            finish();
        } else {
            listen(useful.length === 0 ? `لم يُفهم: «${said}». أعد قوله.` : '');
        }
    };

    const listen = (notice = '') => {
        drop();
        text.textContent = '';
        finishing = false;
        show('listening', orders.length > 0 ? 'أكمل، أو اضغط «تم»' : 'تكلّم الآن', notice);

        const current = new Recognition();
        let results = [];
        let problem = null;

        recognition = current;
        current.lang = LANGUAGES[language];
        current.interimResults = true;
        current.maxAlternatives = ALTERNATIVES;

        current.addEventListener('result', (event) => {
            if (recognition === current) {
                results = Array.from(event.results);
                text.textContent = heardText(results);
            }
        });

        current.addEventListener('error', (event) => (problem = event.error));

        // Always comes last: after a pause in the talking, «تم», or an error.
        current.addEventListener('end', () => {
            if (recognition !== current) {
                return;
            }

            recognition = null;

            if (problem === 'language-not-supported' && language < LANGUAGES.length - 1) {
                language++;
                listen();
                return;
            }

            const said = heardText(results);

            if (said !== '') {
                silences = 0;
                use(results.length === 1 ? Array.from(results[0]).map(({ transcript }) => transcript.trim()) : [said]);
            } else if (several && finishing) {
                finish();
            } else if (several && !PROBLEMS[problem] && ++silences < MOST_SILENCES) {
                listen();
            } else {
                show('stopped', PROBLEMS[problem] || orders.length === 0 ? 'لم يُسمع كلام' : 'توقف الاستماع', PROBLEMS[problem] ?? (orders.length > 0 ? '' : 'قرّب الجوال وأعد المحاولة.'));
            }
        });

        try {
            current.start();
        } catch {
            recognition = null;
            show('stopped', 'لم يُسمع كلام', 'تعذّر تشغيل الميكروفون. أعد المحاولة.');
        }
    };

    const setMode = (mode) => {
        several = mode === 'several';
        modes.querySelector(`[value="${mode}"]`).checked = true;
        dialog.querySelector('[data-voice-example]').textContent = EXAMPLES[mode];
    };

    const start = () => {
        silences = 0;
        unclear = '';
        listen();
    };

    document.querySelectorAll('[data-open-voice]').forEach((button) => {
        button.hidden = false;
        button.addEventListener('click', () => {
            // From a window already filled in, it is for more of the same.
            const fixed = button.dataset.openVoice;

            modes.hidden = Boolean(fixed);
            setMode(fixed || remembered());
            orders = [];
            showOrders();
            namesComing = fetchNames();
            dialog.showModal();
            start();
        });
    });

    modes.addEventListener('change', ({ target }) => {
        remember(target.value);
        setMode(target.value);
        orders = [];
        showOrders();
        start();
    });

    done.addEventListener('click', () => {
        finishing = true;

        if (recognition) {
            recognition.stop();
        } else if (!latest) {
            // Otherwise the last sentence is still being read, and that ends it.
            finish();
        }
    });

    again.addEventListener('click', start);

    dialog.querySelector('[data-voice-cancel]').addEventListener('click', () => {
        drop();
        dialog.close();
    });

    // Escape, or Back on a phone, by accident: as «تم», so the customers said so far aren't lost.
    dialog.addEventListener('cancel', (event) => {
        if (orders.length > 0) {
            event.preventDefault();
            done.click();
        }
    });

    dialog.addEventListener('close', drop);
}

/** «كمال · 2 جوال، 1 شراب»: a look at what was understood, while going on. */
function orderElement({ customer, lines, unknown, paid }) {
    const item = document.createElement('li');
    item.className = 'flex flex-wrap items-baseline gap-x-2 py-2';

    const add = (content, tone) => {
        const part = document.createElement('span');
        part.className = tone;
        part.textContent = content;
        item.append(part);
    };

    add(customer || 'لمن؟', customer ? 'font-bold' : 'font-bold text-debit');
    add(lines.length > 0 ? lines.map(({ item: one, choices, quantity }) => `${quantity} ${one ? one.name : `${choices[0].name.split(' ')[0]}؟`}`).join('، ') : 'بدون أصناف', lines.length > 0 ? 'text-sm text-ink-muted' : 'text-sm text-debit');

    if (paid) {
        add('واصل', 'text-sm font-bold text-credit');
    }

    if (unknown.length > 0) {
        add(missedText(unknown), 'w-full text-xs font-medium text-debit');
    }

    return item;
}

function remembered() {
    try {
        return localStorage.getItem(MODE_KEY) === 'several' ? 'several' : 'one';
    } catch {
        return 'one';
    }
}

function remember(mode) {
    try {
        localStorage.setItem(MODE_KEY, mode);
    } catch {
        // Private browsing: it just isn't remembered.
    }
}

/** Above the filled-in window: the sentence, what wasn't understood, and the items to settle. */
function showHeard({ said, lines, unknown, paid }, addItem) {
    const box = document.querySelector('[data-heard]');
    const missed = box.querySelector('[data-heard-unknown]');

    box.hidden = false;
    box.querySelector('[data-heard-text]').textContent = `«${said}»`;
    missed.textContent = `${missedText(unknown)} راجع البنود قبل التسجيل.`;
    missed.hidden = unknown.length === 0;
    box.querySelector('[data-heard-paid]').hidden = !paid;
    box.querySelector('[data-heard-choices]').replaceChildren(...lines.filter(({ item }) => !item).map((line) => choiceElement(line, addItem)));
}
