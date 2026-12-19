export interface CourseResult {
    obtained: number;
    max: number;
    percent: number;
    grade: string;
    passed: boolean;
    failed_components?: string[];
    gpa?: number;
}

export interface Reason {
    code: 'status' | 'not_finished' | 'already_issued' | 'fees_due' | 'failed' | 'marks_missing';
    amount?: number;
}

export interface TemplateInfo {
    key: string;
    name: string;
    description: string;
    orientation: 'landscape' | 'portrait';
    thumb: string;
}

export interface Option {
    value: string;
    label: string;
}

export const LANGUAGES = ['en', 'ur', 'bilingual'] as const;
export type Language = (typeof LANGUAGES)[number];
