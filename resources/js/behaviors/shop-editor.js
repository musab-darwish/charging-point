import { latinDigits } from './forms';

/** One cell, in rem (the canvas dots are drawn at the same step). */
const CELL_REM = 3;

/**
 * Drawing the shop. Every socket has its own cell, so a strip is dragged and
 * turned as one piece, or socket by socket into any shape. The drawing is
 * kept here and sent whole by «حفظ الرسم»; the server checks it again.
 */
export function initShopEditor() {
    const root = document.querySelector('[data-shop-editor]');

    if (!root) {
        return;
    }

    const find = (name) => root.querySelector(`[data-${name}]`);
    const grid = Number(root.dataset.grid);
    const canvas = find('canvas');
    const scroller = find('canvas-scroll');
    const message = find('editor-message');
    const areaName = find('area-name');
    const prefixField = find('strip-prefix');
    const singleTool = root.querySelector('[data-tool="single"]');

    const map = JSON.parse(root.dataset.map);
    let area = map[0] ?? addArea('الطابق الأول');
    let strip = null;
    let socket = null;
    let single = false;
    let dirty = false;
    let across = 20;
    let down = 12;

    function addArea(name) {
        const added = { id: null, name, strips: [] };
        map.push(added);

        return added;
    }

    const say = (text) => {
        message.textContent = text;
        message.hidden = text === '';
    };

    const changed = () => {
        dirty = true;
        say('');
        render();
    };

    const cellSize = () => CELL_REM * parseFloat(getComputedStyle(document.documentElement).fontSize);
    const label = (of, one) => of.prefix + one.number;

    /** Whether these cells are on the grid and free of every socket not being moved. */
    const fits = (cells, moving) => {
        const taken = new Set(area.strips.flatMap((other) => other.sockets.filter((one) => !moving.includes(one)).map((one) => `${one.col},${one.row}`)));

        return cells.every(({ col, row }) => col >= 0 && row >= 0 && col < grid && row < grid && !taken.has(`${col},${row}`));
    };

    /** The nearest place these cells fit, looking further out each time; null when nowhere. */
    const nearestFit = (cells, moving) => {
        for (let away = 0; away < grid; away++) {
            for (let down = -away; down <= away; down++) {
                for (let across = -away; across <= away; across++) {
                    if (Math.max(Math.abs(down), Math.abs(across)) !== away) {
                        continue;
                    }

                    const moved = cells.map(({ col, row }) => ({ col: col + across, row: row + down }));

                    if (fits(moved, moving)) {
                        return moved;
                    }
                }
            }
        }

        return null;
    };

    const put = (sockets, cells) => sockets.forEach((one, index) => Object.assign(one, { col: cells[index].col, row: cells[index].row }));

    const select = (nextStrip, nextSocket = null) => {
        strip = nextStrip;
        socket = nextSocket;
        single = single && strip !== null;
        render();
    };

    function render() {
        // The areas
        find('area-tabs').replaceChildren(
            ...map.map((one) => {
                const tab = document.createElement('button');
                tab.type = 'button';
                tab.textContent = one.name || 'بدون اسم';
                tab.setAttribute('aria-pressed', String(one === area));
                tab.className =
                    'h-11 rounded-xl border border-rule-strong bg-white px-4 font-bold transition hover:bg-paper aria-pressed:border-brand aria-pressed:bg-brand aria-pressed:text-white';
                tab.addEventListener('click', () => {
                    area = one;
                    select(null);
                });

                return tab;
            }),
        );

        if (document.activeElement !== areaName) {
            areaName.value = area.name;
        }

        // The tools
        find('no-strip').hidden = strip !== null;
        find('strip-tools').hidden = strip === null;
        singleTool.setAttribute('aria-pressed', String(single));

        if (strip && document.activeElement !== prefixField) {
            prefixField.value = strip.prefix;
        }

        // The drawing: always some empty room after the last socket. It only grows,
        // so the page doesn't jump when the lowest strip is moved up.
        const all = area.strips.flatMap((one) => one.sockets);
        across = Math.min(grid, Math.max(across, ...all.map((one) => one.col + 5)));
        down = Math.min(grid, Math.max(down, ...all.map((one) => one.row + 4)));
        canvas.style.width = `${across * CELL_REM}rem`;
        canvas.style.height = `${down * CELL_REM}rem`;

        const focused = document.activeElement?.dataset?.cell;

        canvas.replaceChildren(
            ...area.strips.flatMap((of) =>
                of.sockets.map((one) => {
                    const chosen = of === strip && (!single || one === socket);
                    const cell = document.createElement('button');
                    cell.type = 'button';
                    cell.dataset.cell = label(of, one);
                    cell.textContent = label(of, one);
                    cell.className = `absolute flex touch-none cursor-grab items-center justify-center border-2 text-sm font-extrabold select-none ${
                        chosen ? 'z-10 border-brand-deep bg-brand text-white' : of === strip ? 'border-brand bg-brand-soft' : 'border-rule-strong bg-paper'
                    }`;
                    Object.assign(cell.style, {
                        width: `${CELL_REM}rem`,
                        height: `${CELL_REM}rem`,
                        left: `${one.col * CELL_REM}rem`,
                        top: `${one.row * CELL_REM}rem`,
                    });
                    cell.addEventListener('pointerdown', (event) => drag(event, of, one));
                    // The keyboard's Enter; a press with the pointer is handled above.
                    cell.addEventListener('click', (event) => event.detail === 0 && select(of, one));

                    return cell;
                }),
            ),
        );

        if (focused) {
            [...canvas.children].find((cell) => cell.dataset.cell === focused)?.focus({ preventScroll: true });
        }
    }

    function drag(event, of, one) {
        if (event.button !== 0) {
            return;
        }

        event.preventDefault();
        select(of, one);

        const moving = single ? [one] : of.sockets;
        const cells = [...canvas.children].filter((cell) => moving.some((each) => label(of, each) === cell.dataset.cell));
        const start = { x: event.clientX + scroller.scrollLeft, y: event.clientY + scroller.scrollTop };
        const size = cellSize();
        let target = null;

        const follow = (move) => {
            if (move.pointerId !== event.pointerId) {
                return;
            }

            const across = Math.round((move.clientX + scroller.scrollLeft - start.x) / size);
            const down = Math.round((move.clientY + scroller.scrollTop - start.y) / size);
            const next = moving.map((each) => ({ col: each.col + across, row: each.row + down }));
            const free = fits(next, moving);

            target = free && (across !== 0 || down !== 0) ? next : null;
            cells.forEach((cell) => {
                cell.style.transform = `translate(${across * CELL_REM}rem, ${down * CELL_REM}rem)`;
                cell.classList.toggle('opacity-40', !free);
            });
        };

        const drop = (up) => {
            if (up.pointerId !== event.pointerId) {
                return;
            }

            window.removeEventListener('pointermove', follow);
            window.removeEventListener('pointerup', drop);
            window.removeEventListener('pointercancel', drop);

            // Dropped on another strip or outside: it goes back where it was.
            if (target && up.type === 'pointerup') {
                put(moving, target);
                changed();
            } else {
                render();
            }
        };

        window.addEventListener('pointermove', follow);
        window.addEventListener('pointerup', drop);
        window.addEventListener('pointercancel', drop);
    }

    const tools = {
        // A quarter turn to the right, around the strip's own corner.
        rotate() {
            const left = Math.min(...strip.sockets.map((one) => one.col));
            const top = Math.min(...strip.sockets.map((one) => one.row));
            const height = Math.max(...strip.sockets.map((one) => one.row)) - top;
            const turned = strip.sockets.map((one) => ({ col: left + height - (one.row - top), row: top + (one.col - left) }));
            const cells = nearestFit(turned, strip.sockets);

            if (!cells) {
                return say('لا مكان للفّ هذا المشترك. أبعد ما حوله أولاً.');
            }

            put(strip.sockets, cells);
            changed();
        },
        reverse() {
            put(strip.sockets, strip.sockets.map(({ col, row }) => ({ col, row })).reverse());
            changed();
        },
        // One more, carrying on in the direction of the last two.
        grow() {
            const last = strip.sockets.at(-1);
            const before = strip.sockets.at(-2);
            const step = before ? { col: Math.sign(last.col - before.col), row: Math.sign(last.row - before.row) } : { col: 1, row: 0 };
            const cells = strip.sockets.length < 60 && nearestFit([{ col: last.col + step.col, row: last.row + step.row }], []);

            if (!cells) {
                return say('لا يمكن إضافة إبريز آخر لهذا المشترك.');
            }

            strip.sockets.push({ number: last.number + 1, ...cells[0] });
            changed();
        },
        shrink() {
            const last = strip.sockets.at(-1);

            if (last.busy) {
                return say(`على الإبريز ${label(strip, last)} جهاز. أفرغه قبل حذفه.`);
            }

            if (strip.sockets.length === 1) {
                return tools.remove();
            }

            strip.sockets.pop();
            changed();
        },
        single() {
            single = !single;
            socket = single ? (socket ?? strip.sockets[0]) : null;
            render();
        },
        remove() {
            const busy = strip.sockets.filter((one) => one.busy);

            if (busy.length) {
                return say(`على هذا المشترك أجهزة: ${busy.map((one) => label(strip, one)).join('، ')}. أفرغه قبل حذفه.`);
            }

            area.strips = area.strips.filter((one) => one !== strip);
            strip = null;
            single = false;
            changed();
        },
    };

    root.querySelectorAll('[data-tool]').forEach((button) => button.addEventListener('click', () => tools[button.dataset.tool]()));

    // The arrows move the strip (or the one socket) a cell at a time.
    canvas.addEventListener('keydown', (event) => {
        const step = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }[event.key];

        if (!step || !strip) {
            return;
        }

        event.preventDefault();

        const moving = single ? [socket] : strip.sockets;
        const cells = moving.map((one) => ({ col: one.col + step[0], row: one.row + step[1] }));

        if (fits(cells, moving)) {
            put(moving, cells);
            changed();
        }
    });

    /** What is wrong with a strip's letter, or null. */
    const prefixProblem = (prefix, except = null) => {
        if (!/^\p{L}{0,3}$/u.test(prefix)) {
            return 'رمز المشترك من حرف إلى ثلاثة أحرف، بدون أرقام.';
        }

        if (map.some((one) => one.strips.some((other) => other !== except && other.prefix === prefix))) {
            return prefix ? `يوجد مشترك بالحرف ${prefix}. اختر حرفاً آخر.` : 'يوجد مشترك بدون حرف. أعطِ هذا حرفاً.';
        }

        return null;
    };

    prefixField.addEventListener('change', () => {
        const prefix = prefixField.value.trim().toUpperCase();
        const problem = prefixProblem(prefix, strip);

        if (problem) {
            prefixField.value = strip.prefix;
            return say(problem);
        }

        strip.prefix = prefix;
        prefixField.value = prefix;
        changed();
    });

    find('add-strip').addEventListener('submit', (event) => {
        event.preventDefault();

        const prefix = find('new-prefix').value.trim().toUpperCase();
        const count = Number(latinDigits(find('new-count').value));
        const shape = find('new-shape').value;
        const problem = prefixProblem(prefix);

        if (problem) {
            return say(problem);
        }

        if (!Number.isInteger(count) || count < 1 || count > 60) {
            return say('عدد الأباريز من 1 إلى 60.');
        }

        // Longer than the grid: carry on in the next row or column.
        const perLine = Math.min(shape === 'double' ? Math.ceil(count / 2) : count, grid - 2);
        const cells = Array.from({ length: count }, (_, index) => {
            const [along, line] = [index % perLine, Math.floor(index / perLine)];

            return shape === 'column' ? { col: line, row: along } : { col: along, row: line };
        });

        // Under what is already drawn, one cell apart.
        const below = Math.max(0, ...area.strips.flatMap((one) => one.sockets.map((each) => each.row + 2)));
        const place = nearestFit(cells.map(({ col, row }) => ({ col: col + 1, row: row + (below || 1) })), []);

        if (!place) {
            return say('لا مكان لهذا المشترك هنا. أضف مكاناً جديداً.');
        }

        strip = { id: null, prefix, sockets: place.map((cell, index) => ({ number: index + 1, ...cell })) };
        area.strips.push(strip);
        single = false;
        find('new-prefix').value = '';
        changed();
        [...canvas.children].at(-1).scrollIntoView({ block: 'nearest', inline: 'nearest', behavior: 'smooth' });
    });

    find('add-area').addEventListener('click', () => {
        area = addArea(`مكان ${map.length + 1}`);
        strip = null;
        changed();
        areaName.focus();
        areaName.select();
    });

    areaName.addEventListener('input', () => {
        area.name = areaName.value;
        changed();
    });

    find('remove-area').addEventListener('click', () => {
        if (area.strips.length) {
            return say('احذف مشتركات هذا المكان أولاً.');
        }

        map.splice(map.indexOf(area), 1);
        area = map[0] ?? addArea('الطابق الأول');
        strip = null;
        changed();
    });

    const save = find('save-map');

    save.addEventListener(
        'submit',
        (event) => {
            const unnamed = map.find((one) => one.name.trim() === '');

            if (unnamed) {
                event.preventDefault();
                event.stopImmediatePropagation();
                area = unnamed;
                select(null);
                say('اكتب اسم كل مكان، مثل: الطابق الأول.');
                areaName.focus();
                return;
            }

            save.querySelector('[name="map"]').value = JSON.stringify(map);
            dirty = false;
        },
        { capture: true },
    );

    // Leaving with unsaved changes: the browser asks first.
    window.addEventListener('beforeunload', (event) => {
        if (dirty) {
            event.preventDefault();
        }
    });

    render();
}
