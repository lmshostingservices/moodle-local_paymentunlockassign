<?php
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

namespace local_paymentunlockassign\task;

/**
 * Keeps Moodle's "Prevent submission changes" flag in step with the payment lock.
 *
 * Submission paths are also checked the moment a student uses them, so this task only
 * makes the grading table show the lock soon after the lock date passes, and releases
 * the flags the plugin set when it is turned off for an assignment or for the site.
 *
 * @package    local_paymentunlockassign
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync_locks extends \core\task\scheduled_task {
    /**
     * Task name shown to administrators.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task_sync_locks', 'local_paymentunlockassign');
    }

    /**
     * Run the task.
     */
    public function execute() {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/local/paymentunlockassign/lib.php');

        $cmids = $DB->get_fieldset_select('local_paymentunlockassign_settings', 'assignid', 'enabled = 1');
        $cmids = array_merge($cmids, $DB->get_fieldset_select(
            'local_paymentunlockassign_access',
            'DISTINCT assignid',
            'moodlelock = 1'
        ));
        foreach (array_unique(array_map('intval', $cmids)) as $cmid) {
            $locked = local_paymentunlockassign_sync_assignment_locks($cmid);
            mtrace("Assignment cmid {$cmid}: {$locked} student(s) locked.");
        }
    }
}
