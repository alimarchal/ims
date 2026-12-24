import { textIn, type MessageKey } from '@/lib/i18n';
import { allItems } from '@/lib/nav';
import type { I18nLabel, NavGroup } from '@/types/core';

/** One thing a person can set up: a settings page, or a part of one (a form list, a section, a tab). */
export interface SettingsEntry {
    id: string;
    section: SettingsSection;
    label: I18nLabel;
    help: I18nLabel | null;
    href: string;
    icon: string;
    /** Name of the page it is a part of; null = a page of its own (these are the cards of the hub). */
    parent: I18nLabel | null;
    /** Everything the search looks at, both languages. */
    text: string;
}

export type SettingsSection = 'institute' | 'people' | 'fees' | 'documents' | 'communication' | 'history' | 'personal' | 'more';
export const SETTINGS_SECTIONS: SettingsSection[] = ['institute', 'people', 'fees', 'documents', 'communication', 'history', 'personal', 'more'];

/** Menu entries (config/modules) that belong on the hub, with the words people look for them by (English, Urdu, Roman Urdu). */
const PAGES: Array<[section: SettingsSection, navKey: string, keywords: string]> = [
    ['institute', 'company', 'logo name address phone ntn letterhead institute profile لوگو نام پتہ فون idara naam pata'],
    ['institute', 'branches', 'campus city code کیمپس شہر shakh kampus shehar'],
    ['institute', 'settings', 'preferences configuration ترجیحات tarjeehat umoomi'],
    ['institute', 'lists', 'dropdown drop-down select options master data values ڈراپ ڈاؤن فہرست fehrist'],
    ['people', 'users', 'staff login account password reset employee عملہ لاگ ان پاس ورڈ amla mulazim naya'],
    ['people', 'roles', 'permission access rights cashier receptionist manager اجازت اختیار ikhtiyar ijazat kirdar'],
    ['people', 'teacher-permissions', 'teacher portal marks attendance contacts استاد نمبر حاضری ustad ustaad number hazri'],
    ['fees', 'fee-types', 'late fee fine registration tuition جرمانہ فیس jurmana dakhla'],
    ['fees', 'price-list', 'rate rates price fee قیمت ریٹ qeemat'],
    ['fees', 'discounts', 'concession scheme percent off coupon رعایت ڈسکاؤنٹ کوپن riayat rayat chhoot'],
    ['fees', 'courses', 'subject syllabus کورس مضمون mazmoon'],
    ['fees', 'programs', 'diploma package ڈپلومہ'],
    ['fees', 'pace-plans', 'fast track speed duration hours رفتار دورانیہ raftar dorania ghante'],
    ['fees', 'rooms', 'lab seats capacity timing slot hour کمرہ لیب نشست وقت kamra waqt nashist'],
    ['fees', 'calendar', 'holiday vacation off day چھٹی تعطیل chutti chuti chhutti tateel'],
    ['documents', 'student-cards', 'id card design print validity logo شناختی کارڈ shanakhti talib ilm'],
    ['documents', 'cert-settings', 'certificate signature seal stamp سند دستخط مہر sanad dastakhat mohar'],
    ['communication', 'messages-settings', 'whatsapp sms email provider gateway api quiet hours واٹس ایپ ایس ایم ایس paigham'],
    ['communication', 'messages-templates', 'text wording message receipt reminder متن paigham matan raseed'],
    ['communication', 'messages-rules', 'automatic reminder overdue birthday خودکار یاد دہانی khudkar yaad dehani saalgirah'],
    ['communication', 'reminder-plan', 'fee reminder due overdue plan یاد دہانی فیس yaad dehani fees baqaya'],
    ['communication', 'online-settings', 'online registration booking website form public آن لائن رجسٹریشن بکنگ dakhla'],
    ['history', 'audit', 'log history who changed activity ریکارڈ تاریخ kis ne kiya tabdeeli tareekh'],
];

/** Parts of a page: [menu entry it belongs to, href, name, help, keywords]. */
const PARTS: Array<[navKey: string, href: string, label: MessageKey, help: MessageKey | null, keywords: string]> = [
    ['settings', '/admin/settings#regional', 'admin.settings.regional', 'admin.settings.regionalHelp', 'language urdu english timezone زبان اردو zaban waqt'],
    ['settings', '/admin/settings#calendar', 'admin.settings.calendar', 'admin.settings.calendarHelp', 'weekly holiday off sunday friday working days closed fee due date move چھٹی اتوار جمعہ بند فیس تاریخ chutti chuti chhutti hafta itwar juma fees aage'],
    ['settings', '/admin/settings#discounts', 'admin.settings.discounts', 'admin.settings.discountsHelp', 'discount concession manual maximum percent رعایت فیصد ڈسکاؤنٹ riayat rayat chhoot'],
    ['settings', '/admin/settings#finance', 'admin.settings.finance', null, 'fiscal year accounting مالی سال mali saal'],
    ['settings', '/admin/settings#security', 'admin.settings.security', 'admin.settings.securityHelp', 'two factor 2fa password expiry سیکیورٹی پاس ورڈ password hifazat'],
    ['lists', '/admin/lists?list=document_type', 'admin.lists.document_type', 'admin.lists.requiredHelp', 'document cnic domicile b-form file upload scan photo دستاویز شناختی کارڈ ڈومیسائل dastavez dastawez kaghzat shanakhti card'],
    ['lists', '/admin/lists?list=districts', 'admin.lists.districts', null, 'district city region ضلع شہر zila shehar'],
    ['lists', '/admin/lists?list=qualifications', 'admin.lists.qualifications', null, 'education degree matric تعلیم میٹرک taleem'],
    ['lists', '/admin/lists?list=phone_networks', 'admin.lists.phone_networks', null, 'jazz zong telenor ufone scom mobile sim number'],
    ['lists', '/admin/lists?list=admission_type', 'admin.lists.admission_type', null, 'orphan deserving general یتیم مستحق dakhla yateem mustahiq'],
    ['lists', '/admin/lists?list=computer_knowledge', 'admin.lists.computer_knowledge', null, 'skill beginner expert computer ki maloomat'],
    ['lists', '/admin/lists?list=referral_source', 'admin.lists.referral_source', null, 'how did you hear marketing facebook banner اشتہار ishtihar kahan se suna'],
    ['lists', '/admin/lists?list=certification_required', 'admin.lists.certification_required', null, 'tevta navttc'],
    ['lists', '/admin/lists?list=concession_reason', 'admin.lists.concession_reason', null, 'discount reason merit sibling رعایت ڈسکاؤنٹ riayat wajah'],
    ['lists', '/admin/lists?list=student_statuses', 'admin.lists.student_statuses', null, 'active frozen dropped inactive colour منجمد فعال talib ilm haalat'],
    ['lists', '/admin/lists?list=blood_groups', 'admin.lists.blood_groups', null, 'blood خون khoon'],
    ['cert-settings', '/certificates/settings?tab=branding', 'cert.set.branding', null, 'logo signature seal لوگو دستخط مہر dastakhat mohar'],
    ['cert-settings', '/certificates/settings?tab=print', 'cert.set.print', null, 'paper margin a4 language پرنٹ chhapai kaghaz'],
    ['cert-settings', '/certificates/settings?tab=rules', 'cert.set.rules', null, 'fee clearance pass marks attendance شرط shart baqaya'],
    ['cert-settings', '/certificates/settings?tab=verify', 'cert.set.verify', null, 'qr verification public تصدیق tasdeeq'],
    ['cert-settings', '/certificates/settings?tab=grading', 'cert.grade.tab', null, 'grade gpa marks letter گریڈ number darja'],
];

/** The signed-in person's own settings: no permission needed. */
const PERSONAL: Array<[href: string, icon: string, label: MessageKey, keywords: string]> = [
    ['/settings/profile', 'users', 'access.settings.profile', 'my name email photo میرا نام mera naam tasveer'],
    ['/settings/password', 'roles', 'access.settings.password', 'change my password پاس ورڈ badlen'],
    ['/settings/two-factor', 'verify', 'access.settings.twoFactor', '2fa authenticator security'],
    ['/settings/appearance', 'config', 'access.settings.appearance', 'dark light theme font language ڈارک zaban andhera rang'],
    ['/settings/notifications', 'notifications', 'access.settings.notifications', 'sound alert bell volume آواز الرٹ awaz ghanti'],
];

const both = (key: MessageKey): I18nLabel => ({ en: textIn(key, 'en') ?? key, ur: textIn(key, 'ur') ?? textIn(key, 'en') ?? key });
const words = (l: I18nLabel | null) => (l ? `${l.en} ${l.ur}` : '');
const itemHelp = (key: string): I18nLabel | null => {
    const k = `admin.hub.item.${key}` as MessageKey;
    return textIn(k, 'en') ? both(k) : null;
};

/** Lower case, without accents and Arabic vowel marks; Arabic/Urdu look-alike letters are made equal. */
export const normalizeSearch = (s: string): string =>
    s.toLocaleLowerCase().normalize('NFKD').replace(/\p{M}/gu, '').replace(/[يى]/g, 'ی').replace(/ك/g, 'ک').replace(/[ہة]/g, 'ه').replace(/\s+/g, ' ').trim();

/** Everything the user may set up, built from the user's own menu (already filtered by permission on the server). */
export function settingsEntries(nav: ReadonlyArray<NavGroup>): SettingsEntry[] {
    const items = new Map(allItems(nav).map((i) => [i.key, i]));
    const out: SettingsEntry[] = [];
    const add = (e: Omit<SettingsEntry, 'text'>, keywords: string) => out.push({ ...e, text: normalizeSearch(`${words(e.label)} ${words(e.help)} ${words(e.parent)} ${keywords}`) });
    const sectionOf = new Map(PAGES.map(([section, key]) => [key, section]));

    for (const [section, key, keywords] of PAGES) {
        const i = items.get(key);
        if (i) add({ id: key, section, label: i.label, help: itemHelp(key), href: i.href, icon: i.icon, parent: null }, keywords);
    }
    for (const i of nav.find((g) => g.key === 'settings')?.items ?? []) {
        if (!sectionOf.has(i.key) && i.key !== 'settings-hub') add({ id: i.key, section: 'more', label: i.label, help: itemHelp(i.key), href: i.href, icon: i.icon, parent: null }, '');
    }
    for (const [key, href, label, help, keywords] of PARTS) {
        const i = items.get(key);
        if (i) add({ id: href, section: sectionOf.get(key) ?? 'more', label: both(label), help: help ? both(help) : null, href, icon: i.icon, parent: i.label }, keywords);
    }
    for (const [href, icon, label, keywords] of PERSONAL) add({ id: href, section: 'personal', label: both(label), help: null, href, icon, parent: null }, keywords);

    return out;
}

/** The words of a search; "fees" also finds "fee". */
export const searchTerms = (query: string): string[] => normalizeSearch(query).split(' ').filter(Boolean).map((w) => (w.length > 3 ? w.replace(/s$/, '') : w));

/** Every word must occur; hits in the name come first. */
export function searchSettings(entries: ReadonlyArray<SettingsEntry>, query: string): SettingsEntry[] {
    const terms = searchTerms(query);
    if (terms.length === 0) return [];
    const rank = (e: SettingsEntry) => {
        const name = normalizeSearch(words(e.label));
        return terms.every((w) => name.includes(w)) ? 0 : 1;
    };
    return entries.filter((e) => terms.every((w) => e.text.includes(w))).sort((a, b) => rank(a) - rank(b));
}
