import clsx, { type ClassValue } from 'clsx';

/** Join class names (clsx). Tailwind conflicts are avoided by convention: pass overrides last via `className`. */
export function cn(...inputs: ClassValue[]): string {
    return clsx(inputs);
}
