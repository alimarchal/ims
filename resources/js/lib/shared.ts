import { createContext, createElement, useContext, type ReactNode } from 'react';
import { usePage } from '@inertiajs/react';
import type { SharedProps } from '@/types/core';

/**
 * Mock shared props: used ONLY when the backend has not published them yet (UiKit page, early development).
 * Real pages always receive them from HandleInertiaRequests.
 */
export const MOCK_SHARED: SharedProps = {
    auth: {
        user: { uuid: '00000000-0000-7000-8000-000000000001', name: 'Ayesha Khan', email: 'reception@example.test', locale: 'en', is_platform: false },
        permissions: ['students.view', 'students.create', 'fees.view', 'payments.create', 'certificates.view', 'reports.view', 'settings.view'],
        roles: ['receptionist'],
    },
    company: { name: 'Moon Creations School of IT', short_name: 'MCSIT', logo_url: null },
    branch: {
        current: { id: 'b1', name: 'Main Campus', code: 'MZD' },
        accessible: [
            { id: 'b1', name: 'Main Campus', code: 'MZD' },
            { id: 'b2', name: 'City Branch', code: 'CTY' },
        ],
        can_view_all: true,
    },
    nav: [
        { key: 'overview', label: { en: 'Overview', ur: 'جائزہ' }, items: [{ key: 'dashboard', label: { en: 'Dashboard', ur: 'ڈیش بورڈ' }, href: '/dashboard', icon: 'dashboard', permission: null, badge: null }] },
        {
            key: 'front_desk',
            label: { en: 'Front desk', ur: 'استقبالیہ' },
            items: [
                { key: 'students', label: { en: 'Students', ur: 'طلبہ' }, href: '/students', icon: 'students', permission: 'students.view', badge: null },
                { key: 'admission', label: { en: 'New admission', ur: 'نیا داخلہ' }, href: '/admissions/new', icon: 'admission', permission: 'students.create', badge: null },
                { key: 'payments', label: { en: 'Receive fee', ur: 'فیس وصولی' }, href: '/payments/new', icon: 'payments', permission: 'payments.create', badge: 3 },
            ],
        },
        {
            key: 'academics',
            label: { en: 'Academics', ur: 'تعلیمی' },
            items: [
                { key: 'courses', label: { en: 'Courses', ur: 'کورسز' }, href: '/courses', icon: 'courses', permission: null, badge: null },
                { key: 'schedule', label: { en: 'Schedule', ur: 'شیڈول' }, href: '/schedule', icon: 'schedule', permission: null, badge: null },
                { key: 'certificates', label: { en: 'Certificates', ur: 'اسناد' }, href: '/certificates', icon: 'certificates', permission: 'certificates.view', badge: null },
            ],
        },
        {
            key: 'money',
            label: { en: 'Money', ur: 'مالیات' },
            items: [
                { key: 'invoices', label: { en: 'Invoices', ur: 'انوائسز' }, href: '/invoices', icon: 'invoices', permission: 'fees.view', badge: null },
                { key: 'fee_rates', label: { en: 'Fee rates', ur: 'فیس ریٹس' }, href: '/fees/rates', icon: 'fee_rates', permission: 'fees.view', badge: null },
                { key: 'reports', label: { en: 'Reports', ur: 'رپورٹس' }, href: '/reports', icon: 'reports', permission: 'reports.view', badge: null },
            ],
        },
        { key: 'settings', label: { en: 'Settings', ur: 'ترتیبات' }, items: [{ key: 'settings', label: { en: 'Settings', ur: 'ترتیبات' }, href: '/settings', icon: 'settings', permission: 'settings.view', badge: null }] },
    ],
    flash: { success: null, error: null, rule: null },
    locale: 'en',
    csp_nonce: null,
    app: { name: 'IMS', version: '2.0.0-dev', offline: true },
    errors: {},
};

const Override = createContext<SharedProps | null>(null);

/** Force mock shared props for a subtree (UiKit page viewed without signing in). Never use on real pages. */
export function MockShared({ enabled, children }: { enabled: boolean; children: ReactNode }) {
    const props = usePage<SharedProps>().props as Partial<SharedProps>;
    const value = enabled ? ({ ...MOCK_SHARED, locale: props.locale ?? 'en', flash: props.flash ?? MOCK_SHARED.flash } as SharedProps) : null;
    return createElement(Override.Provider, { value }, children);
}

/** Shared props with the mock fallback (only when `auth` is missing, i.e. the backend did not share anything). */
export function useShared(): SharedProps {
    const override = useContext(Override);
    const props = usePage<SharedProps>().props as Partial<SharedProps>;
    if (override) return override;
    if (props.auth === undefined || props.nav === undefined) return { ...MOCK_SHARED, ...props, auth: props.auth ?? MOCK_SHARED.auth, nav: props.nav ?? MOCK_SHARED.nav, branch: props.branch ?? MOCK_SHARED.branch, app: props.app ?? MOCK_SHARED.app, flash: props.flash ?? MOCK_SHARED.flash, company: props.company ?? MOCK_SHARED.company } as SharedProps;
    return props as SharedProps;
}
