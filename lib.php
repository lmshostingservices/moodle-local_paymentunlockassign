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
 * Library functions for local_paymentunlockassign.
 *
 * @package    local_paymentunlockassign
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Returns true if the plugin is globally enabled via site settings.
 * Defaults to enabled (returns true) if the config key has not been saved yet.
 * @package    local_paymentunlockassign
 * @copyright  2026 LMS-Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
function local_paymentunlockassign_is_enabled() {
    $val = get_config('local_paymentunlockassign', 'enabled');
    return ($val === false) ? true : (bool)$val;
}

/**
 * Format an amount with its currency for display, e.g. "AUD $75.00".
 *
 * @param string $currency Currency code.
 * @param float|string $amount Amount.
 * @return string
 * @package local_paymentunlockassign
 */
function local_paymentunlockassign_format_fee($currency, $amount) {
    return get_string('fee_display', 'local_paymentunlockassign', (object)[
        'currency' => $currency,
        'amount'   => number_format((float)$amount, 2),
    ]);
}

/**
 * Get Site ID: Central Config takes priority over local setting.
 * @package local_paymentunlockassign
 */
function local_paymentunlockassign_get_siteid() {
    $aiconfig = get_config('local_aiconfig', 'siteid');
    if (!empty($aiconfig)) {
        return $aiconfig;
    }
    return get_config('local_paymentunlockassign', 'siteid');
}

/**
 * Get API Key: Central Config takes priority over local setting.
 * @package local_paymentunlockassign
 */
function local_paymentunlockassign_get_apikey() {
    $aiconfig = get_config('local_aiconfig', 'apikey');
    if (!empty($aiconfig)) {
        return $aiconfig;
    }
    return get_config('local_paymentunlockassign', 'apikey');
}

/**
 * Verify credit unlock with the LMS Labs server. Cached site-wide (12h); keeps a
 * positive result for up to 7 days if the server is unreachable. $force bypasses the cache.
 *
 * @param bool $force
 * @return bool
 * @package local_paymentunlockassign
 */
function local_paymentunlockassign_check_unlock($force = false) {
    global $CFG;

    static $cache = null;
    if (!$force && $cache !== null) {
        return $cache;
    }

    $siteid = local_paymentunlockassign_get_siteid();
    $apikey = local_paymentunlockassign_get_apikey();

    if (empty($siteid) || empty($apikey)) {
        $cache = false;
        return false;
    }

    // FIX-PUA-LICENCECACHE (v1.2.7): The licence result is cached site-wide for
    // 12 hours. Previously every student view of an enabled assignment made a
    // blocking call to lms-labs.com with a 10s timeout, so a slow licence server
    // added 10s to every one of those page loads and could exhaust PHP workers.
    // A positive result survives a licence-server outage for up to 7 days.
    $credhash   = sha1($siteid . '|' . $apikey);
    $lastok     = (int)get_config('local_paymentunlockassign', 'licence_lastok');
    $lastcheck  = (int)get_config('local_paymentunlockassign', 'licence_lastcheck');
    $cachedhash = (string)get_config('local_paymentunlockassign', 'licence_hash');
    $now        = time();
    if (!$force && $cachedhash === $credhash && $lastcheck > $now - 12 * HOURSECS) {
        $cache = ($lastok > $now - 7 * DAYSECS);
        return $cache;
    }

    require_once($CFG->libdir . '/filelib.php');
    // The Site ID and API key are sent in a JSON POST body, never in the URL, so they
    // cannot end up in web server or proxy access logs.
    $url = 'https://lms-labs.com/api/plugin-unlock/verify';
    $body = json_encode([
        'pluginId' => 'paymentunlockassign',
        'siteId'   => (string)$siteid,
        'apiKey'   => (string)$apikey,
    ]);

    // NOTE: session is deliberately NOT closed here (v1.2.7). Closing it caused
    // later session writes on the same request (e.g. redirect notifications on
    // student.php) to be silently discarded.
    $curl = new \curl();
    $curl->setHeader(['Content-Type: application/json', 'Accept: application/json']);
    $curl->setopt(['CURLOPT_TIMEOUT' => 5, 'CURLOPT_CONNECTTIMEOUT' => 3, 'CURLOPT_SSL_VERIFYPEER' => true]);
    $response  = $curl->post($url, $body);
    $httpcode = $curl->info['http_code'] ?? 0;
    $data      = ($httpcode === 200 && $response) ? json_decode($response, true) : null;

    // Retry after 15 minutes if the server could not be reached, otherwise after 12 hours.
    $nextcheckbase = is_array($data) ? $now : $now - 12 * HOURSECS + 15 * MINSECS;
    set_config('licence_lastcheck', $nextcheckbase, 'local_paymentunlockassign');
    set_config('licence_hash', $credhash, 'local_paymentunlockassign');
    if (is_array($data)) {
        if (!empty($data['unlocked'])) {
            set_config('licence_lastok', $now, 'local_paymentunlockassign');
            $cache = true;
        } else {
            // Definitive "not unlocked" answer from the server.
            set_config('licence_lastok', 0, 'local_paymentunlockassign');
            $cache = false;
        }
        return $cache;
    }

    // Server unreachable / error: keep a recent positive result (grace period).
    $cache = ($cachedhash === $credhash && $lastok > $now - 7 * DAYSECS);
    return $cache;
}

/**
 * Resolve a student's effective due/cut-off dates for an assignment, honouring
 * Moodle's override precedence: user override > group override (lowest sortorder)
 * > base assignment.
 *
 * FIX-PUA-OVERRIDES (v1.2.0): The plugin previously read dates from the base
 * {assign} row only, so any assignment whose deadlines are managed via group
 * overrides (a standard RTO pattern) was evaluated against the wrong dates.
 * On such assignments get_lockdate() returned 0 (base dates are zero), and
 * combined with FIX-PUA-NODATES this left students permanently locked.
 *
 * NOTE: an override row may have duedate/cutoffdate as NULL, meaning "inherit
 * from base". Only treat a value as authoritative when it is non-null.
 *
 * @param stdClass $assignrecord  Base {assign} record (must include id, duedate, cutoffdate).
 * @param int      $studentid      Moodle user id.
 * @param int      $courseid       Course id (used to resolve student group memberships).
 * @return object  {duedate:int, cutoffdate:int}
 * @package local_paymentunlockassign
 */
function local_paymentunlockassign_get_effective_dates($assignrecord, $studentid, $courseid) {
    global $DB;

    $duedate    = (int)$assignrecord->duedate;
    $cutoffdate = (int)$assignrecord->cutoffdate;

    // 1. User override wins outright.
    $useroverride = $DB->get_record('assign_overrides', [
        'assignid' => $assignrecord->id,
        'userid'   => $studentid,
    ]);
    if ($useroverride) {
        if ($useroverride->duedate !== null) {
            $duedate = (int)$useroverride->duedate;
        }
        if ($useroverride->cutoffdate !== null) {
            $cutoffdate = (int)$useroverride->cutoffdate;
        }
        return local_paymentunlockassign_apply_extension(
            (object)['duedate' => $duedate, 'cutoffdate' => $cutoffdate],
            $assignrecord->id,
            $studentid
        );
    }

    // 2. Group overrides — lowest sortorder wins (Moodle's own rule).
    $sql = "SELECT o.*
              FROM {assign_overrides} o
              JOIN {groups_members} gm ON gm.groupid = o.groupid
             WHERE o.assignid = :assignid
               AND o.userid IS NULL
               AND gm.userid = :userid
          ORDER BY o.sortorder ASC";
    $groupoverrides = $DB->get_records_sql($sql, [
        'assignid' => $assignrecord->id,
        'userid'   => $studentid,
    ]);
    if ($groupoverrides) {
        $winner = reset($groupoverrides);
        if ($winner->duedate !== null) {
            $duedate = (int)$winner->duedate;
        }
        if ($winner->cutoffdate !== null) {
            $cutoffdate = (int)$winner->cutoffdate;
        }
    }

    // 3. Base assignment values (already loaded above).
    return local_paymentunlockassign_apply_extension(
        (object)['duedate' => $duedate, 'cutoffdate' => $cutoffdate],
        $assignrecord->id,
        $studentid
    );
}

/**
 * FIX-PUA-EXTENSION (v1.2.7): Honour Moodle's own "Grant extension" feature
 * ({assign_user_flags}.extensionduedate). Moodle lets a student with an extension
 * submit until the extension date even after the cut-off; the plugin previously
 * ignored extensions and redirected these students to the payment page.
 *
 * @param object $dates          {duedate, cutoffdate}
 * @param int    $assigninstance {assign}.id
 * @param int    $studentid
 * @return object
 * @package local_paymentunlockassign
 */
function local_paymentunlockassign_apply_extension($dates, $assigninstance, $studentid) {
    global $DB;
    $ext = (int)$DB->get_field(
        'assign_user_flags',
        'extensionduedate',
        ['assignment' => $assigninstance, 'userid' => $studentid]
    );
    if ($ext > 0) {
        $dates->duedate = max((int)$dates->duedate, $ext);
        if (!empty($dates->cutoffdate)) {
            $dates->cutoffdate = max((int)$dates->cutoffdate, $ext);
        }
    }
    return $dates;
}

/**
 * FIX-PUA-SUBMITTED (v1.2.7): True when the student's latest attempt is
 * submitted and awaiting marking. Such students must never see the paywall —
 * they met the deadline. Once a marker reopens the attempt (status 'reopened')
 * or the student never submitted, this returns false and normal rules apply.
 *
 * @param int $assigninstance {assign}.id
 * @param int $studentid
 * @return bool
 * @package local_paymentunlockassign
 */
function local_paymentunlockassign_has_pending_submission($assigninstance, $studentid) {
    global $DB;
    if (
        $DB->record_exists_select(
            'assign_submission',
            'assignment = :a AND userid = :u AND latest = 1 AND status = :s',
            ['a' => $assigninstance, 'u' => $studentid, 's' => 'submitted']
        )
    ) {
        return true;
    }
    // Group (team) submissions are stored with userid = 0 against the group.
    return $DB->record_exists_sql(
        "SELECT 1
           FROM {assign_submission} s
           JOIN {groups_members} gm ON gm.groupid = s.groupid AND gm.userid = :u
          WHERE s.assignment = :a AND s.userid = 0 AND s.latest = 1 AND s.status = :s",
        ['a' => $assigninstance, 'u' => $studentid, 's' => 'submitted']
    );
}

/**
 * Get the effective lock date for an assignment.
 *
 * FIX-PUA-CUTOFF (v1.1.0): Changed default lock date source from assignment
 * due date to cut-off date. RTOs use due date as a soft deadline and cut-off
 * as the hard deadline — locking on the soft deadline was triggering the
 * payment prompt too early. Now uses cutoffdate by default (falls back to
 * duedate when no cut-off is set). Configurable per assignment via lockdatesource.
 *
 * Priority order:
 *   1. Custom lockdate stored in settings (non-zero) — admin has explicitly
 *      overridden the automatic date.
 *   2. lockdatesource field: 'cutoffdate' (default) or 'duedate'.
 *   3. If source is 'cutoffdate' but assignment has no cutoffdate set,
 *      fall back to duedate.
 *
 * FIX-PUA-OVERRIDES (v1.2.0): Parameter changed from $assignrecord (base row)
 * to $dates (resolved effective dates object). Call
 * local_paymentunlockassign_get_effective_dates() first and pass its result here.
 *
 * @param object        $dates     Effective dates object with duedate and cutoffdate fields.
 * @param stdClass|null $settings  The local_paymentunlockassign_settings record.
 * @return int  Unix timestamp of the effective lock date (0 if no date set).
 * @package local_paymentunlockassign
 */
function local_paymentunlockassign_get_lockdate($dates, $settings) {
    // Priority 1: explicit custom date set by admin in plugin settings.
    if (!empty($settings) && !empty($settings->lockdate)) {
        return (int)$settings->lockdate;
    }

    // Priority 2: lockdatesource field ('cutoffdate' is the new default).
    $source = ($settings && !empty($settings->lockdatesource))
        ? $settings->lockdatesource
        : 'cutoffdate';

    if ($source === 'duedate') {
        return (int)$dates->duedate;
    }

    // Source 'cutoffdate': fall back to duedate if the assignment has no cut-off configured.
    if (!empty($dates->cutoffdate)) {
        return (int)$dates->cutoffdate;
    }
    return (int)$dates->duedate;
}

/**
 * Derive the display status of a student access record.
 * @package local_paymentunlockassign
 * @param \stdClass $access
 * @param int $lockdate
 * @param int|null $now
 */
function local_paymentunlockassign_derive_status($access, $lockdate, $now = null) {
    if ($now === null) {
        $now = time();
    }
    // Submitted is always terminal — nothing overrides it.
    if (!empty($access->submittedat)) {
        return 'submitted';
    }
    // Active reopen window — student paid and expiry is still in the future.
    if ($access->status === 'reopened' && !empty($access->unlockexpiry) && $access->unlockexpiry > $now) {
        return 'reopened';
    }
    // BUG-LOCK-INSTANT fix: explicit teacher-set 'locked' always wins.
    // Without this check, if lockdate > now the function returned 'available'
    // regardless of the teacher having clicked "Lock Immediately", causing
    // the before_footer hook to skip injection and leaving "Add Submission"
    // visible to the student.
    if ($access->status === 'locked') {
        return 'locked';
    }
    // FIX-PUA-NODATES (v1.1.3): If no lock date is configured at all (lockdate=0),
    // the assignment has no automatic lock trigger — treat the student as available.
    // Without this check, empty($lockdate) falls through to the comparison below
    // where (0 > time()) is always false, returning 'locked' and redirecting every
    // student to the payment page even though no cutoff/due date has been set.
    if (empty($lockdate)) {
        return 'available';
    }
    if ($lockdate > $now) {
        return 'available';
    }
    return 'locked';
}

/**
 * Check whether a student has achieved a passing grade for an assignment.
 *
 * FIX-PUA-HIDEPASSING (v1.1.0): Used to suppress the "Reopen Assignment"
 * payment prompt for students who have already achieved a passing grade.
 * Students who pass do not need to reopen or pay — showing the button
 * confuses them. Returns false (not passed) when no passing grade threshold
 * is configured on the assignment so the prompt is always shown in that case.
 *
 * @param int $studentid   Moodle user id of the student.
 * @param int $assignid    Course module id (cmid) of the assignment.
 * @return bool  True if the student has a final grade >= the grade item's gradepass.
 * @package local_paymentunlockassign
 */
function local_paymentunlockassign_student_has_passed($studentid, $assignid) {
    global $DB;

    $cm = get_coursemodule_from_id('assign', $assignid);
    if (!$cm) {
        return false;
    }

    // Look up the grade item for this assignment.
    $gradeitem = $DB->get_record_sql(
        "SELECT gi.id, gi.gradepass, gi.grademax
           FROM {grade_items} gi
          WHERE gi.itemtype = 'mod'
            AND gi.itemmodule = 'assign'
            AND gi.iteminstance = :instance
            AND gi.courseid = :courseid",
        ['instance' => (int)$cm->instance, 'courseid' => (int)$cm->course]
    );

    // No passing grade configured on this assignment — cannot determine pass.
    if (!$gradeitem || (float)$gradeitem->gradepass <= 0) {
        return false;
    }

    $gradegrade = $DB->get_record('grade_grades', [
        'itemid' => $gradeitem->id,
        'userid' => $studentid,
    ]);

    if (!$gradegrade || $gradegrade->finalgrade === null) {
        return false;
    }

    return (float)$gradegrade->finalgrade >= (float)$gradeitem->gradepass;
}

/**
 * Determine whether the paywall (locked notice / Reopen button) should be
 * shown to the current student for this assignment.
 *
 * Returns false (suppress paywall) when:
 *   - The status is not 'locked'.
 *   - hidepassing=1 is configured AND the student has a passing grade.
 *
 * @param stdClass      $access    Student access record.
 * @param stdClass      $settings  Plugin settings record for this assignment.
 * @param int           $lockdate  Effective lock timestamp.
 * @param int           $studentid Moodle user id.
 * @param int           $assignid  Course module id.
 * @param int|null      $now       Current timestamp (defaults to time()).
 * @return bool  True = show paywall. False = suppress it.
 * @package local_paymentunlockassign
 */
function local_paymentunlockassign_should_show_paywall($access, $settings, $lockdate, $studentid, $assignid, $now = null) {
    if ($now === null) {
        $now = time();
    }

    $status = local_paymentunlockassign_derive_status($access, $lockdate, $now);
    if ($status !== 'locked') {
        return false;
    }

    // FIX-PUA-SUBMITTED (v1.2.7): never show the paywall to a student whose latest
    // attempt is submitted and awaiting marking.
    $cm = get_coursemodule_from_id('assign', $assignid);
    if ($cm && local_paymentunlockassign_has_pending_submission($cm->instance, $studentid)) {
        return false;
    }

    // FIX-PUA-HIDEPASSING (v1.1.0): Suppress paywall for students who have a
    // passing grade. hidepassing defaults to 1 when the column is absent
    // (pre-v1.1.0 settings row) so the safer behaviour (hide for passing
    // students) applies automatically on upgrade without admin action.
    $hidepassing = isset($settings->hidepassing) ? (int)$settings->hidepassing : 1;
    if ($hidepassing && local_paymentunlockassign_student_has_passed($studentid, $assignid)) {
        return false;
    }

    return true;
}

/**
 * Remove a student's Moodle assign_override for a given assignment.
 * Called when a teacher locks a student immediately — removes the extended
 * due-date override that was created when the student paid to reopen,
 * so that Moodle's own UI immediately stops showing "Add Submission".
 *
 * @param int $assignid  local_paymentunlockassign_access.assignid (= course-module id).
 * @param int $studentid User ID of the student.
 * @param \stdClass|null $access
 * @package local_paymentunlockassign
 */
function local_paymentunlockassign_remove_moodle_override($assignid, $studentid, $access = null) {
    global $DB;
    $cm = get_coursemodule_from_id('assign', $assignid);
    if (!$cm) {
        return false;
    }
    $override = $DB->get_record('assign_overrides', ['assignid' => $cm->instance, 'userid' => $studentid]);
    if (!$override) {
        return false;
    }
    // FIX-PUA-LOCKSAFE (v1.2.7): only delete an override that this plugin wrote for a
    // paid/admin reopen (duedate = unlockexpiry, cutoffdate = unlockexpiry + 1 day).
    // Teacher-created overrides (special consideration, reasonable adjustment) are
    // never deleted; the plugin's own lock still applies on top of them.
    $expiry = $access ? (int)$access->unlockexpiry : 0;
    $pluginmade = $expiry > 0
        && (int)$override->duedate === $expiry
        && (int)$override->cutoffdate === $expiry + DAYSECS;
    if (!$pluginmade) {
        local_paymentunlockassign_log_event(
            'lock_teacher_override_preserved',
            ['overrideid' => $override->id],
            $studentid,
            $assignid
        );
        return false;
    }
    $DB->delete_records('assign_overrides', ['id' => $override->id]);
    \cache::make('mod_assign', 'overrides')->delete("{$cm->instance}_u_{$studentid}");
    return true;
}

/**
 * Get or create a student access record.
 * @package local_paymentunlockassign
 * @param int $studentid
 * @param int $assignid
 */
function local_paymentunlockassign_get_or_create_access($studentid, $assignid) {
    global $DB;
    $access = $DB->get_record('local_paymentunlockassign_access', ['studentid' => $studentid, 'assignid' => $assignid]);
    if (!$access) {
        $access = new stdClass();
        $access->studentid      = $studentid;
        $access->assignid       = $assignid;
        $access->status         = 'available';
        $access->currentattempt = 0;
        $access->unlockexpiry   = null;
        $access->approvalgranted = 0;
        $access->submittedat    = null;
        $access->lastlockedat   = null;
        $access->timecreated    = time();
        $access->timemodified   = time();
        $access->id = $DB->insert_record('local_paymentunlockassign_access', $access);
    }
    return $access;
}

/**
 * Log an audit event.
 * @package local_paymentunlockassign
 * @param string $eventtype
 * @param array $data
 * @param int|null $studentid
 * @param int|null $assignid
 * @param int|null $userid
 */
function local_paymentunlockassign_log_event($eventtype, $data = [], $studentid = null, $assignid = null, $userid = null) {
    global $DB, $USER;
    $record = new stdClass();
    $record->userid      = $userid ?? ($USER->id ?? null);
    $record->studentid   = $studentid;
    $record->assignid    = $assignid;
    $record->eventtype   = $eventtype;
    $record->eventdata   = json_encode($data);
    $record->timecreated = time();
    $DB->insert_record('local_paymentunlockassign_audit', $record);
}

/**
 * Returns true if the assignment has any GROUP overrides in assign_overrides.
 *
 * FIX-PUA-GROUPGUARD (v1.2.2): In Moodle, a user override permanently outranks
 * ALL group overrides — once a user override exists for a student, any later edit
 * to the group override is silently ignored for that student. RTOs commonly manage
 * cohort deadlines via group overrides (e.g. GD1–GD9 on BSBLDR811). Writing a user
 * override on such an assignment pins the student to whatever dates the group had at
 * the moment the plugin wrote the override. If the RTO later extends the group
 * deadline, the stale user override keeps the student locked out silently.
 *
 * This function is the single check point — call it before writing any user override.
 *
 * @param int $assigninstance The {assign}.id (NOT the cmid).
 * @return bool
 * @package local_paymentunlockassign
 */
function local_paymentunlockassign_has_group_overrides($assigninstance) {
    global $DB;
    return $DB->record_exists_select(
        'assign_overrides',
        'assignid = :assignid AND userid IS NULL AND groupid IS NOT NULL',
        ['assignid' => (int)$assigninstance]
    );
}

// FIX-PUA-NOFREEWINDOW (v1.2.7): local_paymentunlockassign_ensure_free_window_override()
// removed. Moodle core already allows submission between the due date and the cut-off
// date (marked late). The function silently wrote a user override for every student who
// opened the page in that window, which (a) removed the late flag, (b) persisted after the
// plugin was disabled and (c) pinned students to the old cut-off if a teacher later
// extended it, locking them out while classmates could still submit.

/**
 * Extend Moodle assignment due date for a specific student via assign_overrides.
 * @param int $assignid   Assignment cmid (course module id)
 * @param int $studentid  Moodle user id
 * @param int $newduedate Unix timestamp for new due date
 * @package local_paymentunlockassign
 */
function local_paymentunlockassign_extend_moodle_assignment($assignid, $studentid, $newduedate) {
    global $DB;
    $cm = get_coursemodule_from_id('assign', $assignid);
    if (!$cm) {
        return false;
    }

    $assignrecord = $DB->get_record('assign', ['id' => $cm->instance]);

    // FIX-PUA-NOSHORTEN (v1.2.2): Never write an override that gives the student
    // less time than they currently have from their group or base dates. Resolve the
    // student's effective dates first and take the max of each field. This prevents
    // the scenario where a student pays $250 to reopen and ends up with a shorter
    // deadline than classmates who paid nothing — which happens when
    // $newduedate + DAYSECS is earlier than the student's existing group cut-off.
    $effective  = local_paymentunlockassign_get_effective_dates($assignrecord, $studentid, $cm->course);
    $newcutoff  = (int)$newduedate + DAYSECS;
    $newduedate = max((int)$newduedate, (int)$effective->duedate);
    $newcutoff  = max($newcutoff, (int)$effective->cutoffdate);

    $existing = $DB->get_record('assign_overrides', ['assignid' => $cm->instance, 'userid' => $studentid]);
    if ($existing) {
        $override = clone $existing;
        $override->duedate    = $newduedate;
        $override->cutoffdate = $newcutoff;
        $DB->update_record('assign_overrides', $override);
    } else {
        $override = new stdClass();
        $override->assignid               = $cm->instance;
        $override->userid                 = $studentid;
        $override->duedate                = $newduedate;
        $override->cutoffdate             = $newcutoff;
        $override->allowsubmissionsfromdate = null;
        $override->timelimit              = null;
        $DB->insert_record('assign_overrides', $override);
    }
    \cache::make('mod_assign', 'overrides')->delete("{$cm->instance}_u_{$studentid}");
    return true;
}

/**
 * Create a Stripe checkout session via HTTP.
 * Returns ['url' => '...', 'session_id' => '...'] or throws on error.
 * @package local_paymentunlockassign
 * @param int $studentid
 * @param int $assignid
 * @param int $courseid
 * @param mixed $attemptnumber
 * @param mixed $amount
 * @param mixed $currency
 * @param string $assignname
 * @param string $successurl
 * @param string $cancelurl
 */
function local_paymentunlockassign_create_stripe_session(
    $studentid,
    $assignid,
    $courseid,
    $attemptnumber,
    $amount,
    $currency,
    $assignname,
    $successurl,
    $cancelurl
) {
    global $CFG;
    require_once($CFG->libdir . '/filelib.php');

    $stripesecret = get_config('local_paymentunlockassign', 'stripe_secret_key');
    if (empty($stripesecret)) {
        throw new moodle_exception('error_stripe_not_configured', 'local_paymentunlockassign');
    }

    $productname = get_string('stripe_product_name', 'local_paymentunlockassign', $attemptnumber);
    $postdata = http_build_query([
        'mode'                                            => 'payment',
        'success_url'                                     => $successurl,
        'cancel_url'                                      => $cancelurl,
        'payment_method_types[]'                          => 'card',
        'line_items[0][price_data][currency]'             => strtolower($currency),
        'line_items[0][price_data][unit_amount]'          => (int)round($amount * 100),
        'line_items[0][price_data][product_data][name]'   => $productname,
        'line_items[0][price_data][product_data][description]' => $assignname,
        'line_items[0][quantity]'                         => '1',
        'metadata[studentid]'                             => $studentid,
        'metadata[assignid]'                              => $assignid,
        'metadata[courseid]'                              => $courseid,
        'metadata[attempt_number]'                        => $attemptnumber,
    ]);

    $curl2 = new \curl();
    $curl2->setopt([
        'CURLOPT_TIMEOUT' => 20,
        'CURLOPT_SSL_VERIFYPEER' => true,
        'CURLOPT_USERPWD' => $stripesecret . ':',
        'CURLOPT_HTTPAUTH' => CURLAUTH_BASIC,
    ]);
    $response = $curl2->post('https://api.stripe.com/v1/checkout/sessions', $postdata);
    $httpcode = $curl2->info['http_code'];

    if (!$response) {
        throw new moodle_exception('error_stripe_connect', 'local_paymentunlockassign');
    }

    $data = json_decode($response, true);
    if ($httpcode !== 200 || empty($data['url'])) {
        $msg = $data['error']['message'] ?? get_string('error_stripe_unknown', 'local_paymentunlockassign');
        throw new moodle_exception('error_stripe', 'local_paymentunlockassign', '', s($msg));
    }

    return ['url' => $data['url'], 'session_id' => $data['id']];
}

/**
 * Verify Stripe webhook signature.
 * @param string $payload    Raw POST body
 * @param string $sigheader HTTP_STRIPE_SIGNATURE header value
 * @param string $secret     Webhook signing secret
 * @return bool
 * @package local_paymentunlockassign
 */
function local_paymentunlockassign_verify_stripe_signature($payload, $sigheader, $secret) {
    $timestamp   = null;
    $signatures  = [];
    foreach (explode(',', $sigheader) as $part) {
        $kv = explode('=', trim($part), 2);
        if (count($kv) !== 2) {
            continue;
        }
        if ($kv[0] === 't') {
            $timestamp = $kv[1];
        }
        if ($kv[0] === 'v1') {
            $signatures[] = $kv[1];
        }
    }
    if (!$timestamp || empty($signatures)) {
        return false;
    }
    // Reject webhooks older than 5 minutes to prevent replay attacks.
    // Stripe recommends a 300-second tolerance window.
    if (abs(time() - (int)$timestamp) > 300) {
        return false;
    }
    $signedpayload  = $timestamp . '.' . $payload;
    $expected        = hash_hmac('sha256', $signedpayload, $secret);
    return in_array($expected, $signatures, true);
}

/**
 * Enforce the payment lock inside the assignment itself.
 *
 * The plugin's lock used to be applied only by redirecting the "Add submission"
 * page, so a locked student could still save a submission by posting the form
 * directly, or through the web services and the mobile app. This sets Moodle's own
 * "Prevent submission changes" flag ({assign_user_flags}.locked) while the student
 * is locked by this plugin and clears it again when they pay, are reopened by an
 * administrator, or the plugin stops applying to them. Moodle checks that flag in
 * assign::submissions_open() for every submission path.
 *
 * Only flags this plugin set are ever cleared: a lock a teacher applied in the
 * grading table is left alone (tracked in {local_paymentunlockassign_access}.moodlelock).
 *
 * @param int $cmid Course module id of the assignment.
 * @param int $userid The student.
 * @param stdClass|null|false $settings Plugin settings for the assignment, or null to load them.
 * @return bool True if the student is locked by this plugin after the call.
 * @package local_paymentunlockassign
 */
function local_paymentunlockassign_sync_submission_lock($cmid, $userid, $settings = null) {
    global $DB, $CFG;

    $cm = get_coursemodule_from_id('assign', $cmid);
    if (!$cm || $userid <= 0) {
        return false;
    }
    if ($settings === null) {
        $settings = $DB->get_record('local_paymentunlockassign_settings', ['assignid' => $cm->id]);
    }
    $access = $DB->get_record('local_paymentunlockassign_access', ['studentid' => $userid, 'assignid' => $cm->id]);
    $pluginlocked = $access && !empty($access->moodlelock);

    $shouldlock = false;
    $context = context_module::instance($cm->id);
    if (
        local_paymentunlockassign_is_enabled()
        && $settings && !empty($settings->enabled)
        && !has_capability('mod/assign:grade', $context, $userid)
    ) {
        $assignrecord = $DB->get_record('assign', ['id' => $cm->instance]);
        if ($assignrecord) {
            $dates = local_paymentunlockassign_get_effective_dates($assignrecord, $userid, $cm->course);
            $lockdate = local_paymentunlockassign_get_lockdate($dates, $settings);
            $probe = $access ?: (object)['status' => 'available', 'submittedat' => null, 'unlockexpiry' => null];
            if (local_paymentunlockassign_derive_status($probe, $lockdate) === 'locked') {
                // Never lock a student who could not pay to reopen because the plugin is not active.
                $shouldlock = local_paymentunlockassign_check_unlock();
            }
        }
    }

    if (!$shouldlock && !$pluginlocked) {
        return false;
    }

    require_once($CFG->dirroot . '/mod/assign/locallib.php');
    $assign = new assign($context, $cm, null);

    if ($shouldlock) {
        $flags = $assign->get_user_flags($userid, true);
        if (empty($flags->locked)) {
            $flags->locked = 1;
            $assign->update_user_flags($flags);
            if (!$access) {
                $access = local_paymentunlockassign_get_or_create_access($userid, $cm->id);
            }
            $access->moodlelock = 1;
            $access->timemodified = time();
            $DB->update_record('local_paymentunlockassign_access', $access);
            local_paymentunlockassign_log_event('SUBMISSION_LOCK_APPLIED', [], $userid, $cm->id, 0);
        }
        return true;
    }

    // The plugin no longer locks this student: release the flag it set.
    $flags = $assign->get_user_flags($userid, false);
    if ($flags && !empty($flags->locked)) {
        $flags->locked = 0;
        $assign->update_user_flags($flags);
    }
    $access->moodlelock = 0;
    $access->timemodified = time();
    $DB->update_record('local_paymentunlockassign_access', $access);
    local_paymentunlockassign_log_event('SUBMISSION_LOCK_RELEASED', [], $userid, $cm->id, 0);
    return false;
}

/**
 * Apply or release the submission lock for every student of one assignment.
 *
 * Used when an administrator saves the assignment settings and by the scheduled task.
 *
 * @param int $cmid Course module id of the assignment.
 * @return int Number of students locked by this plugin after the call.
 * @package local_paymentunlockassign
 */
function local_paymentunlockassign_sync_assignment_locks($cmid) {
    global $DB;

    $cm = get_coursemodule_from_id('assign', $cmid);
    if (!$cm) {
        return 0;
    }
    $settings = $DB->get_record('local_paymentunlockassign_settings', ['assignid' => $cm->id]);
    $userids = $DB->get_fieldset_select(
        'local_paymentunlockassign_access',
        'studentid',
        'assignid = :assignid AND moodlelock = 1',
        ['assignid' => $cm->id]
    );
    if ($settings && !empty($settings->enabled) && local_paymentunlockassign_is_enabled()) {
        $context = context_module::instance($cm->id);
        $students = get_enrolled_users($context, 'mod/assign:submit', 0, 'u.id', null, 0, 0, true);
        $userids = array_merge($userids, array_keys($students));
    }
    $locked = 0;
    foreach (array_unique(array_map('intval', $userids)) as $userid) {
        if (local_paymentunlockassign_sync_submission_lock($cm->id, $userid, $settings ?: false)) {
            $locked++;
        }
    }
    return $locked;
}

/**
 * Close the web service and mobile app submission paths for locked students.
 *
 * Moodle calls this before running any external function. For mod_assign functions
 * that name an assignment, the current user's submission lock is brought up to date
 * first, so Moodle's own submissions_open() check refuses a locked student. The call
 * itself is never replaced (always returns false).
 *
 * @param stdClass $externalfunctioninfo Function description from external_api.
 * @param array $params Validated parameters, in declaration order.
 * @return bool Always false.
 * @package local_paymentunlockassign
 */
function local_paymentunlockassign_override_webservice_execution($externalfunctioninfo, $params) {
    global $USER;

    if (empty($externalfunctioninfo->name) || strpos($externalfunctioninfo->name, 'mod_assign_') !== 0) {
        return false;
    }
    if (!isloggedin() || isguestuser() || empty($externalfunctioninfo->parameters_desc->keys)) {
        return false;
    }
    $keys = array_keys($externalfunctioninfo->parameters_desc->keys);
    if (count($keys) !== count($params)) {
        return false;
    }
    $named = array_combine($keys, array_values($params));
    $assignmentid = isset($named['assignmentid']) && is_scalar($named['assignmentid']) ? (int)$named['assignmentid'] : 0;
    if ($assignmentid <= 0) {
        return false;
    }
    $cm = get_coursemodule_from_instance('assign', $assignmentid);
    if ($cm) {
        local_paymentunlockassign_sync_submission_lock($cm->id, (int)$USER->id);
    }
    return false;
}
