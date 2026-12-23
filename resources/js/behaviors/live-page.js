/** Away for less than this: nothing worth reloading for. */
const AWAY_MS = 30 * 1000;

/** Away for longer than this: whatever was half typed is no longer wanted. */
const LONG_AWAY_MS = 60 * 60 * 1000;

/**
 * Coming back to the app on a page that shows what is going on now
 * (data-live): load it again, so it has what was recorded on the other
 * phones, and so a page left open since yesterday doesn't record on
 * yesterday's date.
 */
export function initLivePage() {
    if (!document.querySelector('[data-live]')) {
        return;
    }

    let leftAt = null;

    const typing = () => document.querySelector('dialog[open]') || [...document.querySelectorAll('[data-live] input[type="search"]')].some((input) => input.value !== '');
    const newDay = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Gaza' }).format(new Date()) !== document.body.dataset.today;

    document.addEventListener('visibilitychange', async () => {
        if (document.hidden) {
            leftAt = Date.now();
            return;
        }

        const away = leftAt ? Date.now() - leftAt : 0;
        const stale = () => away > LONG_AWAY_MS || (!typing() && (away > AWAY_MS || newDay()));

        // Without a connection a reload would lose the page, so check first
        // (and that nothing was opened meanwhile).
        if (stale() && (await reachable()) && stale()) {
            window.location.reload();
        }
    });
}

async function reachable() {
    try {
        return (await fetch('/up', { cache: 'no-store', signal: AbortSignal.timeout(5000) })).ok;
    } catch {
        return false;
    }
}
