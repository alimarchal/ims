import type { I18nLabel, PageMeta } from '@/types/core';

export interface Opt extends I18nLabel {
    value: string;
    code?: string;
}

export interface DocumentType extends I18nLabel {
    value: string;
    required?: boolean;
}

export interface StudentOptions {
    statuses: Opt[];
    districts: Opt[];
    qualifications: Opt[];
    blood_groups: Opt[];
    networks: Opt[];
    referral_sources: Opt[];
    admission_types: Opt[];
    computer_knowledge: Opt[];
    certification_required?: Opt[];
    /** Kinds of files (value = code); `required` only shows a reminder. */
    document_types?: DocumentType[];
    branches: Opt[];
    programs: Opt[];
}

export type ContactKind = 'mobile' | 'landline' | 'email';

/** Editable contact row (the API accepts the same shape). `value` is E.164 for phones, lower-case for e-mail. */
export interface ContactDraft {
    key: string;
    kind: ContactKind;
    value: string;
    phone_network_id: string;
    label: string;
    is_primary: boolean;
    sms_opt_in: boolean;
    whatsapp_opt_in: boolean;
    email_opt_in: boolean;
    /** Kept from the stored row so that saving does not re-activate a switched-off number. */
    is_active?: boolean;
}

export interface ContactRow {
    id: string;
    kind: ContactKind;
    value: string;
    display: string;
    phone_network_id: string | null;
    network: string | null;
    label: string | null;
    is_primary: boolean;
    sms_opt_in: boolean;
    whatsapp_opt_in: boolean;
    email_opt_in: boolean;
    is_active: boolean;
}

export type Relationship = 'father' | 'mother' | 'husband' | 'wife' | 'brother' | 'sister' | 'uncle' | 'guardian' | 'other';

export interface GuardianDraft {
    key: string;
    guardian_id: string | null;
    name: string;
    cnic: string;
    occupation: string;
    relationship: Relationship;
    is_primary: boolean;
    is_emergency: boolean;
    contacts: ContactDraft[];
}

export interface GuardianRow {
    guardian_id: string;
    name: string;
    cnic: string | null;
    occupation: string | null;
    relationship: Relationship;
    is_primary: boolean;
    is_emergency: boolean;
    contacts: ContactRow[];
}

export interface DocumentRow {
    id: string;
    /** Code of a document type; `label` is its name now (also for a type that is switched off). */
    kind: string;
    label: I18nLabel;
    mime: string;
    size: number;
    created_at: string | null;
    url: string;
}

export interface LabelRef extends I18nLabel {
    id: string;
}

export interface StudentDetail {
    uuid: string;
    admission_no: string;
    first_name: string;
    last_name: string | null;
    name: string;
    gender: 'male' | 'female' | 'other';
    dob: string | null;
    age: number | null;
    cnic: string | null;
    cnic_formatted: string | null;
    address: string | null;
    admitted_on: string;
    archived_at: string | null;
    created_at: string | null;
    created_by: string | null;
    status: (LabelRef & { code: string }) | null;
    branch: { id: string; name: string; code: string } | null;
    qualification: LabelRef | null;
    district: LabelRef | null;
    blood_group: LabelRef | null;
    referral_source: LabelRef | null;
    admission_type: LabelRef | null;
    certification_required?: LabelRef | null;
    applied_program_ids?: string[];
    computer_knowledge: LabelRef | null;
    photo_url: string | null;
    contacts: ContactRow[];
    guardians: GuardianRow[];
    documents: DocumentRow[];
}

export interface StudentListRow {
    uuid: string;
    admission_no: string;
    name: string;
    gender: string;
    status: { code: string; en: string; ur: string } | null;
    branch: string | null;
    branch_name: string | null;
    district: I18nLabel | null;
    mobile: string | null;
    admitted_on: string;
    dues: string;
    archived: boolean;
}

export interface DuplicateMatch {
    uuid: string;
    name: string;
    admission_no: string;
    branch: string | null;
    match: 'cnic' | 'phone';
    openable: boolean;
    /** Student status code (completed, dropped, inactive…). */
    status?: string | null;
    /** Left or finished before: suggest re-admission (a new enrolment on the same record). */
    returning?: boolean;
}

export type { PageMeta };

let seq = 0;
export const uid = (): string => `k${Date.now().toString(36)}${(seq++).toString(36)}`;

export const blankContact = (kind: ContactKind = 'mobile', primary = false): ContactDraft => ({
    key: uid(), kind, value: '', phone_network_id: '', label: '', is_primary: primary,
    sms_opt_in: kind === 'mobile', whatsapp_opt_in: kind === 'mobile', email_opt_in: kind === 'email',
});

export const contactFromRow = (c: ContactRow): ContactDraft => ({
    key: c.id, kind: c.kind, value: c.value, phone_network_id: c.phone_network_id ?? '', label: c.label ?? '', is_primary: c.is_primary,
    sms_opt_in: c.sms_opt_in, whatsapp_opt_in: c.whatsapp_opt_in, email_opt_in: c.email_opt_in, is_active: c.is_active,
});

export const blankGuardian = (primary = false): GuardianDraft => ({
    key: uid(), guardian_id: null, name: '', cnic: '', occupation: '', relationship: 'father', is_primary: primary, is_emergency: primary,
    contacts: [blankContact('mobile', true)],
});

export const guardianFromRow = (g: GuardianRow): GuardianDraft => ({
    key: g.guardian_id, guardian_id: g.guardian_id, name: g.name, cnic: g.cnic ?? '', occupation: g.occupation ?? '', relationship: g.relationship,
    is_primary: g.is_primary, is_emergency: g.is_emergency, contacts: g.contacts.map(contactFromRow),
});

/** API payload (drops client keys and empty rows). */
export const contactPayload = (list: ContactDraft[]) =>
    list.filter((c) => c.value.trim() !== '').map(({ key: _k, phone_network_id, label, ...c }) => ({ ...c, phone_network_id: phone_network_id || null, label: label || null }));

export const guardianPayload = (list: GuardianDraft[]) =>
    list.filter((g) => g.name.trim() !== '').map(({ key: _k, contacts, cnic, occupation, ...g }) => ({ ...g, cnic: cnic || null, occupation: occupation || null, contacts: contactPayload(contacts) }));

export const RELATIONSHIPS: Relationship[] = ['father', 'mother', 'husband', 'wife', 'brother', 'sister', 'uncle', 'guardian', 'other'];
