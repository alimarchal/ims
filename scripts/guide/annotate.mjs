/**
 * Numbered red call-outs for the user-guide screenshots.
 * Draws, on top of the live page, a red frame around each target, a numbered circle beside it and an arrow from the
 * circle to the frame. The numbers are explained in the Urdu guide, so the picture itself carries no language.
 */

const RED = '#E11D48';

/**
 * @param {import('playwright').Page} page
 * @param {{ box: {x:number,y:number,width:number,height:number}, n: number|string, at?: 'left'|'right'|'top'|'bottom'|'tl'|'tr'|'bl'|'br', label?: string }[]} marks
 */
export async function drawMarks(page, marks) {
    await page.evaluate(
        ({ marks, RED }) => {
            document.getElementById('__guide_marks')?.remove();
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
            svg.setAttribute('style', `position:absolute;left:0;top:0;z-index:2147483647;pointer-events:none;overflow:visible`);
            svg.innerHTML = `<defs><marker id="__ah" viewBox="0 0 10 10" refX="8" refY="5" markerWidth="5" markerHeight="5" orient="auto-start-reverse"><path d="M0,0 L10,5 L0,10 z" fill="${RED}"/></marker>
              <filter id="__sh" x="-50%" y="-50%" width="200%" height="200%"><feDropShadow dx="0" dy="1" stdDeviation="1.5" flood-color="#000" flood-opacity=".35"/></filter></defs>`;
            const R = 17;
            const placed = [];
            const clamp = (v, lo, hi) => Math.max(lo, Math.min(hi, v));
            for (const m of marks) {
                const pad = 5;
                const b = { x: m.box.x - pad + sx, y: m.box.y - pad + sy, w: m.box.width + pad * 2, h: m.box.height + pad * 2 };
                const cx0 = b.x + b.w / 2;
                const cy0 = b.y + b.h / 2;
                const gap = 46;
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
                const order = m.at ? [m.at] : (cx0 - sx > vw / 2 ? ['bl', 'left', 'tl', 'bottom', 'top', 'br', 'right'] : ['br', 'right', 'tr', 'bottom', 'top', 'bl', 'left']);
                let pos = null;
                const dir = { left: [-1, 0], right: [1, 0], top: [0, -1], bottom: [0, 1], tl: [-1, -1], tr: [1, -1], bl: [-1, 1], br: [1, 1] };
                search: for (const extra of [0, 34, 68, 102]) {
                    for (const k of order) {
                        const [x0, y0] = cands[k];
                        const [dx, dy] = dir[k];
                        const x = x0 + dx * extra;
                        const y = y0 + dy * extra;
                        const inside = x - R > sx + 2 && x + R < sx + vw - 2 && y - R > sy + 2 && y + R < sy + vh - 2;
                        const free = placed.every(([px, py]) => Math.hypot(px - x, py - y) > R * 2.6);
                        if (inside && free) {
                            pos = [x, y];
                            break search;
                        }
                    }
                }
                if (!pos && m.at) pos = [clamp(cands[m.at][0], sx + R + 2, sx + vw - R - 2), clamp(cands[m.at][1], sy + R + 2, sy + H - R - 2)];
                if (!pos) pos = [clamp(cands.bl[0], sx + R + 2, sx + vw - R - 2), clamp(cands.bl[1], sy + R + 2, sy + vh - R - 2)];
                placed.push(pos);
                const [cx, cy] = pos;
                // nearest point of the frame to the circle
                const tx = clamp(cx, b.x, b.x + b.w);
                const ty = clamp(cy, b.y, b.y + b.h);
                const d = Math.hypot(tx - cx, ty - cy) || 1;
                const x1 = cx + ((tx - cx) / d) * (R + 1);
                const y1 = cy + ((ty - cy) / d) * (R + 1);
                const x2 = tx - ((tx - cx) / d) * 3;
                const y2 = ty - ((ty - cy) / d) * 3;
                const g = document.createElementNS(ns, 'g');
                g.innerHTML = `<rect x="${b.x}" y="${b.y}" width="${b.w}" height="${b.h}" rx="9" fill="rgba(225,29,72,.06)" stroke="${RED}" stroke-width="3"/>
                  ${d > R + 8 ? `<line x1="${x1}" y1="${y1}" x2="${x2}" y2="${y2}" stroke="${RED}" stroke-width="3.5" stroke-linecap="round" marker-end="url(#__ah)"/>` : ''}
                  <circle cx="${cx}" cy="${cy}" r="${R}" fill="${RED}" stroke="#fff" stroke-width="3" filter="url(#__sh)"/>
                  <text x="${cx}" y="${cy + 6}" text-anchor="middle" font-family="Inter, Arial, sans-serif" font-size="17" font-weight="800" fill="#fff">${m.n}</text>`;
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
        { marks, RED },
    );
}

export async function clearMarks(page) {
    await page.evaluate(() => document.getElementById('__guide_marks')?.remove());
}
