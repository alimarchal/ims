export type Money = string;

export interface MonthPoint { month: string; due: Money; paid_on_due: Money; collected: Money }
export interface Bucket { key: string; amount: Money; n: number }
export interface MethodRow { method: string; amount: Money; n: number }
export interface Ranked { id: string; name: string; name_ur: string; n: number }
export interface DueRow { id: string; number: string; student_id: string; admission_no: string; student: string; balance: Money; due_date: string; days: number; phone: string | null }
export interface ClassRow { course_id: string; course: string; course_ur: string; room: string | null; slot: string | null; starts_at: string | null; ends_at: string | null; students: number; sample: string[] }
export interface UpcomingRow { student_id: string; student: string; course: string; course_ur: string; starts_on: string; slot: string | null }
export interface BranchRow { id: string; name: string; code: string; active: number; admitted: number; due: Money; collected: Money; overdue: Money }

export interface DashboardData {
    kind: 'owner' | 'manager' | 'accountant' | 'reception' | 'teacher';
    generated_at: string;
    today: string;
    branch_id: string | null;
    kpis: Record<string, number | string>;
    students?: {
        status: Record<string, number>;
        status_labels: Record<string, { en: string; ur: string }>;
        gender: Record<string, number>;
        branch: { id: string; name: string; code: string; n: number }[];
        district: { id: string; name: string; name_ur: string; n: number }[];
        age: Record<string, number>;
    };
    admissions?: { today: number; months: { month: string; n: number }[]; days: { date: string; n: number }[] };
    fees?: { months: MonthPoint[] };
    ageing?: Bucket[];
    today_by_method?: MethodRow[];
    month_by_method?: MethodRow[];
    year_by_method?: MethodRow[];
    top_programs?: Ranked[];
    top_courses?: Ranked[];
    new_returning?: { new_year: number; returning_year: number; new_month: number; returning_month: number };
    occupancy?: { slots: { id: string; label: string }[]; rooms: { id: string; name: string; branch: string; capacity: number; cells: Record<string, number> }[] };
    upcoming?: { total: number; items: UpcomingRow[] };
    branches?: BranchRow[];
    defaulters?: DueRow[];
    dues?: DueRow[];
    starting_today?: ClassRow[];
    classes?: ClassRow[];
}
