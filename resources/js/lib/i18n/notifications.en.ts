import type { Keys } from '@/lib/i18n/registry';

/** Notifications & feedback module strings. */
const en = {
    'notif.title': 'Notifications',
    'notif.subtitle': 'Alerts from your institute, newest first.',
    'notif.open': 'Notifications',
    'notif.unread': '{n} unread',
    'notif.markAll': 'Mark all as read',
    'notif.markRead': 'Mark as read',
    'notif.dismiss': 'Remove',
    'notif.seeAll': 'See all notifications',
    'notif.settings': 'Sound and alerts',
    'notif.filters': 'Filters',
    'notif.onlyUnread': 'Unread only',
    'notif.allTypes': 'All types',
    'notif.today': 'Today',
    'notif.yesterday': 'Yesterday',
    'notif.empty': 'You are all caught up',
    'notif.emptyHint': 'New alerts appear here as they happen.',
    'notif.loadMore': 'Show more',
    'notif.loadFailed': 'Notifications could not be loaded.',
    'notif.live': 'Live',
    'notif.polling': 'Checking every 25 s',
    'notif.level.success': 'Success',
    'notif.level.error': 'Error',
    'notif.level.warning': 'Warning',
    'notif.level.info': 'Information',
    'notif.level.urgent': 'Urgent',
    'notif.settings.title': 'Sound and alerts',
    'notif.settings.subtitle': 'Choose how the app tells you what happened. Saved for your account on every device.',
    'notif.settings.sound': 'Play sounds',
    'notif.settings.soundHint': 'A short, different tone for success, error, warning, information and urgent alerts.',
    'notif.settings.volume': 'Volume',
    'notif.settings.quiet': 'Quiet mode',
    'notif.settings.quietHint': 'Only errors and urgent alerts make a sound, at half volume.',
    'notif.settings.motion': 'Reduce motion',
    'notif.settings.motionHint': 'Turn off animations and transitions.',
    'notif.settings.test': 'Test sounds',
    'notif.settings.testHint': 'Press a button to hear it. Plays even when a type is muted.',
    'notif.settings.mute': 'Mute these types',
    'notif.settings.play': 'Play {level}',
    'notif.settings.saved': 'Sound settings saved.',
    'notif.settings.locked': 'Sound is blocked until you click or tap once on the page.',
    'notif.settings.saveFailed': 'Settings could not be saved on the server. They are kept on this device.',
    'notif.toast.open': 'Open',
    'notif.net.offline': 'You are offline. Changes are not saved until the connection returns.',
    'notif.net.online': 'Back online.',
    'notif.show': 'Show',
    'notif.levelFilter': 'Kind',
} as const;

export default en;

declare module '@/lib/i18n/registry' {
    interface Messages extends Keys<typeof en> {}
}
