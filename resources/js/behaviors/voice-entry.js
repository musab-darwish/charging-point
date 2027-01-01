import { bestReading, heardText } from './spoken-work';
import { fillEntry } from './work-entry';

/** Palestinian Arabic first; the next when the browser doesn't know it. */
const LANGUAGES = ['ar-PS', 'ar-JO', 'ar'];

/** Sentences the browser may offer for what it heard. */
const ALTERNATIVES = 5;

const PROBLEMS = {
    'not-allowed': 'الميكروفون غير مسموح لهذا الموقع. اسمح به من إعدادات الموقع في المتصفح، ثم أعد المحاولة.',
    'service-not-allowed': 'خدمة التعرّف على الصوت غير متاحة في هذا المتصفح. استخدم كروم.',
    'audio-capture': 'لم يُعثر على ميكروفون في هذا الجهاز.',
    network: 'تعذّر الوصول إلى خدمة التعرّف على الصوت. تحقق من الإنترنت وأعد المحاولة.',
};

/**
 * Recording work by voice: the browser turns the sentence into text,
 * spoken-work.js reads it, and the recording window opens filled in. Nothing
 * is recorded until the user presses one of its buttons.
 */
export function initVoiceEntry() {
    const Recognition = window.SpeechRecognition ?? window.webkitSpeechRecognition;
    const dialog = document.querySelector('[data-voice]');

    if (!dialog || !fillEntry || !Recognition) {
        return;
    }

    const title = dialog.querySelector('[data-voice-title]');
    const text = dialog.querySelector('[data-voice-text]');
    const error = dialog.querySelector('[data-voice-error]');
    const items = [...document.querySelectorAll('[data-work-form] [data-add-item]')].map((button) => JSON.parse(button.dataset.addItem));

    const done = dialog.querySelector('[data-voice-done]');
    const again = dialog.querySelector('[data-voice-again]');

    let recognition = null;
    let language = 0;

    const show = (state, heading, problem = '') => {
        dialog.dataset.state = state;
        title.textContent = heading;
        error.textContent = problem;
        error.hidden = problem === '';
        done.hidden = state === 'stopped';
        again.hidden = state !== 'stopped';
    };

    /** Whatever the recognition still has to say is no longer wanted. */
    const drop = () => {
        const dropped = recognition;
        recognition = null;
        dropped?.abort();
    };

    const use = async (sentences) => {
        const { said, orders } = bestReading(sentences, items);
        const [first = { lines: [], customer: '', unknown: [], paid: false }, ...others] = orders;
        // One customer at a time for now: the others are shown as not taken.
        const reading = { ...first, said, unknown: [...first.unknown, ...others.map((order) => order.said)] };

        if (reading.lines.length === 0 && !reading.customer) {
            show('stopped', 'لم يُفهم الكلام', 'لم يُعثر على صنف ولا على اسم زبون. اذكر الأصناف ثم «على» واسم الزبون.');
            return;
        }

        show('reading', 'لحظة…');

        const { addItem, open } = await fillEntry({ ...reading, lines: reading.lines.filter(({ item }) => item) });

        showHeard(reading, addItem);

        // Closed first: the window under it can't take the focus before that.
        dialog.close();
        open();
    };

    const listen = () => {
        drop();
        text.textContent = '';
        show('listening', 'تكلّم الآن');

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

            if (said === '') {
                show('stopped', 'لم يُسمع كلام', PROBLEMS[problem] ?? 'قرّب الجوال وأعد المحاولة.');
                return;
            }

            use(results.length === 1 ? Array.from(results[0]).map(({ transcript }) => transcript.trim()) : [said]);
        });

        try {
            current.start();
        } catch {
            recognition = null;
            show('stopped', 'لم يُسمع كلام', 'تعذّر تشغيل الميكروفون. أعد المحاولة.');
        }
    };

    document.querySelectorAll('[data-open-voice]').forEach((button) => {
        button.hidden = false;
        button.addEventListener('click', () => {
            dialog.showModal();
            listen();
        });
    });

    done.addEventListener('click', () => recognition?.stop());
    again.addEventListener('click', listen);
    dialog.querySelector('[data-voice-cancel]').addEventListener('click', () => {
        drop();
        dialog.close();
    });
    dialog.addEventListener('close', drop); // Escape, or Back on a phone
}

/** Above the filled-in window: the sentence, what wasn't understood, and the items to settle. */
function showHeard({ said, lines, unknown, paid }, addItem) {
    const box = document.querySelector('[data-heard]');
    const missed = box.querySelector('[data-heard-unknown]');

    box.hidden = false;
    box.querySelector('[data-heard-text]').textContent = `«${said}»`;
    missed.textContent = `لم يُفهم: ${unknown.map((part) => `«${part}»`).join('، ')}. راجع البنود قبل التسجيل.`;
    missed.hidden = unknown.length === 0;
    box.querySelector('[data-heard-paid]').hidden = !paid;
    box.querySelector('[data-heard-choices]').replaceChildren(...lines.filter(({ item }) => !item).map((line) => choiceElement(line, addItem)));
}

/** «بطارية» with two on the price list: a tap says which. */
function choiceElement({ choices, quantity, price }, addItem) {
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
