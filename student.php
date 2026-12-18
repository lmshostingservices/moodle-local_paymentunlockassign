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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * local_paymentunlockassign file.
 *
 * @package    local_paymentunlockassign
 * @copyright  2026 LMS-Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

require_login();

$assignid = required_param('assignid', PARAM_INT); // Course module id.
$courseid = optional_param('courseid', 0, PARAM_INT);
$payment  = optional_param('payment', '', PARAM_ALPHA);
$action   = optional_param('action', '', PARAM_ALPHA);

// Verify plugin is globally enabled.
if (!local_paymentunlockassign_is_enabled()) {
    // Redirect silently to the assignment page — globally disabled means no payment UI.
    redirect(
        new moodle_url('/mod/assign/view.php', ['id' => $assignid]),
        get_string('plugin_globally_disabled', 'local_paymentunlockassign'),
        null,
        \core\output\notification::NOTIFY_INFO
    );
}

// Verify plugin is unlocked.
if (!local_paymentunlockassign_check_unlock()) {
    $PAGE->set_context(context_system::instance());
    $PAGE->set_title(get_string('pluginname', 'local_paymentunlockassign'));
    echo $OUTPUT->header();
    echo $OUTPUT->notification(get_string('plugin_not_unlocked', 'local_paymentunlockassign'), 'error');
    echo $OUTPUT->footer();
    die;
}

// Get course module and assignment.
$cm = get_coursemodule_from_id('assign', $assignid, 0, false, MUST_EXIST);
$course = get_course($cm->course);

require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/assign:submit', $context);

$assignrecord = $DB->get_record('assign', ['id' => $cm->instance], '*', MUST_EXIST);

// Get plugin settings for this assignment.
$settings = $DB->get_record('local_paymentunlockassign_settings', ['assignid' => $assignid]);

// Redirect if plugin not enabled for this assignment.
if (!$settings || !$settings->enabled) {
    redirect(
        new moodle_url('/mod/assign/view.php', ['id' => $assignid]),
        get_string('not_configured', 'local_paymentunlockassign'),
        null,
        \core\output\notification::NOTIFY_WARNING
    );
}

// Get or create student access record.
$access = local_paymentunlockassign_get_or_create_access($USER->id, $assignid);

// FIX-PUA-OVERRIDES (v1.2.1): Resolve this student's effective dates, honouring
// Moodle's override precedence: user override > group override > base assignment.
// student.php was missed in v1.2.0. Without this, a student on a group-override
// assignment who lands on the payment page would be evaluated against the base dates
// (zero on BSBLDR811-style assignments), derive 'locked', and be stuck in a payment
// loop even though the hooks correctly saw them as 'available'.
$dates    = local_paymentunlockassign_get_effective_dates($assignrecord, $USER->id, $cm->course);
$lockdate = local_paymentunlockassign_get_lockdate($dates, $settings);
$now      = time();
$status   = local_paymentunlockassign_derive_status($access, $lockdate, $now);
// FIX-PUA-SUBMITTED (v1.2.7): a student whose latest attempt is submitted and awaiting
// marking is not locked out and must not be able to pay.
if ($status === 'locked' && local_paymentunlockassign_has_pending_submission($assignrecord->id, $USER->id)) {
    $status = 'submitted';
}

// Handle checkout redirect action.
if ($action === 'checkout' && confirm_sesskey()) {
    // Validate student can pay.
    if ($status === 'submitted') {
        redirect(new moodle_url('/local/paymentunlockassign/student.php', ['assignid' => $assignid, 'courseid' => $courseid]));
    }
    if ($status === 'reopened') {
        redirect(new moodle_url('/local/paymentunlockassign/student.php', ['assignid' => $assignid, 'courseid' => $courseid]));
    }
    if ($status !== 'locked') {
        redirect(new moodle_url('/local/paymentunlockassign/student.php', ['assignid' => $assignid, 'courseid' => $courseid]));
    }

    $nextattempt = $access->currentattempt + 1;

    // Check attempt 3 rules.
    if ($nextattempt >= 3) {
        if ($settings->attempt3mode === 'blocked') {
            redirect(
                new moodle_url('/local/paymentunlockassign/student.php', ['assignid' => $assignid, 'courseid' => $courseid]),
                get_string('attempt3_blocked_msg', 'local_paymentunlockassign'),
                null,
                \core\output\notification::NOTIFY_WARNING
            );
        }
        if ($settings->attempt3mode === 'approval' && !$access->approvalgranted) {
            redirect(
                new moodle_url('/local/paymentunlockassign/student.php', ['assignid' => $assignid, 'courseid' => $courseid]),
                get_string('attempt3_approval_msg', 'local_paymentunlockassign'),
                null,
                \core\output\notification::NOTIFY_WARNING
            );
        }
    }

    // Determine fee.
    if ($nextattempt === 1) {
        $fee = (float)$settings->attempt1fee;
    } else {
        $fee = (float)$settings->attempt2fee;
    }
    $currency = $settings->currency ?: 'AUD';

    $successurl = (new moodle_url('/local/paymentunlockassign/student.php', [
        'assignid' => $assignid,
        'courseid' => $courseid,
        'payment'  => 'success',
    ]))->out(false);
    $cancelurl = (new moodle_url('/local/paymentunlockassign/student.php', [
        'assignid' => $assignid,
        'courseid' => $courseid,
        'payment'  => 'cancelled',
    ]))->out(false);

    try {
        $striperesult = local_paymentunlockassign_create_stripe_session(
            $USER->id,
            $assignid,
            $courseid,
            $nextattempt,
            $fee,
            $currency,
            $assignrecord->name,
            $successurl,
            $cancelurl
        );

        // Record pending payment.
        $paymentrecord = new stdClass();
        $paymentrecord->studentid       = $USER->id;
        $paymentrecord->assignid        = $assignid;
        $paymentrecord->attemptnumber   = $nextattempt;
        $paymentrecord->amount          = $fee;
        $paymentrecord->currency        = $currency;
        $paymentrecord->stripesessionid = $striperesult['session_id'];
        $paymentrecord->status          = 'pending';
        $paymentrecord->timecreated     = time();
        $DB->insert_record('local_paymentunlockassign_payments', $paymentrecord);

        local_paymentunlockassign_log_event(
            'CHECKOUT_SESSION_CREATED',
            ['attempt' => $nextattempt, 'fee' => $fee, 'session_id' => $striperesult['session_id']],
            $USER->id,
            $assignid
        );

        redirect($striperesult['url']);
    } catch (Exception $e) {
        redirect(
            new moodle_url('/local/paymentunlockassign/student.php', ['assignid' => $assignid, 'courseid' => $courseid]),
            $e->getMessage(),
            null,
            \core\output\notification::NOTIFY_ERROR
        );
    }
}

// Set page context.
$PAGE->set_context($context);
$PAGE->set_cm($cm, $course);
$PAGE->set_pagelayout('incourse');
$PAGE->set_url('/local/paymentunlockassign/student.php', ['assignid' => $assignid, 'courseid' => $courseid]);
$PAGE->set_title(get_string('student_page_title', 'local_paymentunlockassign'));
$PAGE->set_heading($course->fullname);

// Payment history for this student/assignment.
$paymentrecords = $DB->get_records('local_paymentunlockassign_payments', [
    'studentid' => $USER->id,
    'assignid'  => $assignid,
    'status'    => 'success',
], 'timepaid DESC');

$notifications = [];
if ($payment === 'success') {
    $notifications[] = $OUTPUT->notification(get_string('payment_success', 'local_paymentunlockassign'), 'success');
    // Refresh access after successful payment.
    $access = local_paymentunlockassign_get_or_create_access($USER->id, $assignid);
    $status = local_paymentunlockassign_derive_status($access, $lockdate, $now);
} else if ($payment === 'cancelled') {
    $notifications[] = $OUTPUT->notification(get_string('payment_cancelled', 'local_paymentunlockassign'), 'warning');
}

// Keep Moodle's own submission lock in step with what this page shows.
local_paymentunlockassign_sync_submission_lock($cm->id, (int)$USER->id, $settings);

// Next attempt info.
$nextattempt = $access->currentattempt + 1;
$nextfee = ($nextattempt === 1) ? (float)$settings->attempt1fee : (float)$settings->attempt2fee;
$currency = $settings->currency ?: 'AUD';

$statuslabels = [
    'available'  => 'success',
    'reopened'   => 'info',
    'submitted'  => 'success',
    'locked'     => 'danger',
];
$known = array_key_exists($status, $statuslabels);

$payblocked = $nextattempt >= 3 && $settings->attempt3mode === 'blocked';
$payapproval = $nextattempt >= 3 && $settings->attempt3mode === 'approval' && !$access->approvalgranted;

$history = [];
foreach ($paymentrecords as $pr) {
    $history[] = [
        'attempt' => (int)$pr->attemptnumber,
        'amount'  => local_paymentunlockassign_format_fee($pr->currency, $pr->amount),
        'paidat'  => $pr->timepaid ? userdate($pr->timepaid) : '-',
    ];
}

$templatedata = [
    'notifications' => implode('', $notifications),
    'assignname'    => format_string($assignrecord->name, true, ['context' => $context]),
    'coursename'    => format_string($course->fullname, true, ['context' => context_course::instance($course->id)]),
    'statusclass'   => $known ? $statuslabels[$status] : 'secondary',
    'statuslabel'   => $known ? get_string('status_' . $status, 'local_paymentunlockassign') : s($status),
    'reopenexpires' => ($status === 'reopened' && $access->unlockexpiry)
        ? get_string('reopen_expires', 'local_paymentunlockassign', userdate($access->unlockexpiry)) : '',
    'currentattempt' => (int)$access->currentattempt,
    'lockdate'      => $lockdate ? userdate($lockdate) : '',
    'locked'        => $status === 'locked',
    'payblocked'    => $payblocked,
    'payapproval'   => $payapproval,
    'canpay'        => !$payblocked && !$payapproval,
    'nextattempt'   => $nextattempt,
    'nextfee'       => local_paymentunlockassign_format_fee($currency, $nextfee),
    'reopendays'    => (int)$settings->reopendays,
    'checkouturl'   => (new moodle_url('/local/paymentunlockassign/student.php', [
        'assignid'  => $assignid,
        'courseid'  => $courseid,
        'action'    => 'checkout',
        'sesskey'   => sesskey(),
    ]))->out(false),
    'fee1'          => local_paymentunlockassign_format_fee($currency, $settings->attempt1fee),
    'fee2'          => local_paymentunlockassign_format_fee($currency, $settings->attempt2fee),
    'attempt3text'  => $settings->attempt3mode === 'blocked'
        ? get_string('fee_attempt3_blocked', 'local_paymentunlockassign')
        : get_string('fee_attempt3_approval', 'local_paymentunlockassign'),
    'history'       => $history,
    'hashistory'    => !empty($history),
    'assignurl'     => (new moodle_url('/mod/assign/view.php', ['id' => $assignid]))->out(false),
];

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_paymentunlockassign/student_page', $templatedata);
echo $OUTPUT->footer();
