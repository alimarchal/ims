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
 */

const RED = '#E11D48';
export const PRINT = { do: '#B91C1C', see: '#1D4ED8', ink: '#111827' };

/**
 * @param {import('playwright').Page} page
 * @param {{ box: {x:number,y:number,width:number,height:number}, n: number|string, at?: string, see?: boolean, label?: string }[]} marks
 * @param {'classic'|'print'} style
 */
export async function drawMarks(page, marks, style = 'classic') {
    await page.evaluate(
        ({ marks, RED, PRINT, style }) => {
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
            const placed = [];
            const frames = marks.map((m) => {
                const pad = 5;
                return { x: m.box.x - pad + sx, y: m.box.y - pad + sy, w: m.box.width + pad * 2, h: m.box.height + pad * 2 };
            });
            const clamp = (v, lo, hi) => Math.max(lo, Math.min(hi, v));
            // a badge must not sit on another mark's frame either (it would hide what that mark points at)
            const onFrame = (x, y) => frames.some((f) => x + R > f.x - 2 && x - R < f.x + f.w + 2 && y + R > f.y - 2 && y - R < f.y + f.h + 2);
            for (const [idx, m] of marks.entries()) {
                const b = frames[idx];
                const cx0 = b.x + b.w / 2;
                const cy0 = b.y + b.h / 2;
                const gap = print ? 40 : 46;
                const cands = {
                    left: [b.x - gap - R, cy0],
                    right: [b.x + b.w + gap + R, cy0],
                    top: [cx0, b.y - gap - R],
                    bottom: [cx0, b.y + b.h + gap + R],
                    tl: [b.x - gap, b.y - gap],
                    tr: [b.x + b.w + gap, b.y - gap],
                    bl: [b.x - gap, b.y + b.h + gap],
                    br: [b.x + b.w + gap, b.y + b.h + gap],
                };
                const auto = cx0 - sx > vw / 2 ? ['bl', 'left', 'tl', 'bottom', 'top', 'br', 'right', 'tr'] : ['br', 'right', 'tr', 'bottom', 'top', 'bl', 'left', 'tl'];
                const order = m.at ? [m.at, ...auto.filter((k) => k !== m.at)] : auto;
                let pos = null;
                const dir = { left: [-1, 0], right: [1, 0], top: [0, -1], bottom: [0, 1], tl: [-1, -1], tr: [1, -1], bl: [-1, 1], br: [1, 1] };
                for (const strict of [true, false]) {
                    search: for (const extra of [0, 30, 60, 90, 120]) {
                        for (const k of strict && m.at ? [m.at] : order) {
                            const [x0, y0] = cands[k];
                            const [dx, dy] = dir[k];
                            const x = x0 + dx * extra;
                            const y = y0 + dy * extra;
                            const inside = x - R > sx + 3 && x + R < sx + vw - 3 && y - R > sy + 3 && y + R < sy + Math.max(vh, H) - 3 && (y + R < sy + vh - 3 || H > vh);
                            const free = placed.every(([px, py]) => Math.hypot(px - x, py - y) > R * 2.7);
                            if (inside && free && (!print || !onFrame(x, y))) {
                                pos = [x, y];
                                break search;
                            }
                        }
                    }
                    if (pos) break;
                }
                if (!pos) pos = [clamp(cands.bl[0], sx + R + 3, sx + vw - R - 3), clamp(cands.bl[1], sy + R + 3, sy + vh - R - 3)];
                placed.push(pos);
                const [cx, cy] = pos;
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
                    g.innerHTML = `<rect x="${b.x}" y="${b.y}" width="${b.w}" height="${b.h}" rx="8" fill="none" stroke="#fff" stroke-width="7.5"/>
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
        },
        { marks, RED, PRINT, style },
    );
}

export async function clearMarks(page) {
    await page.evaluate(() => document.getElementById('__guide_marks')?.remove());
}
