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
require_capability('moodle/site:config', context_system::instance());

$tab        = optional_param('tab', 'assignments', PARAM_ALPHA);
$editassign = optional_param('assignid', 0, PARAM_INT);
$action     = optional_param('action', '', PARAM_ALPHA);

$PAGE->set_context(context_system::instance());
$PAGE->set_url('/local/paymentunlockassign/manage.php', ['tab' => $tab]);
$PAGE->set_title(get_string('manage', 'local_paymentunlockassign'));
$PAGE->set_heading(get_string('manage', 'local_paymentunlockassign'));
$PAGE->set_pagelayout('admin');

// Check plugin is unlocked. If the cached result says "not active", re-check live so an
// admin who has just unlocked the plugin is not kept waiting for the 12-hour cache.
if (!local_paymentunlockassign_check_unlock() && !local_paymentunlockassign_check_unlock(true)) {
    $settingsurl  = new moodle_url('/admin/settings.php', ['section' => 'local_paymentunlockassign']);
    $docsurl      = 'https://lms-labs.com/docs/payment-unlock-assignment';
    $siteid        = local_paymentunlockassign_get_siteid();
    $apikey        = local_paymentunlockassign_get_apikey();
    $missingcreds = empty($siteid) || empty($apikey);

    echo $OUTPUT->header();
    echo $OUTPUT->render_from_template('local_paymentunlockassign/manage_notactive', [
        'missingcreds' => $missingcreds,
        'settingsurl'  => $settingsurl->out(false),
        'docsurl'      => $docsurl,
    ]);
    echo $OUTPUT->footer();
    die;
}

// Handle settings save for an assignment.
if ($action === 'save' && confirm_sesskey()) {
    $rec = new stdClass();
    $rec->assignid        = required_param('assignid', PARAM_INT);
    $rec->courseid        = required_param('courseid', PARAM_INT);
    $rec->enabled         = optional_param('enabled', 0, PARAM_INT);
    $rec->lockdate        = optional_param('lockdate_raw', 0, PARAM_INT);
    $rec->lockdatesource  = optional_param('lockdatesource', 'cutoffdate', PARAM_ALPHA);
    // Sanitise: only allow known values.
    if (!in_array($rec->lockdatesource, ['cutoffdate', 'duedate'], true)) {
        $rec->lockdatesource = 'cutoffdate';
    }
    $rec->hidepassing     = optional_param('hidepassing', 0, PARAM_INT);
    $rec->attempt1fee     = optional_param('attempt1fee', 75, PARAM_FLOAT);
    $rec->attempt2fee     = optional_param('attempt2fee', 125, PARAM_FLOAT);
    $rec->attempt3mode    = optional_param('attempt3mode', 'blocked', PARAM_ALPHA);
    $rec->reopendays      = optional_param('reopendays', 7, PARAM_INT);
    $rec->currency        = optional_param('currency', 'AUD', PARAM_TEXT);
    $rec->timemodified    = time();

    $existing = $DB->get_record('local_paymentunlockassign_settings', ['assignid' => $rec->assignid]);
    if ($existing) {
        $rec->id = $existing->id;
        $DB->update_record('local_paymentunlockassign_settings', $rec);
    } else {
        $rec->timecreated = time();
        $DB->insert_record('local_paymentunlockassign_settings', $rec);
    }

    // Apply (or release) the submission lock for every student straight away.
    local_paymentunlockassign_sync_assignment_locks($rec->assignid);

    redirect(
        new moodle_url('/local/paymentunlockassign/manage.php', ['tab' => 'assignments']),
        get_string('saved', 'local_paymentunlockassign'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

// Handle admin overrides.
if ($action === 'override' && confirm_sesskey()) {
    $overridetype = required_param('override_type', PARAM_ALPHA);
    if (!in_array($overridetype, ['reopen', 'extend', 'lock', 'approve'], true)) {
        throw new moodle_exception('invalidparameter', 'debug');
    }
    $studentid     = required_param('studentid', PARAM_INT);
    $assignidov   = required_param('assignid_ov', PARAM_INT);
    $reason        = optional_param('reason', '', PARAM_TEXT);
    $extradays    = optional_param('extra_days', 7, PARAM_INT);

    $access = local_paymentunlockassign_get_or_create_access($studentid, $assignidov);
    $settingsov = $DB->get_record('local_paymentunlockassign_settings', ['assignid' => $assignidov]);
    $reopendays = $settingsov ? (int)$settingsov->reopendays : 7;

    switch ($overridetype) {
        case 'reopen':
            $expiry = time() + ($reopendays * DAYSECS);
            $access->status        = 'reopened';
            $access->unlockexpiry  = $expiry;
            $access->timemodified  = time();
            $DB->update_record('local_paymentunlockassign_access', $access);
            local_paymentunlockassign_extend_moodle_assignment($assignidov, $studentid, $expiry);
            local_paymentunlockassign_log_event('ADMIN_REOPEN_OVERRIDE', ['reason' => $reason], $studentid, $assignidov);
            break;

        case 'extend':
            $newexpiry = ($access->unlockexpiry ?: time()) + ($extradays * DAYSECS);
            $access->unlockexpiry  = $newexpiry;
            $access->timemodified  = time();
            $DB->update_record('local_paymentunlockassign_access', $access);
            local_paymentunlockassign_extend_moodle_assignment($assignidov, $studentid, $newexpiry);
            local_paymentunlockassign_log_event(
                'ADMIN_EXTEND_OVERRIDE',
                ['reason' => $reason, 'extra_days' => $extradays],
                $studentid,
                $assignidov
            );
            break;

        case 'lock':
            $prevaccess           = clone $access;
            $access->status       = 'locked';
            $access->lastlockedat = time();
            $access->timemodified = time();
            $DB->update_record('local_paymentunlockassign_access', $access);
            // BUG-LOCK-INSTANT fix: remove the student's Moodle assign_override so
            // Moodle's own UI immediately stops showing "Add Submission". Without this,
            // the override created when the student paid keeps a future duedate active
            // and Moodle renders the button regardless of our plugin's locked status.
            local_paymentunlockassign_remove_moodle_override($assignidov, $studentid, $prevaccess);
            local_paymentunlockassign_log_event('ADMIN_LOCK_OVERRIDE', ['reason' => $reason], $studentid, $assignidov);
            break;

        case 'approve':
            // BUG-PAY-REOPEN fix: previously only set approvalgranted=1 but did NOT
            // set status='reopened', did NOT set unlockexpiry, and did NOT call
            // extend_moodle_assignment(). This meant Moodle still blocked submission
            // (due date unchanged) and derive_status() still returned 'locked', so
            // the hook-injected "Reopen Assignment" button on the assignment page
            // stayed permanently blocked. Mirror the 'reopen' case: set status,
            // set expiry, and extend the Moodle assignment due date so the student
            // can actually submit once they land on the assignment page.
            $expiry = time() + ($reopendays * DAYSECS);
            $access->approvalgranted = 1;
            $access->status          = 'reopened';
            $access->unlockexpiry    = $expiry;
            $access->timemodified    = time();
            $DB->update_record('local_paymentunlockassign_access', $access);
            local_paymentunlockassign_extend_moodle_assignment($assignidov, $studentid, $expiry);
            local_paymentunlockassign_log_event('ADMIN_APPROVE_OVERRIDE', ['reason' => $reason], $studentid, $assignidov);
            break;
    }

    // Log override record.
    $ovrecord = new stdClass();
    $ovrecord->studentid    = $studentid;
    $ovrecord->assignid     = $assignidov;
    $ovrecord->adminid      = $USER->id;
    $ovrecord->overridetype = $overridetype;
    $ovrecord->reason       = $reason;
    $ovrecord->newexpiry    = $access->unlockexpiry ?? null;
    $ovrecord->timecreated  = time();
    $DB->insert_record('local_paymentunlockassign_overrides', $ovrecord);

    // Apply (or release) Moodle's own submission lock to match the override.
    local_paymentunlockassign_sync_submission_lock($assignidov, $studentid);

    redirect(
        new moodle_url('/local/paymentunlockassign/manage.php', ['tab' => 'access']),
        get_string('override_saved', 'local_paymentunlockassign'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}


echo $OUTPUT->header();

// Tabs.
$tabs = [];
foreach (['assignments', 'access', 'payments', 'audit'] as $tabname) {
    $tabs[] = new tabobject(
        $tabname,
        new moodle_url('/local/paymentunlockassign/manage.php', ['tab' => $tabname]),
        get_string('tab_' . $tabname, 'local_paymentunlockassign')
    );
}
echo $OUTPUT->tabtree($tabs, $tab);

// Assignments tab.
if ($tab === 'assignments') {
    if ($editassign) {
        // Edit one assignment's settings.
        $cm = get_coursemodule_from_id('assign', $editassign, 0, false, MUST_EXIST);
        $assignrec = $DB->get_record('assign', ['id' => $cm->instance], '*', MUST_EXIST);
        $settings = $DB->get_record('local_paymentunlockassign_settings', ['assignid' => $editassign]);
        $defcurr = get_config('local_paymentunlockassign', 'currency') ?: 'AUD';
        $defdays = get_config('local_paymentunlockassign', 'reopen_days') ?: 7;
        $deffee1 = get_config('local_paymentunlockassign', 'attempt1_fee') ?: 75;
        $deffee2 = get_config('local_paymentunlockassign', 'attempt2_fee') ?: 125;
        $defmode = get_config('local_paymentunlockassign', 'attempt3_mode') ?: 'blocked';

        $lockdatesource = ($settings && !empty($settings->lockdatesource)) ? $settings->lockdatesource : 'cutoffdate';
        $mode = $settings ? $settings->attempt3mode : $defmode;
        $curr = $settings ? $settings->currency : $defcurr;

        // Custom lock date: only pre-fill if an explicit override is stored, so that an
        // empty picker keeps meaning "use the lock date source".
        echo $OUTPUT->render_from_template('local_paymentunlockassign/manage_edit', [
            'assignname'  => format_string($assignrec->name, true, ['context' => context_module::instance($cm->id)]),
            'actionurl'   => (new moodle_url('/local/paymentunlockassign/manage.php'))->out(false),
            'sesskey'     => sesskey(),
            'assignid'    => $editassign,
            'courseid'    => $cm->course,
            'enabled'     => $settings ? (bool)$settings->enabled : false,
            'srccutoff'   => $lockdatesource === 'cutoffdate',
            'srcdue'      => $lockdatesource === 'duedate',
            'lockdate'    => ($settings && !empty($settings->lockdate)) ? date('Y-m-d', (int)$settings->lockdate) : '',
            'hidepassing' => isset($settings->hidepassing) ? (bool)$settings->hidepassing : true,
            'fee1'        => $settings ? (float)$settings->attempt1fee : $deffee1,
            'fee2'        => $settings ? (float)$settings->attempt2fee : $deffee2,
            'currency'    => $curr,
            'modeblocked' => $mode === 'blocked',
            'modeapproval' => $mode === 'approval',
            'reopendays'  => $settings ? (int)$settings->reopendays : $defdays,
            'cancelurl'   => (new moodle_url('/local/paymentunlockassign/manage.php', ['tab' => 'assignments']))->out(false),
        ]);
        $PAGE->requires->js_call_amd('local_paymentunlockassign/manage', 'initLockDate');
    } else {
        // List all assignments across all courses.
        $sql = 'SELECT cm.id AS cmid, a.name, c.fullname AS coursename, c.id AS courseid,
                       s.enabled, s.currency, s.attempt1fee, s.attempt2fee, s.reopendays, s.id AS settingsid
                  FROM {course_modules} cm
                  JOIN {assign} a ON a.id = cm.instance
                  JOIN {course} c ON c.id = cm.course
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
             LEFT JOIN {local_paymentunlockassign_settings} s ON s.assignid = cm.id
                 WHERE cm.deletioninprogress = 0
              ORDER BY c.fullname, a.name';
        $rows = [];
        foreach ($DB->get_records_sql($sql, ['modname' => 'assign']) as $a) {
            $hassettings = !empty($a->settingsid);
            $rows[] = [
                'coursename' => format_string($a->coursename, true, ['context' => context_course::instance($a->courseid)]),
                'name'       => format_string($a->name, true, ['context' => context_module::instance($a->cmid)]),
                'enabled'    => $hassettings && !empty($a->enabled),
                'fee1'       => $hassettings ? local_paymentunlockassign_format_fee($a->currency, $a->attempt1fee) : '-',
                'fee2'       => $hassettings ? local_paymentunlockassign_format_fee($a->currency, $a->attempt2fee) : '-',
                'reopendays' => $hassettings ? (int)$a->reopendays : '-',
                'editurl'    => (new moodle_url(
                    '/local/paymentunlockassign/manage.php',
                    ['tab' => 'assignments', 'assignid' => $a->cmid]
                ))->out(false),
            ];
        }
        echo $OUTPUT->render_from_template('local_paymentunlockassign/manage_assignments', [
            'rows'    => $rows,
            'hasrows' => !empty($rows),
        ]);
    }
}

// Student access tab.
if ($tab === 'access') {
    $userfields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
    $sql = "SELECT pua.*, {$userfields}, u.email, a.name AS assignname, c.fullname AS coursename, c.id AS courseid
              FROM {local_paymentunlockassign_access} pua
              JOIN {user} u ON u.id = pua.studentid
              JOIN {course_modules} cm ON cm.id = pua.assignid
              JOIN {assign} a ON a.id = cm.instance
              JOIN {course} c ON c.id = cm.course
          ORDER BY pua.timemodified DESC";
    $rows = [];
    $statusbadges = ['reopened' => 'info', 'locked' => 'danger', 'submitted' => 'success'];
    foreach ($DB->get_records_sql($sql, [], 0, 500) as $acc) {
        $actions = [];
        foreach (['reopen', 'extend', 'lock', 'approve'] as $ovtype) {
            $params = [
                'action'        => 'override',
                'sesskey'       => sesskey(),
                'studentid'     => $acc->studentid,
                'assignid_ov'   => $acc->assignid,
                'tab'           => 'access',
                'override_type' => $ovtype,
                'reason'        => get_string('override_default_reason', 'local_paymentunlockassign'),
            ];
            if ($ovtype === 'extend') {
                $params['extra_days'] = 7;
            }
            $actions[] = [
                'url'     => (new moodle_url('/local/paymentunlockassign/manage.php', $params))->out(false),
                'label'   => get_string('override_' . $ovtype, 'local_paymentunlockassign'),
                'confirm' => get_string('override_confirm_' . $ovtype, 'local_paymentunlockassign', fullname($acc)),
                'danger'  => $ovtype === 'lock',
            ];
        }
        $rows[] = [
            'fullname'    => fullname($acc),
            'email'       => $acc->email,
            'assignname'  => format_string($acc->assignname, true, ['context' => context_module::instance($acc->assignid)]),
            'coursename'  => format_string($acc->coursename, true, ['context' => context_course::instance($acc->courseid)]),
            'statusclass' => $statusbadges[$acc->status] ?? 'secondary',
            'status'      => $acc->status,
            'attempt'     => (int)$acc->currentattempt,
            'expiry'      => $acc->unlockexpiry ? userdate($acc->unlockexpiry) : '-',
            'approved'    => !empty($acc->approvalgranted),
            'actions'     => $actions,
        ];
    }
    echo $OUTPUT->render_from_template('local_paymentunlockassign/manage_access', [
        'rows'    => $rows,
        'hasrows' => !empty($rows),
    ]);
    $PAGE->requires->js_call_amd('local_paymentunlockassign/manage', 'initConfirm');
}

// Payments tab.
if ($tab === 'payments') {
    $userfields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
    $sql = "SELECT pup.*, {$userfields}, a.name AS assignname, c.fullname AS coursename, c.id AS courseid
              FROM {local_paymentunlockassign_payments} pup
              JOIN {user} u ON u.id = pup.studentid
              JOIN {course_modules} cm ON cm.id = pup.assignid
              JOIN {assign} a ON a.id = cm.instance
              JOIN {course} c ON c.id = cm.course
             WHERE pup.status = :status
          ORDER BY pup.timepaid DESC";
    $rows = [];
    foreach ($DB->get_records_sql($sql, ['status' => 'success'], 0, 500) as $p) {
        $rows[] = [
            'fullname'   => fullname($p),
            'assignname' => format_string($p->assignname, true, ['context' => context_module::instance($p->assignid)]),
            'coursename' => format_string($p->coursename, true, ['context' => context_course::instance($p->courseid)]),
            'attempt'    => (int)$p->attemptnumber,
            'amount'     => local_paymentunlockassign_format_fee($p->currency, $p->amount),
            'paidat'     => $p->timepaid ? userdate($p->timepaid) : '-',
            'invoice'    => $p->invoicereference ?: '-',
        ];
    }

    // Revenue totals by currency.
    $revenuesql = 'SELECT currency, SUM(amount) AS total, COUNT(*) AS cnt
                     FROM {local_paymentunlockassign_payments}
                    WHERE status = :status
                 GROUP BY currency';
    $revenue = [];
    foreach ($DB->get_records_sql($revenuesql, ['status' => 'success']) as $r) {
        $revenue[] = [
            'total' => local_paymentunlockassign_format_fee($r->currency, $r->total),
            'count' => get_string('payments_count', 'local_paymentunlockassign', (int)$r->cnt),
        ];
    }
    echo $OUTPUT->render_from_template('local_paymentunlockassign/manage_payments', [
        'rows'       => $rows,
        'hasrows'    => !empty($rows),
        'revenue'    => $revenue,
        'hasrevenue' => !empty($revenue),
    ]);
}

// Audit log tab.
if ($tab === 'audit') {
    $rows = [];
    foreach ($DB->get_records('local_paymentunlockassign_audit', null, 'timecreated DESC', '*', 0, 100) as $log) {
        $rows[] = [
            'time'      => userdate($log->timecreated),
            'eventtype' => $log->eventtype,
            'studentid' => (int)$log->studentid,
            'assignid'  => (int)$log->assignid,
            'data'      => core_text::substr($log->eventdata ?? '', 0, 120),
        ];
    }
    echo $OUTPUT->render_from_template('local_paymentunlockassign/manage_audit', [
        'rows'    => $rows,
        'hasrows' => !empty($rows),
    ]);
}

echo $OUTPUT->footer();
