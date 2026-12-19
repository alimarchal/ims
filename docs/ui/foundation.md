# IMS UI foundation

React 19 + Inertia 3 + TypeScript + Tailwind 4 + Vite 8. Everything ships in the bundle: **no CDN, no remote fonts, no remote icons** (offline first).
Live showcase: `/ui-kit` (local environment only, `routes/public/ui.php`). Screenshots: `docs/screenshots/ui/`.

## 1. Rules for module authors

1. **One primary action per screen.** It goes in the page header (`<AppLayout actions>`), never inside the list toolbar.
2. **Little information per screen.** Use a wizard (3-6 steps) or progressive disclosure (Tabs, "More details" sections, Sheets) rather than long forms.
3. **Filters are hidden.** Only the quick search shows. Every other filter goes behind "Filters" (count badge), and applied filters show as removable chips. `DataList` does this for you.
4. **Errors, confirmations, validation problems and business-rule refusals go in modals** (`useDialog`). Success goes in a toast (`useToast`). Never use `alert()` or `confirm()`.
5. **Translate every string** with `t('module.key')` and write logical utilities only: `ms-/me-/ps-/pe-/start-/end-/text-start/border-s`. Never use `ml-/mr-/pl-/pr-/left-/right-/text-left`. Mirror directional icons with `rtl:rotate-180`.
6. **Use tokens, not raw colours:** `bg-surface text-ink border-line` (see §2). Dark mode then works for free.
7. **No remote URLs anywhere.** `npm run check:offline` fails the build check on any http(s) host in `public/build` or in a loading attribute of a blade view.
8. **Touch targets are 44px or larger on phones** (controls are `h-11`, then `lg:h-9`). Do not shrink them.

## 2. Design tokens (`resources/css/app.css`)

CSS variables (light on `:root`, dark on `.dark`) are exposed as Tailwind colours through `@theme inline`:

| Token | Use |
|---|---|
| `bg-bg` / `bg-surface` / `bg-surface-2` / `bg-surface-3` | page background / cards / inset areas / deeper inset |
| `text-ink` / `text-ink-2` / `text-ink-3` | primary / secondary / tertiary text |
| `border-line` / `border-line-strong` | hairline borders |
| `bg-hover` / `bg-active` | hover / pressed fills, neutral chips |
| `accent` / `accent-solid` / `accent-soft` | links and text / filled buttons / tinted backgrounds |
| `success`, `warning`, `danger`, `info` (+ `-solid`, `-soft`) | status colours |
| `shadow-[var(--shadow-xs..lg)]`, `--ring` | layered soft shadows and the focus ring |
| radii `rounded-[8/12/16/20px]` | controls 11-12px, cards 16px, dialogs 20px, sheets 22px |
| `font-sans` (Inter Variable), `font-urdu` (Noto Nastaliq Urdu) | both bundled via `@fontsource` |
| `--ease-spring` | the short spring easing used by `anim-*` |

Utility classes:
- `.glass` and `.glass-scrim` give the frosted panel and the dimmed, blurred backdrop, with a solid fallback when `backdrop-filter` is unsupported.
- `anim-fade`, `anim-pop`, `anim-dialog`, `anim-sheet`, `anim-slide` and `anim-drawer` are all disabled under `prefers-reduced-motion`.
- `.skeleton` is the shimmer placeholder. `.ltr-iso` isolates numbers or codes inside Urdu text.
- Print classes: `.no-print`, `.print-only`, and the `print-receipt` / `print-bw` modes.

Type scale: body 15px (14px from `lg`), large title 26/30px bold, section title 17-19px semibold, caption 12-13px. `html` grows to 17px at ≥2200px for 4K screens.

Theme is stored in localStorage `ims.theme` (`light|dark|system`). It is applied before first paint by an inline nonce'd script in `app.blade.php`. Use `useTheme()` for `{preference, resolved, set, toggle}`.

## 3. Shell

`layouts/AppLayout.tsx` props:

| Prop | Purpose |
|---|---|
| `title` | page title |
| `subtitle` | line under the title |
| `actions` | primary/secondary page buttons |
| `crumbs` | `[{label, href?}]` |
| `backHref` | iOS-style back chevron |
| `wide` / `narrow` | page width |

How the shell adapts by width:

The shell follows the Laravel React starter kit's sidebar layout (AppShell / AppSidebar / AppSidebarHeader / NavMain / NavUser), on our UI kit:

| Width | Navigation |
|---|---|
| ≥1024 px | sidebar 256px, collapsible to a 64px icon rail (Ctrl/⌘+B or the header trigger; remembered in `ims.sidebar`) |
| 768-1023 px | icon rail; expanding floats over the page |
| <768 px | brand header, **bottom tab bar** (the 4 most used screens + "More" = menu sheet) |

* Sidebar header: institute logo + name with the current branch (it is the branch switcher when the user has several branches).
* Main nav: at most 7 collapsible groups from the server (`overview, students, academics, fees, accounts, messages, settings`), a group only appears
  when the user holds a permission inside it; open state remembered (`ims.nav.open`); collapsed rail = one icon per group with a flyout.
* Sidebar footer: account menu (theme, language, digits, Profile / Password & security / Appearance, keyboard shortcuts, sign out).
* Content: an inset card with a sticky header (trigger, breadcrumbs from `crumbs` or derived from the menu, search / command palette, optional
  `headerActions`, language, theme, notifications), then the page title, `subtitle` and `actions`.
* "My settings": `layouts/settings/SettingsLayout.tsx` (Profile, Password, Two-factor, Appearance, Notifications under `/settings/*`).

`layouts/GuestLayout.tsx` picks one of the starter kit's three auth layouts (`layouts/auth/AuthLayouts.tsx`): `variant="split"` (login),
`"card"` (default: forgot / reset password), `"simple"` (two-factor challenge).

Nav comes from the shared `nav` prop and is filtered by `permission`. Icons are resolved by key in `lib/icons.ts`; add new lucide icons there.

### Shared props (`types/core`)
```ts
auth:   { user: { uuid, name, email, locale, is_platform } | null, permissions: string[], roles: string[] }
company:{ name, short_name, logo_url } | null
branch: { current: {id,name,code} | null, accessible: {id,name,code}[], can_view_all: boolean }
nav:    { key, label:{en,ur}, items: { key, label:{en,ur}, href, icon, permission, badge }[] }[]
flash:  { success, error, rule: { reason, message } | null }
locale, csp_nonce, app: { name, version, offline }
```
Read them with `useShared()`. Flash messages are bridged automatically: `success` becomes a toast, `error` an error modal, and `rule` a rule modal.
Gate UI with `usePermission()` → `can('students.create')`, `canAny([...])`, or with `<Can permission="...">`. This is UI only; the server still authorises.

## 4. Components

Import from `@/components/ui`, `@/components/form`, `@/components/datalist` and `@/components/print`.

**Actions:**
- `Button` takes `variant` (`primary|secondary|tinted|ghost|danger|danger-ghost`), `size` (`sm|md|lg`), `loading`, `icon` and `iconEnd`.
- `LinkButton` (Inertia link with the same look) and `buttonClass()`.
- `IconButton` (`label` is required for a11y; optional `badge`).

**Containers:**
- `Card`, `CardHeader`, `DescriptionList`, `Stat` (KPI tile, `tone`, `delta`), `EmptyState`, `Skeleton`.
- `Tabs` (`underline|pill`, arrow keys), `Stepper`, `Wizard`, `Pagination`.

**Overlays (frosted):**
- `Modal` / `Dialog` take `placement` (`center|end|start|bottom`), `size` (`sm..xl`), `icon`, `centered`, `footer` and `dismissible`. A centred modal becomes a **bottom sheet on phones**. They trap focus and make the background inert.
- `Sheet` is a side panel. `Popover` comes with `MenuItem`, `MenuLabel` and `MenuSeparator`. `Tooltip` is CSS only.
- `PdfPreview` shows a PDF in an iframe modal.

**Feedback:**
- `useToast()` provides `success`, `info`, `warning`, `error` (background failures only), `promise` and `dismiss`.
- `useDialog()` provides:
  - `confirm({title, description, confirmLabel, danger, reason: {required}})` → `{confirmed: false} | {confirmed: true, reason}`
  - `alert`
  - `error(err)` (accepts an `HttpError`)
  - `rule({reason, message})`
- `useConfirm()` is a shortcut; `<ConfirmDialog>` is the declarative form.

**Form controls (all inside `Field`):**
- `Field` takes `label`, `hint`, `error`, `required`, `optional` and `htmlFor`.
- Basic inputs: `Input` (leading/trailing), `Select`, `Textarea`, `Checkbox`, `Switch`, `RadioGroup` (`list|cards`), `SegmentedControl`.
- Typed inputs:
  - `DateInput` / `DatePicker` (native date, value `yyyy-mm-dd`, shows dd-MMM-yyyy hint) and `TimeInput`.
  - `MoneyInput` (PKR, grouping, `decimals 0|2`).
  - `PhoneInput` (`kind` mobile|landline|any, `international`): shows `0300-1234567` / `051-1234567` while typing, accepts pasted `+92 …`, `0092…`, Urdu digits, emits E.164 and `{valid, mobile, network}`. Shortcuts `MobileInput`, `LandlineInput`.
  - `CnicInput` (`bForm` for children): `12345-1234567-1`, emits 13 digits, flags incomplete / placeholder numbers on blur. `PostalCodeInput` (5 digits).
  - `EmailInput` (e-mail keyboard, lower-case, checked on blur), `PercentInput` (0-100, `%`), `CodeInput` (roll / receipt / voucher numbers, upper-case, `numeric`).
  - Masks keep the caret in place (`useMaskCaret`), use `inputMode` for the phone keypad and are always `dir="ltr"`, also on Urdu pages.
  - Server side, use the same formats: `App\Rules\{PakistaniMobile, PakistaniPhone, Cnic}`, rule sets in `App\Support\Validation\Fields`, and `Normalize` / the `NormalizesInput` request trait to store canonical values (E.164, 13-digit CNIC, lower-case e-mail). Field errors show inline and one "please correct the highlighted fields" toast.
- Pickers:
  - `Combobox` (static or `loader`, keyboard) and `AsyncSelect` (`endpointLoader('/api/..')`).
  - `MultiSelect` (chips).
- Uploads: `FileDrop` and `CameraCapture` (getUserMedia → preview/retake → ~800px JPEG; falls back to file upload).
- Layout: `FormSection`, `FullRow`, `FormActions` (sticky on phones).

**Identity:** `Badge`, `StatusPill status="active|overdue|..."` (translated through `status.*`), `Avatar` (initials colour hash or photo).

**Print:**
- `PrintButton` offers A4, black-and-white, receipt and extra items.
- `printPage({mode:'a4'|'receipt', bw, scoped, title})`.
- `PrintHeader` shows the company and branch on printouts.

## 5. Patterns

### List page (server-driven)
```tsx
export default function StudentsIndex({ students }: { students: Paginated<Student> }) {
  const { t } = useT();
  const list = useInertiaList({ only: ['students'], defaults: { sort: '-admitted_on' } });
  return (
    <AppLayout title={t('students.title')} actions={<Can permission="students.create"><LinkButton href="/students/create" variant="primary">{t('students.new')}</LinkButton></Can>}>
      <DataList id="students" title={t('students.title')} list={list}
        rows={students.data} meta={students.meta} rowKey={(s) => s.uuid} rowHref={(s) => `/students/${s.uuid}`}
        searchKey="q" filters={[{ key: 'status', label: t('students.status'), type: 'multiselect', options: [...] },
                                { key: 'admitted', label: t('students.admitted'), type: 'dateRange', fromKey: 'admitted_from', toKey: 'admitted_to' }]}
        columns={[{ key: 'name', header: t('students.name'), cell: (s) => s.name, sortKey: 'name', card: 'title' },
                  { key: 'status', header: t('common.status'), cell: (s) => <StatusPill status={s.status} />, card: 'badge' },
                  { key: 'balance', header: t('fees.balance'), cell: (s) => formatMoney(s.balance), align: 'end' },
                  { key: 'notes', header: t('students.notes'), cell: (s) => s.notes, wrap: true, show: 'xl' }]}
        rowActions={(s) => [{ key: 'edit', label: t('common.edit'), href: `/students/${s.uuid}/edit` }]} />
    </AppLayout>
  );
}
```
The URL holds the query in Spatie format (`?filter[status]=active,frozen&sort=-admitted_on&page=2&per_page=25`). The controller uses `QueryBuilder::for(...)->allowedFilters(...)->allowedSorts(...)->paginate()->withQueryString()`.

Table cells stay on one line by default and the table scrolls sideways; set `wrap: true` for long text. On phones, rows render as cards (`card: title|subtitle|badge|meta|hidden`). For JSON endpoints (no Inertia page) use `useFetchList(fetcher)`.

### Form page
Use Inertia `useForm` for page-to-page forms (errors arrive as props). Use `useApiForm` for JSON endpoints (modals, wizards):
```tsx
const form = useApiForm({ name: '', mobile: '' });
await form.submit('post', '/api/students');   // 422 -> form.errors + focus first field; RuleViolation -> rule modal; 5xx -> error modal
<Field label={t('students.name')} error={form.errors.name} required><Input value={form.data.name} onChange={(e) => form.set('name', e.target.value)} /></Field>
```
Group fields with `FormSection` (title, description, 2-column grid on md+) and end with `<FormActions>`. Show success as a toast.

### Wizard
```tsx
<Wizard steps={[{ key: 'person', title: t('adm.person'), render: () => <PersonStep/>, validate: () => checkPerson() }, ...]}
        onFinish={save} finishLabel={t('adm.save')} busy={saving} />
```
Use 3-6 steps with one decision per step. `validate` may be async (server check); show problems with `dialog.error` or field errors.

### Modal / confirmation
```tsx
const dialog = useDialog();
const r = await dialog.confirm({ title: t('fees.void'), description: t('fees.voidBody'), danger: true, reason: { required: true } });
if (r.confirmed) router.post(`/receipts/${id}/void`, { reason: r.reason });
```
Business-rule refusals from the server (`RuleViolation` → 422 `{message, reason}` or `flash.rule`) open the rule modal automatically.

## 6. i18n (English + Urdu, RTL)

- Each module owns `resources/js/lib/i18n/<module>.en.ts` and `<module>.ur.ts`. They are auto-merged via `import.meta.glob`. Keys are prefixed with the module (`students.*`). The foundation keys live in `ui.*` files (`common.*`, `list.*`, `filters.*` …).
- English file pattern:
  ```ts
  const en = { 'students.title': 'Students' } as const;
  export default en;
  declare module '@/lib/i18n/registry' { interface Messages extends Keys<typeof en> {} }
  ```
- Urdu file pattern: `const ur: Dict<typeof en> = {...}`. A missing or extra key is a type error.
- `const { t, pick, locale, dir, isRtl, numerals, setLocale } = useT()`:
  - `t('key', { n: 3 })` interpolates `{n}`.
  - `pick({en, ur})` chooses a server label.
- Locale is stored in localStorage `ims.locale`, sets `<html lang dir>`, and is persisted with `POST /locale`. The Urdu font (Nastaliq) and taller line heights apply automatically under `html[lang=ur]`.
- Numbers and codes in Urdu text: wrap them with `.ltr-iso`. The optional Urdu digits setting (`setNumerals('urdu')`) is used by the `format.ts` helpers.

## 7. Formatting (`lib/format.ts`)

| Helper | Output |
|---|---|
| `formatMoney(12500)` | `Rs 12,500` |
| `formatDate('2026-12-19')` | `19-Dec-2026` (Urdu month names in Urdu) |
| `relativeTime` | relative time text |
| `formatPhone('+923001234567')` | `0300-1234567` |
| `formatCnic` | formatted CNIC |
| `formatNumber` | grouped number |
| `initials` | name initials |
| `toUrduDigits` / `digits` | Urdu digits |

## 8. HTTP and errors

`lib/http.ts` exports `api.get/post/...`, which sends JSON with XSRF and throws `HttpError {status, reason, errors, isRule}`.

| Situation | Handling |
|---|---|
| Inertia 403/404/429/5xx | frosted error overlay |
| network failure | "offline" overlay |
| 419 | "session expired" modal |
| render crash | `ErrorBoundary` shows `ErrorView` |

Full-page errors render `pages/Errors/Error.tsx` (`{status, message}`).

## 9. Offline and verification

- `npm run typecheck` runs `tsc --noEmit`.
- `npm run build`.
- `npm run check:offline` scans the built assets and blade views for remote hosts.
- `npm run ui:screenshots` runs Playwright over `/ui-kit` at 360/768/1024/1440 in light, dark and Urdu, plus the overlays and error pages. It fails on remote requests, console errors or horizontal overflow. Set `CHROME_PATH` if the bundled Chromium is missing and `BASE_URL` to test a running server.
