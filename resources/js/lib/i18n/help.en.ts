import type { Keys } from '@/lib/i18n/registry';

/** Help dialog: the frame only, its texts come from docs/guides (scripts/guide/build_help.py). */
const en = {
    'help.open': 'Help for this page',
    'help.title': 'Help',
    'help.menu': 'Help and manual',
    'help.search': 'Search the help',
    'help.topics': 'All topics',
    'help.none': 'Nothing found. Try another word.',
    'help.previous': 'Previous',
    'help.next': 'Next',
    'help.manual': 'Full manual (PDF)',
    'help.page': 'Open this page',
    'help.failed': 'The help could not be loaded.',
};

export default en;

declare module '@/lib/i18n/registry' {
    // eslint-disable-next-line @typescript-eslint/no-empty-object-type
    interface Messages extends Keys<typeof en> {}
}
