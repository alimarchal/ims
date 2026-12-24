/**
 * Numbered call-outs for the user-guide screenshots, drawn on top of the live page as one SVG layer.
 *
 * Two styles:
 * - 'classic' (Urdu guide): red frame, red numbered circle, red arrow.
 * - 'print' (English guide): made to survive a black-and-white laser printer. Every stroke has a white halo, and the two
 *   kinds of mark differ by SHAPE and LINE, not only by colour:
 *     do  (click, type, choose): solid dark-red frame, filled dark-red CIRCLE with a white number, solid arrow;
 *     see (read, check a result): dashed blue frame, white ROUNDED SQUARE with a blue border and blue number, dashed arrow.
 * The numbers are explained in the legend printed under each figure.
 *
 * A badge is put where it hides nothing: for every mark many places around its frame are tried, and one that lies on a word,
 * an icon, another frame, badge or arrow loses. `at` is only a wish. drawMarks returns what could not be avoided
 * ('3: badge on "Status"'), and shoot.mjs prints it.
 */

const RED = '#E11D48';
export const PRINT = { do: '#B91C1C', see: '#1D4ED8', ink: '#111827' };

/**
 * @param {import('playwright').Page} page
 * @param {{ box: {x:number,y:number,width:number,height:number}, n: number|string, at?: string, see?: boolean, label?: string }[]} marks
 * @param {'classic'|'print'} style
 */
export async function drawMarks(page, marks, style = 'classic', full = false) {
    return page.evaluate(
        ({ marks, RED, PRINT, style, full }) => {
            document.getElementById('__guide_marks')?.remove();
            const print = style === 'print';
            const vw = window.innerWidth;
            const vh = window.innerHeight;
            const sx = window.scrollX;
            const sy = window.scrollY;
            const W = Math.max(document.documentElement.scrollWidth, vw);
            const H = Math.max(document.documentElement.scrollHeight, vh);
            const ns = 'http://www.w3.org/2000/svg';
            const svg = document.createElementNS(ns, 'svg');
            svg.id = '__guide_marks';
            svg.setAttribute('width', W);
            svg.setAttribute('height', H);
            // overflow hidden: a frame drawn past the page edge must not add a scrollbar (that shifts the layout before the shot)
            svg.setAttribute('style', `position:absolute;left:0;top:0;z-index:2147483647;pointer-events:none;overflow:${print ? 'hidden' : 'visible'}`);
            svg.innerHTML = `<defs><marker id="__ah" viewBox="0 0 10 10" refX="8" refY="5" markerWidth="5" markerHeight="5" orient="auto-start-reverse"><path d="M0,0 L10,5 L0,10 z" fill="${RED}"/></marker>
              <filter id="__sh" x="-50%" y="-50%" width="200%" height="200%"><feDropShadow dx="0" dy="1" stdDeviation="1.5" flood-color="#000" flood-opacity=".35"/></filter></defs>`;
            const R = print ? 16 : 17;
            const clamp = (v, lo, hi) => Math.max(lo, Math.min(hi, v));
            const dialog = [...document.querySelectorAll('[role=dialog]')].filter((d) => d.getBoundingClientRect().width > 0).pop();
            // everything a badge must not hide: visible words, field values, icons and pictures (what lies behind a dialog does not count)
            const words = [];
            const addWord = (r, el, text, icon = false) => {
                if (r.width < 2 || r.height < 2 || r.bottom < 0 || r.right < 0 || r.left > vw || (H <= vh && r.top > vh)) return;
                const px = clamp(r.left + r.width / 2, 0, vw - 1);
                const py = r.top + r.height / 2;
                if (py >= 0 && py < vh) {
                    const top = document.elementFromPoint(px, py);
                    if (top && !icon && !(top === el || el.contains(top) || top.contains(el))) return;
                    if (dialog && !dialog.contains(el)) return;
                }
                words.push({ x: r.left + sx, y: r.top + sy, w: r.width, h: r.height, text });
            };
            const tw = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
            for (let nd = tw.nextNode(); nd; nd = tw.nextNode()) {
                const el = nd.parentElement;
                if (!nd.textContent.trim() || /^[—–·-]$/.test(nd.textContent.trim()) || !el || ['SCRIPT', 'STYLE', 'NOSCRIPT'].includes(el.tagName) || el.closest('.sr-only')) continue;
                const cs = getComputedStyle(el);
                if (cs.visibility === 'hidden' || cs.opacity === '0') continue;
                const range = document.createRange();
                range.selectNodeContents(nd);
                for (const r of range.getClientRects()) addWord(r, el, nd.textContent.trim().slice(0, 30));
            }
            const measure = document.createElement('canvas').getContext('2d');
            for (const el of document.querySelectorAll('input, textarea')) {
                const text = ['date', 'time', 'month'].includes(el.type) ? 'mm/dd/yyyyy' : el.value || el.placeholder;
                if (!text || ['checkbox', 'radio', 'hidden'].includes(el.type)) continue;
                const cs = getComputedStyle(el);
                measure.font = `${cs.fontWeight} ${cs.fontSize} ${cs.fontFamily}`;
                const r = el.getBoundingClientRect();
                const rtl = cs.direction === 'rtl' ? cs.textAlign !== 'left' : ['right', 'end'].includes(cs.textAlign);
                const w = Math.min(measure.measureText(text).width * 1.05, r.width);
                const left = rtl ? r.right - parseFloat(cs.paddingRight) - w : r.left + parseFloat(cs.paddingLeft);
                addWord({ left, top: r.top + r.height / 2 - 9, width: w, height: 18, right: left + w, bottom: r.top + r.height / 2 + 9 }, el, text.slice(0, 30));
            }
            for (const el of document.querySelectorAll('main svg, header svg, aside svg, nav svg, [role=dialog] svg, img, input[type=checkbox], input[type=radio], [role=switch]')) {
                const r = el.getBoundingClientRect();
                if (r.width <= 60 && r.height <= 60) addWord(r, el, '(icon)', true);
            }

            // frames: 5 px around the target, less on a side where a word or another marked thing is close (a line must not cross it)
            const frames = marks.map((m, i) => {
                const b = { l: m.box.x + sx, t: m.box.y + sy, r: m.box.x + m.box.width + sx, b: m.box.y + m.box.height + sy };
                const low = m.words ? 0 : -3; // a button or menu item has room inside, plain words have not
                const pad = { l: 5, t: 5, r: 5, b: 5 };
                const near = (o, room) => {
                    const besideY = o.t < b.b && o.b > b.t;
                    const besideX = o.l < b.r && o.r > b.l;
                    if (besideY && o.l >= b.r - 1) pad.r = Math.min(pad.r, Math.max(low, room(o.l - b.r)));
                    if (besideY && o.r <= b.l + 1) pad.l = Math.min(pad.l, Math.max(low, room(b.l - o.r)));
                    if (besideX && o.t >= b.b - 1) pad.b = Math.min(pad.b, Math.max(low, room(o.t - b.b)));
                    if (besideX && o.b <= b.t + 1) pad.t = Math.min(pad.t, Math.max(low, room(b.t - o.b)));
                };
                for (const w of words) near({ l: w.x, t: w.y + w.h * 0.12, r: w.x + w.w, b: w.y + w.h * 0.88 }, (gap) => gap - 4);
                marks.forEach((o, j) => j !== i && near({ l: o.box.x + sx, t: o.box.y + sy, r: o.box.x + o.box.width + sx, b: o.box.y + o.box.height + sy }, (gap) => (gap - 4) / 2));
                const x = clamp(b.l - pad.l, sx + 2, sx + vw - 4);
                const y = clamp(b.t - pad.t, sy + 2, sy + Math.max(vh, H) - 4);
                return { x, y, w: Math.min(b.r + pad.r, sx + vw - 2) - x, h: b.b + pad.b - y };
            });

            // fields and buttons: not hidden by a badge on their empty part, but a free place is better
            const controls = [...document.querySelectorAll('input:not([type=checkbox]):not([type=radio]), textarea, button, [role=combobox], [role=tab]')]
                .map((el) => el.getBoundingClientRect())
                .filter((r) => r.width > 2 && r.height > 2 && r.width < vw * 0.7)
                .map((r) => ({ x: r.left + sx, y: r.top + sy, w: r.width, h: r.height }));

            const hitsBox = (x, y, r, b, m = 0) => x + r + m > b.x && x - r - m < b.x + b.w && y + r + m > b.y && y - r - m < b.y + b.h;
            const cross = (p, q, r) => (q[0] - p[0]) * (r[1] - p[1]) - (q[1] - p[1]) * (r[0] - p[0]);
            const segs = (a, b, c, d) => cross(a, b, c) * cross(a, b, d) < 0 && cross(c, d, a) * cross(c, d, b) < 0;
            const lineHits = (a, b, f, m = 3) => {
                const [x0, y0, x1, y1] = [f.x - m, f.y - m, f.x + f.w + m, f.y + f.h + m];
                const inside = ([x, y]) => x > x0 && x < x1 && y > y0 && y < y1;
                return inside(a) || inside(b) || segs(a, b, [x0, y0], [x1, y1]) || segs(a, b, [x0, y1], [x1, y0]);
            };
            const tip = (pos, f) => [clamp(pos[0], f.x, f.x + f.w), clamp(pos[1], f.y, f.y + f.h)];
            const candidates = (f, at) => {
                const out = [];
                const push = (side, x, y, extra) => out.push({ x, y, cost: extra * 0.35 + (at && at !== side ? 14 : 0) });
                const slide = (lo, len) => (len < 40 ? [lo + len / 2] : [0.5, 0.35, 0.65, 0.2, 0.8, 0.08, 0.92].map((k) => lo + len * k));
                for (let e = 0; e <= 190; e += 10) {
                    const g = 48 + e;
                    slide(f.x, f.w).forEach((x, i) => { push('top', x, f.y - g, e + i * 4); push('bottom', x, f.y + f.h + g, e + i * 4); });
                    slide(f.y, f.h).forEach((y, i) => { push('left', f.x - g, y, e + i * 4); push('right', f.x + f.w + g, y, e + i * 4); });
                    const k = g * 0.75;
                    push('tl', f.x - k, f.y - k, e + 12);
                    push('tr', f.x + f.w + k, f.y - k, e + 12);
                    push('bl', f.x - k, f.y + f.h + k, e + 12);
                    push('br', f.x + f.w + k, f.y + f.h + k, e + 12);
                }
                // last resort: the badge sits on a corner of its own frame, without an arrow
                for (const [x, y] of [[f.x, f.y], [f.x + f.w, f.y], [f.x, f.y + f.h], [f.x + f.w, f.y + f.h]]) out.push({ x, y, cost: 75, corner: true });
                return out;
            };
            const pos = marks.map(() => null);
            const why = marks.map(() => []);
            const score = (i, c, explain) => {
                const f = frames[i];
                if (c.x - R < sx + 4 || c.x + R > sx + vw - 4 || c.y - R < sy + 4 || c.y + R > (full ? H : sy + vh) - 4) return Infinity;
                let s = c.cost;
                const end = tip([c.x, c.y], f);
                for (const w of words) {
                    if (hitsBox(c.x, c.y, R, w, 5)) { s += 220; explain?.push(`badge on "${w.text}"`); }
                    else if (!c.corner && !(w.x >= f.x && w.y >= f.y && w.x + w.w <= f.x + f.w && w.y + w.h <= f.y + f.h) && lineHits([c.x, c.y], end, w, 7)) { s += 60; explain?.push(`arrow over "${w.text}"`); }
                }
                if (controls.some((o) => hitsBox(c.x, c.y, R, o, 1))) s += 45;
                frames.forEach((o, j) => {
                    if (j === i) return;
                    if (hitsBox(c.x, c.y, R, o, 3)) { s += 400; explain?.push(`badge on frame ${marks[j].n}`); }
                    else if (!c.corner && lineHits([c.x, c.y], end, o, 2)) { s += 250; explain?.push(`arrow through frame ${marks[j].n}`); }
                });
                pos.forEach((o, j) => {
                    if (j === i || !o) return;
                    if (Math.hypot(o.x - c.x, o.y - c.y) < R * 2.7) { s += 600; explain?.push(`badge too near ${marks[j].n}`); }
                    if (!o.corner && !c.corner && segs([c.x, c.y], end, [o.x, o.y], tip([o.x, o.y], frames[j]))) { s += 300; explain?.push(`arrow crosses ${marks[j].n}`); }
                    if (lineHits([c.x, c.y], end, { x: o.x - R, y: o.y - R, w: 2 * R, h: 2 * R }, 3)) { s += 300; explain?.push(`arrow over badge ${marks[j].n}`); }
                });
                return s;
            };
            const cands = marks.map((m, i) => candidates(frames[i], m.at));
            for (let round = 0; round < 4; round++) {
                marks.forEach((m, i) => {
                    let best = null;
                    let low = Infinity;
                    for (const c of cands[i]) {
                        const v = c.cost >= low ? Infinity : score(i, c);
                        if (v < low) [low, best] = [v, c];
                    }
                    pos[i] = best ?? { x: clamp(frames[i].x, sx + R + 4, sx + vw - R - 4), y: clamp(frames[i].y, sy + R + 4, sy + vh - R - 4), cost: 0, corner: true };
                });
            }
            marks.forEach((m, i) => score(i, pos[i], why[i]));

            for (const [idx, m] of marks.entries()) {
                const b = frames[idx];
                const { x: cx, y: cy } = pos[idx];
                const tx = clamp(cx, b.x, b.x + b.w);
                const ty = clamp(cy, b.y, b.y + b.h);
                const d = Math.hypot(tx - cx, ty - cy) || 1;
                const ux = (tx - cx) / d;
                const uy = (ty - cy) / d;
                const g = document.createElementNS(ns, 'g');
                if (!print) {
                    const x1 = cx + ux * (R + 1);
                    const y1 = cy + uy * (R + 1);
                    const x2 = tx - ux * 3;
                    const y2 = ty - uy * 3;
                    g.innerHTML = `<rect x="${b.x}" y="${b.y}" width="${b.w}" height="${b.h}" rx="9" fill="rgba(225,29,72,.06)" stroke="${RED}" stroke-width="3"/>
                      ${d > R + 8 ? `<line x1="${x1}" y1="${y1}" x2="${x2}" y2="${y2}" stroke="${RED}" stroke-width="3.5" stroke-linecap="round" marker-end="url(#__ah)"/>` : ''}
                      <circle cx="${cx}" cy="${cy}" r="${R}" fill="${RED}" stroke="#fff" stroke-width="3" filter="url(#__sh)"/>
                      <text x="${cx}" y="${cy + 6}" text-anchor="middle" font-family="Inter, Arial, sans-serif" font-size="17" font-weight="800" fill="#fff">${m.n}</text>`;
                } else {
                    const c = m.see ? PRINT.see : PRINT.do;
                    const dash = m.see ? 'stroke-dasharray="8 5"' : '';
                    // arrow: from the badge edge to 2px outside the frame, head drawn as a polygon so it can carry a halo
                    const x1 = cx + ux * (R + 3);
                    const y1 = cy + uy * (R + 3);
                    const x2 = tx - ux * 2;
                    const y2 = ty - uy * 2;
                    const hl = 13;
                    const hw = 7.5;
                    const bx = x2 - ux * hl;
                    const by = y2 - uy * hl;
                    const head = `${x2},${y2} ${bx - uy * hw},${by + ux * hw} ${bx + uy * hw},${by - ux * hw}`;
                    const arrow = d > R + 22
                        ? `<line x1="${x1}" y1="${y1}" x2="${bx}" y2="${by}" stroke="#fff" stroke-width="8" stroke-linecap="round"/>
                           <polygon points="${head}" fill="#fff" stroke="#fff" stroke-width="4.5" stroke-linejoin="round"/>
                           <line x1="${x1}" y1="${y1}" x2="${bx + ux * 2}" y2="${by + uy * 2}" stroke="${c}" stroke-width="3.6" stroke-linecap="round" ${m.see ? 'stroke-dasharray="7 5"' : ''}/>
                           <polygon points="${head}" fill="${c}" stroke="${c}" stroke-width="1" stroke-linejoin="round"/>`
                        : '';
                    const badge = m.see
                        ? `<rect x="${cx - R}" y="${cy - R}" width="${2 * R}" height="${2 * R}" rx="7" fill="#fff" stroke="#fff" stroke-width="7"/>
                           <rect x="${cx - R}" y="${cy - R}" width="${2 * R}" height="${2 * R}" rx="7" fill="#fff" stroke="${c}" stroke-width="3.5"/>
                           <text x="${cx}" y="${cy + 6.5}" text-anchor="middle" font-family="Inter, Arial, sans-serif" font-size="18.5" font-weight="900" fill="${c}">${m.n}</text>`
                        : `<circle cx="${cx}" cy="${cy}" r="${R + 3.5}" fill="#fff" stroke="${PRINT.ink}" stroke-width="1.4"/>
                           <circle cx="${cx}" cy="${cy}" r="${R}" fill="${c}"/>
                           <text x="${cx}" y="${cy + 6.5}" text-anchor="middle" font-family="Inter, Arial, sans-serif" font-size="18.5" font-weight="900" fill="#fff">${m.n}</text>`;
                    g.innerHTML = `<rect x="${b.x}" y="${b.y}" width="${b.w}" height="${b.h}" rx="8" fill="none" stroke="#fff" stroke-width="${m.words ? 5 : 7.5}"/>
                      <rect x="${b.x}" y="${b.y}" width="${b.w}" height="${b.h}" rx="8" fill="${m.see ? 'rgba(29,78,216,.04)' : 'rgba(185,28,28,.05)'}" stroke="${c}" stroke-width="3.4" ${dash}/>
                      ${arrow}${badge}`;
                }
                if (m.label) {
                    const t = document.createElementNS(ns, 'g');
                    const lx = cx + R + 6;
                    t.innerHTML = `<rect x="${lx}" y="${cy - 13}" width="${m.label.length * 8 + 14}" height="26" rx="6" fill="${RED}"/><text x="${lx + 7}" y="${cy + 5}" font-family="Inter, Arial" font-size="14" font-weight="700" fill="#fff">${m.label}</text>`;
                    g.appendChild(t);
                }
                svg.appendChild(g);
            }
            document.body.appendChild(svg);
            return why.flatMap((list, i) => list.map((t) => `${marks[i].n}: ${t}`));
        },
        { marks, RED, PRINT, style, full },
    );
}

export async function clearMarks(page) {
    await page.evaluate(() => document.getElementById('__guide_marks')?.remove());
}
