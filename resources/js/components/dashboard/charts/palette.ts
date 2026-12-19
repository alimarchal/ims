export type ChartTone = 'accent' | 'success' | 'warning' | 'danger' | 'info' | 'neutral';

/** Literal class names (Tailwind must see them). All colours are design tokens, so light/dark come for free. */
export const TONE: Record<ChartTone, { stroke: string; fill: string; bg: string; text: string }> = {
    accent: { stroke: 'stroke-accent-solid', fill: 'fill-accent-solid', bg: 'bg-accent-solid', text: 'text-accent' },
    success: { stroke: 'stroke-success-solid', fill: 'fill-success-solid', bg: 'bg-success-solid', text: 'text-success' },
    warning: { stroke: 'stroke-warning-solid', fill: 'fill-warning-solid', bg: 'bg-warning-solid', text: 'text-warning' },
    danger: { stroke: 'stroke-danger-solid', fill: 'fill-danger-solid', bg: 'bg-danger-solid', text: 'text-danger' },
    info: { stroke: 'stroke-info', fill: 'fill-info', bg: 'bg-info', text: 'text-info' },
    neutral: { stroke: 'stroke-ink-3', fill: 'fill-ink-3', bg: 'bg-ink-3', text: 'text-ink-2' },
};

/** Categorical order for donuts: neighbours stay distinguishable (not by colour alone: legend shows values too). */
export const CATEGORICAL: ChartTone[] = ['accent', 'success', 'warning', 'info', 'danger', 'neutral'];
