// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Behaviour for the Payment Unlock Assignment manage page.
 *
 * @module     local_paymentunlockassign/manage
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Notification from 'core/notification';
import {getString} from 'core/str';

/**
 * Convert the custom lock date picker into a Unix timestamp when the settings form is saved.
 */
export const initLockDate = () => {
    const picker = document.getElementById('lockdate_picker');
    const hidden = document.getElementById('lockdate_unix');
    const form = picker ? picker.closest('form') : null;
    if (!form || !hidden) {
        return;
    }
    form.addEventListener('submit', () => {
        // Empty date means no custom lock date, so the lock date source is used.
        hidden.value = picker.value ? Math.floor(new Date(picker.value).getTime() / 1000) : 0;
    });
};

/**
 * Ask for confirmation before an administrator override is applied.
 */
export const initConfirm = () => {
    document.addEventListener('click', (e) => {
        const link = e.target.closest('[data-payunlock-confirm]');
        if (!link) {
            return;
        }
        e.preventDefault();
        Notification.saveCancelPromise(
            getString('override_confirm_title', 'local_paymentunlockassign'),
            link.dataset.payunlockConfirm,
            getString('override_confirm_apply', 'local_paymentunlockassign')
        ).then(() => {
            window.location.href = link.href;
            return null;
        }).catch(() => null);
    });
};
