import { cn } from '@/lib/cn';

/** Shimmering placeholder (motion-reduced users see a static block). */
export function Skeleton({ className }: { className?: string }) {
    return <span aria-hidden className={cn('skeleton block h-4 rounded-md', className)} />;
}

/** A few text lines. */
export function SkeletonText({ lines = 3 }: { lines?: number }) {
    return (
        <span className="flex flex-col gap-2" aria-hidden>
            {Array.from({ length: lines }, (_, i) => (
                <Skeleton key={i} className={i === lines - 1 ? 'w-2/3' : 'w-full'} />
            ))}
        </span>
    );
}
