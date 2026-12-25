import type { DocumentType } from '@/components/students/types';

/** Kinds with one current file each (image only); every other type takes several files, image or PDF. */
export const SINGLE_DOCUMENTS: ReadonlyArray<string> = ['photo', 'cnic_front', 'cnic_back'];

/** A file chosen in the wizard that is not saved yet. */
export interface ExtraDocument {
    key: string;
    kind: string;
    file: File;
}

/** Types marked "remind at admission" of which no file is there. A reminder only: nothing is blocked. */
export function missingDocuments(types: ReadonlyArray<DocumentType>, have: ReadonlyArray<string>): DocumentType[] {
    return types.filter((d) => d.required && !have.includes(d.value));
}
