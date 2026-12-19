export type GroupKind = 'teacher' | 'room' | 'slot' | 'program' | 'branch';
export type Channel = 'whatsapp' | 'sms' | 'email';

export interface Paged<T> { data: T[]; meta: { current_page: number; last_page: number; per_page: number; total: number; from: number | null; to: number | null } }

export interface DeskRow {
    student_id: string;
    name: string;
    admission_no: string;
    phone: string | null;
    phone_of: 'student' | 'guardian';
    tel: string | null;
    wa_link: string | null;
    consent: { whatsapp: boolean; sms: boolean; email: boolean };
    invoices: number;
    amount: string;
    oldest_due: string;
    days_overdue: number;
    promised_date: string | null;
    promise_id: string | null;
    promise_broken: boolean;
    teachers: string;
    rooms: string;
    slots: string;
    programs: string;
    branch: string;
    numbers: string;
    scheduled: boolean;
    invoice_id: string | null;
    last_reminder: { at: string; channel: string; status: string } | null;
    collect_url: string;
}

export interface Group { key: string; label: string; branch: string; students: number; invoices: number; amount: string; due_today: string; overdue: string }
export interface DayCell { date: string; students: number; invoices: number; amount: string; scheduled: string }
export interface DayGroup { key: string; label: string; students: number; amount: string }
export interface ClassRow { room: string; room_id: string; slot: string; starts_at: string; ends_at: string; branch: string; capacity: number; students: number; free: number; starting: number; ending: number; teachers: string; courses: string }
export interface Admission { student_id: string; invoice_id: string; name: string; admission_no: string; number: string | null; amount: string; due_date: string; admitted_on: string; days_since: number; overdue: boolean; promised_date: string | null }

export interface DeskCan { collect: boolean; remind: boolean; promise: boolean }
