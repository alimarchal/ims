import {
    Award, BadgeCheck, BarChart3, Bell, BookOpen, Building2, Calendar, CalendarClock, CircleDollarSign, ClipboardList, Cog, CreditCard,
    FileText, FolderKanban, GraduationCap, HandCoins, Home, Inbox, Landmark, LayoutDashboard, Layers, LibraryBig, ListChecks, Mail,
    MessageSquare, Percent, Printer, Receipt, School, Settings, ShieldCheck, Tags, UserCog, UserPlus, Users, Wallet,
    BellRing, Building, CalendarCheck, FileClock, FileStack, NotebookPen, RefreshCcw, ScrollText, UserX,
    ListOrdered, SlidersHorizontal, type LucideIcon,
} from 'lucide-react';

/**
 * Nav icons: the server sends a key (`nav[].items[].icon`), the bundle maps it to a lucide component. Add keys here (never load icons
 * from a URL). Unknown keys fall back to a neutral icon.
 */
export const ICONS: Record<string, LucideIcon> = {
    dashboard: LayoutDashboard,
    home: Home,
    students: Users,
    admission: UserPlus,
    enrollments: ClipboardList,
    courses: BookOpen,
    programs: LibraryBig,
    academics: GraduationCap,
    schedule: CalendarClock,
    calendar: Calendar,
    rooms: School,
    fees: CircleDollarSign,
    fee_rates: Tags,
    discounts: Percent,
    invoices: FileText,
    payments: Wallet,
    receipts: Receipt,
    refunds: HandCoins,
    accounts: Landmark,
    books: Layers,
    reports: BarChart3,
    certificates: Award,
    verify: BadgeCheck,
    messages: MessageSquare,
    mail: Mail,
    inbox: Inbox,
    notifications: Bell,
    tasks: ListChecks,
    print: Printer,
    branches: Building2,
    users: UserCog,
    roles: ShieldCheck,
    settings: Settings,
    config: Cog,
    billing: CreditCard,
    projects: FolderKanban,
    institute: Building,
    audit: FileClock,
    attendance: CalendarCheck,
    marks: NotebookPen,
    templates: FileStack,
    reminders: BellRing,
    defaulters: UserX,
    revisions: RefreshCcw,
    ledger: ScrollText,
    lists: ListOrdered,
    hub: SlidersHorizontal,
};

export function iconFor(key: string | null | undefined): LucideIcon {
    return (key && ICONS[key]) || FolderKanban;
}
