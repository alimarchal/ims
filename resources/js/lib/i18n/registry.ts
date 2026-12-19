/**
 * Type registry for translation keys. Every `<module>.en.ts` augments `Messages` with its own keys:
 *
 *   const en = { 'students.title': 'Students' };
 *   export default en;
 *   declare module '@/lib/i18n/registry' { interface Messages extends Keys<typeof en> {} }
 *
 * and `<module>.ur.ts` is typed `Dict<typeof en>` so tsc fails when an Urdu key is missing or extra.
 */
// eslint-disable-next-line @typescript-eslint/no-empty-object-type
export interface Messages {}

export type MessageKey = Extract<keyof Messages, string>;

/** Same keys as the English dictionary, string values (the Urdu file's type). */
export type Dict<T> = { readonly [K in keyof T]: string };

/** Helper for the module augmentation above. */
export type Keys<T> = { [K in keyof T]: string };
