import type { PageMeta } from '@/types/core';
import { parseQuery } from '@/components/datalist/queryString';

export interface DemoStudent {
    uuid: string;
    admission_no: string;
    name: string;
    father: string;
    program: string;
    status: 'active' | 'applicant' | 'completed' | 'frozen' | 'dropped';
    phone: string;
    balance: number;
    admitted_on: string;
    branch: string;
}

const FIRST = ['Ali', 'Ayesha', 'Hamza', 'Fatima', 'Usman', 'Zainab', 'Bilal', 'Maryam', 'Hassan', 'Sana', 'Ahmed', 'Hira', 'Saad', 'Iqra', 'Danish', 'Noor'];
const LAST = ['Raza', 'Khan', 'Awan', 'Mughal', 'Qureshi', 'Abbasi', 'Butt', 'Malik', 'Chaudhry', 'Mir', 'Shah', 'Kiani'];
export const PROGRAMS = ['DIT (1 year)', 'Graphic Design', 'Web Development', 'MS Office', 'Freelancing', 'Python'];
const STATUSES: DemoStudent['status'][] = ['active', 'active', 'active', 'applicant', 'completed', 'frozen', 'dropped'];

function rnd(seed: number): () => number {
    let s = seed;
    return () => {
        s = (s * 16807) % 2147483647;
        return (s - 1) / 2147483646;
    };
}

export const STUDENTS: DemoStudent[] = (() => {
    const r = rnd(42);
    return Array.from({ length: 57 }, (_, i) => {
        const f = FIRST[Math.floor(r() * FIRST.length)] ?? 'Ali';
        const l = LAST[Math.floor(r() * LAST.length)] ?? 'Khan';
        const day = new Date(2026, Math.floor(r() * 12), 1 + Math.floor(r() * 27));
        return {
            uuid: `0193d2c4-0000-7000-8000-${String(i).padStart(12, '0')}`,
            admission_no: `MCSIT-26-${String(101 + i).padStart(5, '0')}`,
            name: `${f} ${l}`,
            father: `${FIRST[Math.floor(r() * FIRST.length)] ?? 'Ahmed'} ${l}`,
            program: PROGRAMS[Math.floor(r() * PROGRAMS.length)] ?? 'DIT (1 year)',
            status: STATUSES[Math.floor(r() * STATUSES.length)] ?? 'active',
            phone: `+923${String(Math.floor(r() * 5))}${String(Math.floor(1e8 + r() * 9e8)).slice(0, 8)}`,
            balance: Math.floor(r() * 6) * 2500,
            admitted_on: `${day.getFullYear()}-${String(day.getMonth() + 1).padStart(2, '0')}-${String(day.getDate()).padStart(2, '0')}`,
            branch: r() > 0.3 ? 'Main Campus' : 'City Branch',
        };
    });
})();

/** Client-side stand-in for a Spatie QueryBuilder endpoint (filter[...], sort, page, per_page). */
export function demoFetcher(qs: string, signal: AbortSignal): Promise<{ data: DemoStudent[]; meta: PageMeta }> {
    const q = parseQuery(qs);
    const f = q.filters;
    let rows = STUDENTS.filter((s) => {
        if (f.q && !`${s.name} ${s.admission_no} ${s.phone} ${s.father}`.toLowerCase().includes(f.q.toLowerCase())) return false;
        if (f.status && !f.status.split(',').includes(s.status)) return false;
        if (f.program && s.program !== f.program) return false;
        if (f.admitted_from && s.admitted_on < f.admitted_from) return false;
        if (f.admitted_to && s.admitted_on > f.admitted_to) return false;
        if (f.balance_min && s.balance < Number(f.balance_min)) return false;
        if (f.balance_max && s.balance > Number(f.balance_max)) return false;
        if (f.has_balance === '1' && s.balance <= 0) return false;
        if (f.branch && s.branch !== f.branch) return false;
        return true;
    });
    if (q.sort) {
        const desc = q.sort.startsWith('-');
        const key = q.sort.replace(/^-/, '') as keyof DemoStudent;
        rows = [...rows].sort((a, b) => (a[key] < b[key] ? -1 : a[key] > b[key] ? 1 : 0) * (desc ? -1 : 1));
    }
    const per = q.perPage ?? 10;
    const last = Math.max(1, Math.ceil(rows.length / per));
    const page = Math.min(q.page, last);
    const data = rows.slice((page - 1) * per, page * per);
    const meta: PageMeta = { current_page: page, last_page: last, per_page: per, total: rows.length, from: rows.length ? (page - 1) * per + 1 : null, to: rows.length ? (page - 1) * per + data.length : null };
    return new Promise((resolve, reject) => {
        const timer = window.setTimeout(() => resolve({ data, meta }), 350);
        signal.addEventListener('abort', () => {
            window.clearTimeout(timer);
            reject(new DOMException('aborted', 'AbortError'));
        });
    });
}

/** A tiny valid one-page PDF (built in the browser) for the PdfPreview demo, so the page works offline. */
export function demoPdfUrl(): string {
    const text = 'IMS - PDF preview demo';
    const objs = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
        `<< /Length ${44 + text.length} >>\nstream\nBT /F1 24 Tf 72 760 Td (${text}) Tj ET\nendstream`,
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
    ];
    let pdf = '%PDF-1.4\n';
    const offsets: number[] = [];
    objs.forEach((o, i) => {
        offsets.push(pdf.length);
        pdf += `${i + 1} 0 obj\n${o}\nendobj\n`;
    });
    const xref = pdf.length;
    pdf += `xref\n0 ${objs.length + 1}\n0000000000 65535 f \n${offsets.map((o) => `${String(o).padStart(10, '0')} 00000 n \n`).join('')}`;
    pdf += `trailer\n<< /Size ${objs.length + 1} /Root 1 0 R >>\nstartxref\n${xref}\n%%EOF`;
    return URL.createObjectURL(new Blob([pdf], { type: 'application/pdf' }));
}
