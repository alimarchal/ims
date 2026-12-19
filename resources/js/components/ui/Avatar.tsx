import { useState } from 'react';
import { cn } from '@/lib/cn';
import { initials } from '@/lib/format';

const PALETTE = ['bg-[#0071e3]', 'bg-[#34c759]', 'bg-[#ff9500]', 'bg-[#af52de]', 'bg-[#ff2d55]', 'bg-[#5ac8fa]', 'bg-[#5856d6]', 'bg-[#a2845e]'];

function hash(s: string): number {
    let h = 0;
    for (let i = 0; i < s.length; i++) h = (h * 31 + s.charCodeAt(i)) | 0;
    return Math.abs(h);
}

const sizes = { xs: 'size-6 text-[10px]', sm: 'size-8 text-[12px]', md: 'size-10 text-[14px]', lg: 'size-14 text-[18px]', xl: 'size-20 text-[24px]' } as const;

/** Photo (same-origin URL only: student photos come from the private-disk controller) or coloured initials. */
export function Avatar({ name, src, size = 'md', className }: { name: string; src?: string | null; size?: keyof typeof sizes; className?: string }) {
    const [broken, setBroken] = useState(false);
    const base = cn('inline-grid shrink-0 place-items-center overflow-hidden rounded-full font-semibold text-white select-none', sizes[size], className);
    if (src && !broken) {
        return <img src={src} alt={name} onError={() => setBroken(true)} className={cn(base, 'object-cover')} loading="lazy" decoding="async" />;
    }
    return (
        <span className={cn(base, PALETTE[hash(name) % PALETTE.length])} role="img" aria-label={name}>
            <span className="ltr-iso">{initials(name) || '?'}</span>
        </span>
    );
}
