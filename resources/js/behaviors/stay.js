// Forms that change something and come back to the page (hide an item,
// move it up, confirm a transfer, record work, a payment...). Sent the usual
// way, each one adds a page to the browser's history, so Back has to be
// pressed once per press to leave. A form[data-stay] is sent in the
// background instead, with an X-Stay header: the server answers with where
// it would have redirected (App\Http\Middleware\StayOnPage), and that page
// opens in place of this one's history entry, where it was scrolled to when
// it is the same page. Messages and errors show as usual (the server keeps
// them for that page).

//
// Losing the connection never loses the form, and never records it twice:
// it stays as it is, and is sent again with the same form_token, which the
// server records once.

import { askConfirm } from './confirm';
import { unlockForm } from './submit-lock';

const SCROLL_KEY = 'stay-scroll';

/** A weak connection can hang for minutes; the shop can't wait that long. */
const TIMEOUT_MS = 15000;

/** While there is no connection, try again this often. */
const RETRY_MS = 4000;

export function initStayingForms() {
    restoreScroll();

    document.querySelectorAll('form[data-stay]').forEach((form) => {
        // Bubble phase: the confirm dialog (capture) and the submit lock run first.
        form.addEventListener('submit', async (event) => {
            if (event.defaultPrevented) {
                return;
            }

            event.preventDefault();
            await send(form, form.action, new FormData(form, event.submitter));
        });
    });
}

async function send(form, action, body) {
    const response = await reach(form, action, body);

    // Given up on: the form is still there, as it was typed.
    if (!response) {
        unlockForm(form);
        form.dispatchEvent(new CustomEvent('stay:stopped'));
        return;
    }

    // The same thing was recorded moments ago (App\Exceptions\PossibleRepeat).
    if (response.status === 409 && isJson(response)) {
        const again = await askConfirm({ title: 'مسجّل قبل قليل', message: (await response.json()).repeat, action: 'نعم، سجّله', cancel: 'لا، لا تسجّله' });

        if (!again) {
            unlockForm(form);
            return;
        }

        body.set('confirm_repeat', '1');
        await send(form, action, body);
        return;
    }

    // Done, or refused with a message: open the page the server names.
    const location = await stayLocation(response);

    if (location) {
        rememberScroll();
        window.location.replace(location);
        return;
    }

    // A redirect the server didn't turn into an address (one from before
    // this form's own handling), or an address that isn't this site's:
    // reload in place.
    if (response.type === 'opaqueredirect' || isJson(response)) {
        rememberScroll();
        window.location.replace(window.location.href);
        return;
    }

    // Anything else (an error page): show it as the browser would have.
    document.open();
    document.write(await response.text());
    document.close();
}

/**
 * The server's answer, however many tries it takes; null when the user
 * chose to stop trying.
 */
async function reach(form, action, body) {
    // Sending again is harmless when the server knows the form (form_token),
    // or when doing it twice is the same as once (data-safe-again).
    const safe = body.has('form_token') || 'safeAgain' in form.dataset;
    let renewed = false;

    for (;;) {
        const response = await post(action, body);

        // The page was open so long that its key expired: get a new one, once.
        if (response?.status === 419 && !renewed) {
            renewed = true;

            const token = await freshToken();

            if (token) {
                document.querySelectorAll('input[name="_token"]').forEach((input) => (input.value = token));
                body.set('_token', token);
                continue;
            }
        }

        // 502 to 504: the shop's laptop is asleep or its server is starting.
        const failed = !response || response.status >= 500;

        if (!failed) {
            document.getElementById('connection-dialog').close();
            return response;
        }

        const choice = await askAboutConnection({ safe, answered: response?.status === 500 });

        if (choice === 'reload') {
            window.location.reload();
            return new Promise(() => {});
        }

        if (choice === 'stop') {
            return null;
        }
    }
}

async function post(action, body) {
    try {
        return await fetch(action, {
            method: 'POST',
            body,
            headers: { 'X-Stay': '1' },
            redirect: 'manual',
            credentials: 'same-origin',
            signal: AbortSignal.timeout(TIMEOUT_MS),
        });
    } catch {
        return null;
    }
}

/** The form key of this page opened anew, or null when it asks to sign in. */
async function freshToken() {
    try {
        const response = await fetch(window.location.href, { credentials: 'same-origin', signal: AbortSignal.timeout(TIMEOUT_MS) });

        if (!response.ok || new URL(response.url).pathname === '/login') {
            return null;
        }

        return new DOMParser().parseFromString(await response.text(), 'text/html').querySelector('input[name="_token"]')?.value ?? null;
    } catch {
        return null;
    }
}

/**
 * No answer: whether it was recorded is unknown. Resolves to 'again' (by
 * itself too, when that is safe), 'stop' or 'reload'.
 */
function askAboutConnection({ safe, answered }) {
    const dialog = document.getElementById('connection-dialog');
    const show = (name, shown) => (dialog.querySelector(`[data-connection-${name}]`).hidden = !shown);
    const auto = safe && !answered;

    show('safe', safe);
    show('unsure', !safe);
    show('auto', auto);
    show('again', safe);
    show('stop', safe);
    show('reload', !safe);
    dialog.querySelector('[data-connection-title]').textContent = answered ? 'حدث خطأ في النظام' : 'انقطع الاتصال';

    if (!dialog.open) {
        dialog.showModal();
    }

    return new Promise((resolve) => {
        const controller = new AbortController();
        const { signal } = controller;
        let timer = null;

        const done = (choice) => {
            clearTimeout(timer);
            controller.abort();
            // Kept open between automatic tries, so it doesn't flicker.
            dialog.dataset.trying = String(choice === 'again');
            if (choice !== 'again') {
                dialog.close();
            }
            resolve(choice);
        };

        dialog.dataset.trying = 'false';
        dialog.querySelector('[data-connection-again]').addEventListener('click', () => done('again'), { signal });
        dialog.querySelector('[data-connection-stop]').addEventListener('click', () => done('stop'), { signal });
        dialog.querySelector('[data-connection-reload]').addEventListener('click', () => done('reload'), { signal });
        dialog.addEventListener('cancel', (event) => event.preventDefault(), { signal });

        if (auto) {
            timer = setTimeout(() => done('again'), RETRY_MS);
            window.addEventListener('online', () => done('again'), { signal });
        }
    });
}
/**
 * The address in the server's { location } answer, if that is what came back
 * (only ever this site's own pages).
 */
async function stayLocation(response) {
    if (!response.ok || !isJson(response)) {
        return null;
    }

    try {
        const url = new URL((await response.json()).location, window.location.href);

        return url.origin === window.location.origin ? url.href : null;
    } catch {
        return null;
    }
}

function isJson(response) {
    return response.headers.get('content-type')?.includes('application/json') ?? false;
}

function rememberScroll() {
    try {
        sessionStorage.setItem(SCROLL_KEY, JSON.stringify({ url: window.location.href, y: window.scrollY }));
    } catch {
        // Storage blocked: the page just opens at the top.
    }
}

function restoreScroll() {
    try {
        const saved = JSON.parse(sessionStorage.getItem(SCROLL_KEY) ?? 'null');
        sessionStorage.removeItem(SCROLL_KEY);

        if (saved?.url === window.location.href) {
            window.scrollTo({ top: saved.y, behavior: 'instant' });
        }
    } catch {
        // Nothing saved, or storage blocked.
    }
}
