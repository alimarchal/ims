import '../css/app.css';
import { createInertiaApp, type ResolvedComponent } from '@inertiajs/react';
import { withProviders } from '@/components/shell/AppProviders';
import { applyTheme } from '@/lib/theme';
import '@/lib/i18n';

applyTheme();

const pages = import.meta.glob<{ default: ResolvedComponent }>('./pages/**/*.tsx');
const appName = document.querySelector('title')?.textContent?.trim() || 'IMS';

void createInertiaApp({
    // Inertia injects a <style> (progress bar): it must carry the CSP nonce of the page
    nonce: document.querySelector<HTMLMetaElement>('meta[name="csp-nonce"]')?.content || undefined,
    title: (title) => (title ? `${title} · ${appName}` : appName),
    resolve: async (name) => {
        const loader = pages[`./pages/${name}.tsx`];
        if (!loader) throw new Error(`Page not found: ${name}`);
        return (await loader()).default;
    },
    progress: { color: '#0a84ff', delay: 180, showSpinner: false },
    withApp: withProviders,
});
