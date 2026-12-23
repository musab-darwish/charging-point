const KEY = 'open-sections';

/**
 * A <details data-keep-open="name"> stays open when the page comes back
 * after saving: handing over five phones shouldn't take five more taps.
 */
export function initKeepOpen() {
    const opened = new Set(read());

    document.querySelectorAll('details[data-keep-open]').forEach((section) => {
        const name = section.dataset.keepOpen;

        if (opened.has(name)) {
            section.open = true;
        }

        section.addEventListener('toggle', () => {
            opened[section.open ? 'add' : 'delete'](name);

            try {
                sessionStorage.setItem(KEY, JSON.stringify([...opened]));
            } catch {
                // It starts closed next time.
            }
        });
    });
}

function read() {
    try {
        return JSON.parse(sessionStorage.getItem(KEY)) ?? [];
    } catch {
        return [];
    }
}
