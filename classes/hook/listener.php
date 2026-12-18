<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_paymentunlockassign\hook;

/**
 * Hook listener for local_paymentunlockassign.
 *
 * Enforces the payment lock on the assignment page and shows the "Reopen Assignment"
 * notice when the assignment is locked for the current student.
 *
 * Uses core\hook\output\before_footer_html_generation (Moodle 4.3+).
 *
 * @package   local_paymentunlockassign
 * @copyright 2026 LMS Labs
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class listener {
    /**
     * Bring the current student's submission lock up to date before the assignment
     * page handles the request.
     *
     * Runs straight after setup, before mod/assign/view.php saves or submits anything,
     * so a locked student who posts the submission form directly is refused by Moodle's
     * own submissions_open() check rather than only being redirected.
     *
     * @param \core\hook\after_config $hook
     */
    public static function after_config(\core\hook\after_config $hook): void {
        global $CFG, $USER;

        if (during_initial_install() || !empty($CFG->upgraderunning) || (defined('CLI_SCRIPT') && CLI_SCRIPT)) {
            return;
        }
        $script = (string)($_SERVER['SCRIPT_FILENAME'] ?? '');
        if (!preg_match('#/mod/assign/view\.php$#', $script)) {
            return;
        }
        if (!isloggedin() || isguestuser()) {
            return;
        }
        $cmid = optional_param('id', 0, PARAM_INT);
        if ($cmid <= 0) {
            return;
        }
        require_once($CFG->dirroot . '/local/paymentunlockassign/lib.php');
        \local_paymentunlockassign_sync_submission_lock($cmid, (int)$USER->id);
    }

    /**
     * Redirect locked students away from the assignment submission form.
     *
     * Called by core\hook\output\before_http_headers (Moodle 4.3+).
     * Fires before any HTTP headers are sent, so redirect() works correctly.
     *
     * BUG-LOCK-INSTANT (v1.0.13): When an admin applied a lock override the DB
     * was updated immediately but students who still had the page open could still
     * click "Add Submission". This hook redirects them on the very next request.
     *
     * FIX-PUA-HIDEPASSING (v1.1.0): Redirect is suppressed for students who have
     * a passing grade and hidepassing=1 is set for the assignment — passing students
     * should never see the payment prompt.
     *
     * @param \core\hook\output\before_http_headers $hook
     */
    public static function before_http_headers(\core\hook\output\before_http_headers $hook): void {
        global $DB, $USER, $CFG;

        require_once($CFG->dirroot . '/local/paymentunlockassign/lib.php');

        if (!isloggedin() || isguestuser()) {
            return;
        }

        // Bail out immediately if the plugin is globally disabled.
        if (!\local_paymentunlockassign_is_enabled()) {
            return;
        }

        // Only intercept mod/assign/view.php requests.
        $script = (string)($_SERVER['SCRIPT_FILENAME'] ?? '');
        if (!preg_match('#/mod/assign/view\.php$#', $script)) {
            return;
        }

        $cmid = optional_param('id', 0, PARAM_INT);
        if (!$cmid) {
            return;
        }

        $settings = $DB->get_record('local_paymentunlockassign_settings', ['assignid' => $cmid]);
        if (!$settings || !$settings->enabled) {
            return;
        }

        // Teachers / graders are never affected.
        $context = \context_module::instance($cmid);
        if (has_capability('mod/assign:grade', $context)) {
            return;
        }

        $cm = get_coursemodule_from_id('assign', $cmid);
        if (!$cm) {
            return;
        }
        $assignrecord = $DB->get_record('assign', ['id' => $cm->instance]);
        if (!$assignrecord) {
            return;
        }

        // FIX-PUA-OVERRIDES (v1.2.0): Resolve this student's effective dates, honouring
        // Moodle's override precedence: user override > group override > base assignment.
        // Previously only the base {assign} row was read, so group-override-driven
        // assignments (base dates = 0) were evaluated against zero dates — combined with
        // FIX-PUA-NODATES this permanently locked every student on such assignments.
        $dates = local_paymentunlockassign_get_effective_dates($assignrecord, $USER->id, $cm->course);

        $access   = local_paymentunlockassign_get_or_create_access($USER->id, $cmid);
        $lockdate = local_paymentunlockassign_get_lockdate($dates, $settings);
        $now      = time();
        $action   = optional_param('action', '', PARAM_ALPHA);

        // FIX-PUA-NOFREEWINDOW (v1.2.7): the free-window user-override creation that
        // used to run here on every page view has been removed. Moodle core already shows
        // "Add submission" until the cut-off date.

        // LOCKED path: only redirect on editsubmission attempts.
        if ($action !== 'editsubmission') {
            return;
        }

        // FIX-PUA-HIDEPASSING (v1.1.0): Use should_show_paywall() which also checks
        // whether the student has a passing grade (and hidepassing is enabled).
        if (!local_paymentunlockassign_should_show_paywall($access, $settings, $lockdate, $USER->id, $cmid, $now)) {
            return;
        }

        // Consistency fix (v1.2.0): before_footer only shows the Reopen button when
        // the site licence is active. Do not redirect to a payment page the student
        // cannot act on if the licensing server is currently unreachable.
        if (!local_paymentunlockassign_check_unlock()) {
            return;
        }

        $courseid = optional_param('course', 0, PARAM_INT);
        if (!$courseid && !empty($cm->course)) {
            $courseid = $cm->course;
        }
        redirect(new \moodle_url('/local/paymentunlockassign/student.php', [
            'assignid' => $cmid,
            'courseid' => $courseid,
        ]));
    }

    /**
     * Injects the "Reopen Assignment" button into the assignment view page.
     *
     * Called by core\hook\output\before_footer_html_generation.
     *
     * FIX-PUA-HIDEPASSING (v1.1.0): Button is suppressed for students who have
     * a passing grade when hidepassing=1 is set for the assignment.
     *
     * @param \core\hook\output\before_footer_html_generation $hook
     */
    public static function before_footer(\core\hook\output\before_footer_html_generation $hook): void {
        global $PAGE, $USER, $DB, $CFG, $OUTPUT;

        // Ensure plugin lib functions are available — the hook manager does not
        // auto-include lib.php before dispatching.
        require_once($CFG->dirroot . '/local/paymentunlockassign/lib.php');

        // Only run on the assignment view page.
        if ($PAGE->pagetype !== 'mod-assign-view') {
            return;
        }

        if (!isloggedin() || isguestuser()) {
            return;
        }

        // Bail out immediately if the plugin is globally disabled.
        if (!\local_paymentunlockassign_is_enabled()) {
            return;
        }

        $cm = $PAGE->cm;
        if (!$cm || $cm->modname !== 'assign') {
            return;
        }

        // Students only — teachers and graders must not see the payment notice.
        $context = \context_module::instance($cm->id);
        if (has_capability('mod/assign:grade', $context)) {
            return;
        }

        // Plugin must be enabled for this specific assignment.
        $settings = $DB->get_record('local_paymentunlockassign_settings', [
            'assignid' => $cm->id,
            'enabled'  => 1,
        ]);
        if (!$settings) {
            return;
        }

        // Load the assignment record.
        $assignrecord = $DB->get_record('assign', ['id' => $cm->instance]);
        if (!$assignrecord) {
            return;
        }

        // FIX-PUA-OVERRIDES (v1.2.0): Resolve this student's effective dates.
        $dates = local_paymentunlockassign_get_effective_dates($assignrecord, $USER->id, $cm->course);

        // Get or create the student's access record.
        $access = local_paymentunlockassign_get_or_create_access($USER->id, $cm->id);

        // Derive the effective lock date and current status.
        $lockdate = local_paymentunlockassign_get_lockdate($dates, $settings);
        $now      = time();

        // FIX-PUA-HIDEPASSING (v1.1.0): Use should_show_paywall() which checks both
        // the locked status and whether the student has a passing grade.
        if (!local_paymentunlockassign_should_show_paywall($access, $settings, $lockdate, $USER->id, $cm->id, $now)) {
            return;
        }

        // Plugin must be credit-unlocked on this site. FIX-PUA-LICENCECACHE (v1.2.7):
        // checked only when the paywall would actually be shown, and the result is
        // cached site-wide, so normal page views never wait on lms-labs.com.
        if (!local_paymentunlockassign_check_unlock()) {
            return;
        }

        // Determine next attempt number and fee.
        $nextattempt = (int)$access->currentattempt + 1;
        $fee      = ($nextattempt === 1) ? (float)$settings->attempt1fee : (float)$settings->attempt2fee;
        $currency = !empty($settings->currency) ? $settings->currency : 'AUD';

        // Check third-attempt policy.
        $blocked     = false;
        $blockedmsg = '';
        if ($nextattempt >= 3) {
            if ($settings->attempt3mode === 'blocked') {
                $blocked     = true;
                $blockedmsg = get_string('attempt3_blocked_msg', 'local_paymentunlockassign');
            } else if ($settings->attempt3mode === 'approval' && !$access->approvalgranted) {
                $blocked     = true;
                $blockedmsg = get_string('attempt3_approval_msg', 'local_paymentunlockassign');
            }
        }

        $templatedata = [
            'blocked'    => $blocked,
            'blockedmsg' => $blockedmsg,
            'studenturl' => (new \moodle_url('/local/paymentunlockassign/student.php', [
                'assignid' => $cm->id,
                'courseid' => $cm->course,
            ]))->out(false),
            'fee'        => \local_paymentunlockassign_format_fee($currency, $fee),
        ];
        $hook->add_html($OUTPUT->render_from_template('local_paymentunlockassign/assign_notice', $templatedata));
        // Moves the notice above the submission status table.
        $PAGE->requires->js_call_amd('local_paymentunlockassign/notice', 'init');
    }
}
