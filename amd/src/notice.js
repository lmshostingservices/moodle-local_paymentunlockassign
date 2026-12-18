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
 * Moves the payment unlock notice above the assignment's submission status.
 *
 * @module     local_paymentunlockassign/notice
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const ANCHORS = [
    '.submissionstatustable',
    '.grading-summary-container',
    '[data-region="assignment-submission-status"]',
    '#assign-intro',
    '#region-main .box',
];

/**
 * Place the notice rendered in the page footer before the submission status.
 */
export const init = () => {
    const notice = document.querySelector('.payunlock-assign-notice');
    if (!notice) {
        return;
    }
    const anchor = ANCHORS.map((selector) => document.querySelector(selector)).find((element) => element);
    if (anchor) {
        anchor.parentNode.insertBefore(notice, anchor);
        return;
    }
    const main = document.getElementById('region-main');
    if (main) {
        main.insertBefore(notice, main.firstChild);
    }
};
