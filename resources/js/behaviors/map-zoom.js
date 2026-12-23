/** Shown at this scale or more, a socket is big enough to press: a mouse aims better than a finger. */
const TAPPABLE = window.matchMedia('(pointer: fine)').matches && window.innerWidth >= 1024 ? 0.7 : 0.85;

const ZOOM_MS = 260;

/** How big a socket's number should look with the whole shop shown, in pixels. */
const LABEL = 9;

const maps = new Map();

/**
 * The shop as it stands, whole on the screen. When it had to shrink for
 * that, a tap brings that spot to full size, same shape, to slide around in
 * and pick a socket; «كل المحل» goes back.
 */
export function initMapZoom() {
    document.querySelectorAll('[data-map]').forEach((map) => maps.set(map, createZoom(map)));
}

/** Bring one socket of the map to full size, in the middle. */
export function showOnMap(element) {
    const map = element.closest('[data-map]');
    maps.get(map)?.zoomTo(element);
}

export function showWholeMaps() {
    maps.forEach((zoom) => zoom.whole());
}

function createZoom(map) {
    const box = map.querySelector('[data-map-box]');
    const sizer = map.querySelector('[data-map-size]');
    const drawing = map.querySelector('[data-map-drawing]');
    const back = map.querySelector('[data-map-whole]');
    let scale = 1;
    let width = 0;

    const zoomable = () => scale < TAPPABLE;
    const isWhole = () => map.dataset.view === 'whole';

    const layout = (whole) => {
        const shown = whole ? scale : 1;
        const [fullWidth, fullHeight] = [drawing.offsetWidth, drawing.offsetHeight];
        const room = window.innerHeight * (map.closest('dialog') ? 0.5 : 0.6);

        map.dataset.view = whole && zoomable() ? 'whole' : 'full';
        map.dataset.zoomable = String(zoomable());
        drawing.style.transform = shown === 1 ? '' : `scale(${shown})`;
        sizer.style.width = `${fullWidth * shown}px`;
        sizer.style.height = `${fullHeight * shown}px`;
        box.style.height = whole ? '' : `${Math.min(fullHeight, room)}px`;
        box.style.overflow = whole ? 'hidden' : 'auto';
        back.hidden = whole;
    };

    /** Change the view, and let the drawing travel from where it was. */
    const change = (whole, scrollTo) => {
        const before = drawing.getBoundingClientRect();

        layout(whole);
        box.scrollTo(scrollTo?.() ?? { left: 0, top: 0 });

        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return;
        }

        const after = drawing.getBoundingClientRect();
        const end = drawing.style.transform || 'none';
        const start = `translate(${before.left - after.left}px, ${before.top - after.top}px) scale(${before.width / drawing.offsetWidth})`;

        drawing.animate([{ transform: start }, { transform: end }], { duration: ZOOM_MS, easing: 'cubic-bezier(0.2, 0.8, 0.2, 1)' });
    };

    /** A point of the full-size drawing, in the middle of the box. */
    const centre = (x, y) => () => ({ left: x - box.clientWidth / 2, top: y - box.clientHeight / 2 });

    const zoomTo = (element) => {
        if (!zoomable()) {
            return;
        }

        const [spot, all] = [element.getBoundingClientRect(), drawing.getBoundingClientRect()];
        const shown = all.width / drawing.offsetWidth;

        change(false, centre((spot.left + spot.width / 2 - all.left) / shown, (spot.top + spot.height / 2 - all.top) / shown));
    };

    const whole = () => {
        if (zoomable() && !isWhole()) {
            change(true);
        }
    };

    // Before the sockets hear it: too small to aim at, so a tap only comes
    // closer. The keyboard (no click count) presses the socket it is on.
    box.addEventListener(
        'click',
        (event) => {
            if (!isWhole() || event.detail === 0) {
                return;
            }

            event.preventDefault();
            event.stopPropagation();

            const all = drawing.getBoundingClientRect();
            change(false, centre((event.clientX - all.left) / scale, (event.clientY - all.top) / scale));
        },
        { capture: true },
    );
    back.addEventListener('click', whole);

    // The phone turned, the window resized, or the dialog around it opened.
    new ResizeObserver(() => {
        if (map.clientWidth === 0 || map.clientWidth === width) {
            return;
        }

        const zoomedIn = width > 0 && map.dataset.view === 'full' && map.dataset.zoomable === 'true';
        width = map.clientWidth;
        scale = Math.min(1, width / drawing.offsetWidth);

        // On a phone a tall shop fits too; on a laptop the page just scrolls.
        if (window.innerWidth < 1024) {
            scale = Math.min(scale, (window.innerHeight * 0.7) / drawing.offsetHeight);
        }

        // The wider the shop, the bigger its numbers are drawn, to stay readable.
        drawing.style.setProperty('--map-label', `${Math.min(28, Math.max(20, LABEL / scale))}px`);

        if (!zoomedIn || !zoomable()) {
            layout(true);
        }
    }).observe(map);

    return { zoomTo, whole };
}
