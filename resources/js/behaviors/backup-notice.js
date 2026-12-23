const DISMISSED = 'backup-notice-dismissed';

/**
 * The note about days without a backup: once dismissed on this device, it
 * stays away until another day is missed.
 */
export function initBackupNotice() {
    const notice = document.querySelector('[data-backup-notice]');

    if (!notice) {
        return;
    }

    const lastMissed = notice.dataset.backupNotice;

    try {
        notice.hidden = (localStorage.getItem(DISMISSED) ?? '') >= lastMissed;
    } catch {
        notice.hidden = false; // Private browsing: it simply shows every time.
    }

    notice.querySelector('[data-backup-notice-dismiss]').addEventListener('click', () => {
        notice.hidden = true;

        try {
            localStorage.setItem(DISMISSED, lastMissed);
        } catch {
            // Shows again next time.
        }
    });
}
