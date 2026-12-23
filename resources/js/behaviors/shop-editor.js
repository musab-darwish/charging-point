import { guardForm, latinDigits } from './forms';

/** One cell, in rem (the canvas dots are drawn at the same step). */
const CELL_REM = 3;

/**
 * Drawing the shop. Every socket has its own cell, so a strip is dragged and
 * turned as one piece, or socket by socket into any shape. A strip can branch
 * off a socket of another one: by its cable, or as an adapter right on it,
 * and is dragged along with it. The drawing is kept here and sent whole by «حفظ الرسم»; the server checks it again.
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

    const map = JSON.parse(root.dataset.drawn);
    let area = map[0] ?? addArea('الطابق الأول');
    let strip = null;
    let socket = null;
    let single = false;
    let dirty = false;
    let across = 20;
    let down = 12;
    let cellOf = new Map();

    const cables = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    cables.setAttribute('class', 'pointer-events-none absolute inset-0 z-20 size-full fill-ink-muted stroke-ink-muted');
    cables.setAttribute('stroke-width', '.06');
    cables.setAttribute('stroke-linecap', 'round');
    cables.setAttribute('aria-hidden', 'true');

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
    const allStrips = () => map.flatMap((one) => one.strips);
    const parentOf = (of) => {
        const from = of.parent && allStrips().find((other) => other.key === of.parent.strip);

        return from ? { strip: from, socket: from.sockets.find((one) => one.number === of.parent.number) } : null;
    };

    /** The name written on a socket: B3, 7 with no letter, or 15-2 on an adapter sitting on 15. */
    const label = (of, one) => {
        const parent = of.adapter ? parentOf(of) : null;

        return parent ? `${label(parent.strip, parent.socket)}-${one.number}` : of.prefix + one.number;
    };

    const stripName = (of) => (of.adapter ? 'المثلث' : of.prefix ? `المشترك ${of.prefix}` : 'المشترك بدون حرف');
    const branchesOf = (of, one) => allStrips().filter((other) => other.parent?.strip === of.key && other.parent.number === one.number);
    /** A strip with everything branching off it, however deep. */
    const family = (of) => [of, ...allStrips().filter((other) => other.parent?.strip === of.key).flatMap(family)];
    /** What moves when this strip is dragged: its branches come along, in the same area. */
    const movingWith = (of) => family(of).filter((one) => area.strips.includes(one)).flatMap((one) => one.sockets);

    /** Whether these cells are on the grid and free of every socket not being moved. */
    const fits = (cells, moving) => {
        const taken = new Set(area.strips.flatMap((other) => other.sockets.filter((one) => !moving.includes(one)).map((one) => `${one.col},${one.row}`)));

        return cells.every(({ col, row }) => col >= 0 && row >= 0 && col < grid && row < grid && !taken.has(`${col},${row}`));
    };

    /** Whether no other socket touches these cells. */
    const apart = (cells) => {
        const taken = new Set(area.strips.flatMap((other) => other.sockets.map((one) => `${one.col},${one.row}`)));

        return cells.every(({ col, row }) => ![[0, 1], [1, 0], [0, -1], [-1, 0]].some(([dx, dy]) => taken.has(`${col + dx},${row + dy}`)));
    };

    /** The nearest place these cells fit, looking further out each time; null when nowhere. */
    const nearestFit = (cells, moving, isGood = () => true) => {
        for (let away = 0; away < grid; away++) {
            for (let down = -away; down <= away; down++) {
                for (let across = -away; across <= away; across++) {
                    if (Math.max(Math.abs(down), Math.abs(across)) !== away) {
                        continue;
                    }

                    const moved = cells.map(({ col, row }) => ({ col: col + across, row: row + down }));

                    if (fits(moved, moving) && isGood(moved)) {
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

    /** The cables, from the edge of the feeding socket to the nearest one of its strip. `shift` follows a drag. */
    function drawCables(moving = [], shift = { col: 0, row: 0 }) {
        const at = (one) => (moving.includes(one) ? { col: one.col + shift.col, row: one.row + shift.row } : one);
        const lines = area.strips.flatMap((of) => {
            const parent = parentOf(of);

            if (!parent || !area.strips.includes(parent.strip)) {
                return [];
            }

            const from = at(parent.socket);
            const away = (one) => (one.col - from.col) ** 2 + (one.row - from.row) ** 2;
            const to = of.sockets.map(at).reduce((best, one) => (away(one) < away(best) ? one : best));
            const [dx, dy] = [to.col - from.col, to.row - from.row];
            const edge = 0.42 / Math.max(Math.abs(dx), Math.abs(dy), 1);
            const [x, y] = [from.col + 0.5, from.row + 0.5];

            // A long one bends, to pass beside the names of the sockets on its way.
            const length = Math.hypot(dx, dy) || 1;
            const bend = Math.max(Math.abs(dx), Math.abs(dy)) > 1 ? 0.75 / length : 0;
            const path = `d="M${x + dx * edge} ${y + dy * edge}Q${x + dx / 2 + dy * bend} ${y + dy / 2 - dx * bend} ${x + dx * (1 - edge)} ${y + dy * (1 - edge)}" fill="none"`;

            // A white edge, so it shows over the sockets it passes.
            return `<path ${path} class="stroke-white" stroke-width=".14"/><path ${path}/><circle cx="${x + dx * edge}" cy="${y + dy * edge}" r=".07"/>`;
        });

        cables.setAttribute('viewBox', `0 0 ${across} ${down}`);
        cables.innerHTML = lines.join('');
    }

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

        if (strip) {
            const parent = parentOf(strip);
            const fed = socket ? branchesOf(strip, socket) : [];

            prefixField.closest('label').hidden = strip.adapter;
            find('unplug').hidden = !parent || strip.adapter;
            find('branch-open').hidden = !socket;
            find('branch-open').textContent = socket ? `توصيل بالإبريز ${label(strip, socket)}` : '';
            find('strip-info').textContent = [
                parent && (strip.adapter ? `مثلث على الإبريز ${label(parent.strip, parent.socket)}.` : `${stripName(strip)} موصول بالإبريز ${label(parent.strip, parent.socket)}.`),
                fed.length > 0 && `الإبريز ${label(strip, socket)} موصول به ${fed.map(stripName).join('، ')}، فلا يوضع عليه جهاز.`,
            ]
                .filter(Boolean)
                .join(' ');
        }

        // The drawing: always some empty room after the last socket. It only grows,
        // so the page doesn't jump when the lowest strip is moved up.
        const all = area.strips.flatMap((one) => one.sockets);
        across = Math.min(grid, Math.max(across, ...all.map((one) => one.col + 5)));
        down = Math.min(grid, Math.max(down, ...all.map((one) => one.row + 4)));
        canvas.style.width = `${across * CELL_REM}rem`;
        canvas.style.height = `${down * CELL_REM}rem`;

        const focused = document.activeElement?.dataset?.cell;

        cellOf = new Map();
        canvas.replaceChildren(
            ...area.strips.flatMap((of) =>
                of.sockets.map((one) => {
                    const chosen = of === strip && (!single || one === socket);
                    const cell = document.createElement('button');
                    const link = branchesOf(of, one).length > 0;
                    cell.type = 'button';
                    cellOf.set(one, cell);
                    cell.dataset.cell = label(of, one);
                    cell.textContent = label(of, one);
                    cell.className = `absolute flex touch-none cursor-grab items-center justify-center border-2 font-extrabold select-none ${label(of, one).length > 4 ? 'text-[11px]' : 'text-sm'} ${link ? 'border-dashed opacity-80' : ''} ${one === socket && !single ? 'outline-2 -outline-offset-6 outline-white' : ''} ${
                        chosen ? `z-10 bg-brand text-white ${link ? 'border-white/70' : 'border-brand-deep'}` : of === strip ? 'border-brand bg-brand-soft' : 'border-rule-strong bg-paper'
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
            cables,
        );
        drawCables();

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

        const moving = single ? [one] : movingWith(of);
        const cells = moving.map((each) => cellOf.get(each));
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
            drawCables(moving, { col: across, row: down });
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

            if (branchesOf(strip, last).length) {
                return say(`الإبريز ${label(strip, last)} موصول به ${branchesOf(strip, last).map(stripName).join('، ')}. افصله أو احذفه أولاً.`);
            }

            strip.sockets.pop();
            socket = socket === last ? null : socket;
            changed();
        },
        single() {
            single = !single;
            socket ??= strip.sockets[0];
            render();
        },
        remove() {
            const busy = strip.sockets.filter((one) => one.busy);

            if (busy.length) {
                return say(`على هذا المشترك أجهزة: ${busy.map((one) => label(strip, one)).join('، ')}. أفرغه قبل حذفه.`);
            }

            const branches = family(strip).slice(1);

            if (branches.length) {
                return say(`موصول بهذا المشترك: ${branches.map(stripName).join('، ')}. افصله أو احذفه أولاً.`);
            }

            area.strips = area.strips.filter((one) => one !== strip);
            strip = null;
            socket = null;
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

        const moving = single ? [socket] : movingWith(strip);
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

        if (allStrips().some((other) => other !== except && !other.adapter && other.prefix === prefix)) {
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

    /** The cells of a new strip of this shape, from its own corner. */
    const cellsFor = (count, shape) => {
        if (shape === 'triangle' && count === 3) {
            return [[0, 0], [-1, 1], [1, 1]].map(([col, row]) => ({ col, row }));
        }

        // Longer than the grid: carry on in the next row or column.
        const perLine = Math.min(shape === 'double' ? Math.ceil(count / 2) : count, grid - 2);

        return Array.from({ length: count }, (_, index) => {
            const [along, line] = [index % perLine, Math.floor(index / perLine)];

            return shape === 'column' ? { col: line, row: along } : { col: along, row: line };
        });
    };

    const countProblem = (count) => (Number.isInteger(count) && count >= 1 && count <= 60 ? null : 'عدد الأباريز من 1 إلى 60.');

    const addStrip = (added, place) => {
        strip = { id: null, key: crypto.randomUUID(), parent: null, adapter: false, prefix: '', ...added, sockets: place.map((cell, index) => ({ number: index + 1, ...cell })) };
        area.strips.push(strip);
        socket = null;
        single = false;
        changed();
        cellOf.get(strip.sockets.at(-1)).scrollIntoView({ block: 'nearest', inline: 'nearest', behavior: 'smooth' });
    };

    find('add-strip').addEventListener('submit', (event) => {
        event.preventDefault();

        const prefix = find('new-prefix').value.trim().toUpperCase();
        const count = Number(latinDigits(find('new-count').value));
        const shape = find('new-shape').value;
        const problem = prefixProblem(prefix) ?? countProblem(count);

        if (problem) {
            return say(problem);
        }

        // Under what is already drawn, one cell apart.
        const below = Math.max(0, ...area.strips.flatMap((one) => one.sockets.map((each) => each.row + 2)));
        const place = nearestFit(cellsFor(count, shape).map(({ col, row }) => ({ col: col + 1, row: row + (below || 1) })), []);

        if (!place) {
            return say('لا مكان لهذا المشترك هنا. أضف مكاناً جديداً.');
        }

        find('new-prefix').value = '';
        addStrip({ prefix }, place);
    });

    initBranchDialog();

    /** What is plugged into the pressed socket: an adapter, a new strip by its cable, or one already drawn. */
    function initBranchDialog() {
        const dialog = find('branch-dialog');
        const form = find('branch-form');
        const field = (id) => form.querySelector(`#branch-${id}`);
        const kinds = [...form.querySelectorAll('[name="branch-kind"]')];
        const kind = () => kinds.find((one) => one.checked).value;

        const show = () => {
            form.querySelectorAll('[data-for-kind]').forEach((part) => (part.hidden = !part.dataset.forKind.split(' ').includes(kind())));
        };

        find('branch-open').addEventListener('click', () => {
            if (socket.busy) {
                return say(`على الإبريز ${label(strip, socket)} جهاز. أفرغه قبل التوصيل به.`);
            }

            // Not itself, nor a strip it is fed from: the cables would go in a circle.
            const free = allStrips().filter((one) => !one.parent && !one.adapter && !family(one).includes(strip));
            field('strip').replaceChildren(...free.map((one) => new Option(stripName(one), one.key)));
            kinds.find((one) => one.value === 'drawn').closest('label').hidden = free.length === 0;
            // Any number of cables, but one adapter: a second would repeat its names.
            const hasAdapter = branchesOf(strip, socket).some((one) => one.adapter);
            kinds[0].closest('label').hidden = hasAdapter;
            kinds[hasAdapter ? 1 : 0].checked = true;
            field('prefix').value = '';
            field('count').value = hasAdapter ? 6 : 3;
            find('branch-where').textContent = `بالإبريز ${label(strip, socket)}`;
            show();
            dialog.showModal();
        });

        kinds.forEach((one) =>
            one.addEventListener('change', () => {
                field('count').value = kind() === 'adapter' ? 3 : 6;
                show();
            }),
        );

        guardForm(form, () => {
            const problem = kind() === 'cable' ? (field('prefix').value.trim() === '' ? 'اكتب حرف المشترك، مثل B.' : prefixProblem(field('prefix').value.trim().toUpperCase())) : null;

            if (problem) {
                return { id: 'branch-prefix', message: problem };
            }

            const wrongCount = kind() !== 'drawn' && countProblem(Number(latinDigits(field('count').value)));

            return wrongCount ? { id: 'branch-count', message: wrongCount } : null;
        });

        form.addEventListener('submit', (event) => {
            if (event.defaultPrevented) {
                return;
            }

            event.preventDefault();

            const parent = { strip: strip.key, number: socket.number };

            if (kind() === 'drawn') {
                strip = allStrips().find((one) => one.key === field('strip').value);
                strip.parent = parent;
                area = map.find((one) => one.strips.includes(strip));
                socket = null;
                single = false;
                dialog.close();
                return changed();
            }

            const adapter = kind() === 'adapter';
            const count = Number(latinDigits(field('count').value));
            // An adapter right under its socket; a cable leaves a gap.
            const cells = cellsFor(count, adapter ? 'triangle' : field('shape').value);
            const wanted = cells.map(({ col, row }) => ({ col: col + socket.col, row: row + socket.row + (adapter ? 1 : 2) }));
            const place = (adapter ? null : nearestFit(wanted, [], apart)) ?? nearestFit(wanted, []);

            dialog.close();

            if (!place) {
                return say('لا مكان لهذا المشترك هنا. أبعد ما حوله أولاً.');
            }

            addStrip({ parent, adapter, prefix: adapter ? '' : field('prefix').value.trim().toUpperCase() }, place);
        });

        find('branch-close').addEventListener('click', () => dialog.close());
        dialog.addEventListener('click', (event) => event.target === dialog && dialog.close());

        find('unplug').addEventListener('click', () => {
            strip.parent = null;
            changed();
        });
    }

    find('add-area').addEventListener('click', () => {
        area = addArea(`مكان ${map.length + 1}`);
        strip = null;
        socket = null;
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
        socket = null;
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

    // No connection, and the owner stopped trying: still not saved.
    save.addEventListener('stay:stopped', () => (dirty = true));

    // Leaving with unsaved changes: the browser asks first.
    window.addEventListener('beforeunload', (event) => {
        if (dirty) {
            event.preventDefault();
        }
    });

    render();
}
