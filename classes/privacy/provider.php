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
 * Privacy provider for local_paymentunlockassign.
 *
 * @package    local_paymentunlockassign
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_paymentunlockassign\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\writer;

/**
 * Privacy provider: describes, exports and deletes the access, payment, override and audit data this plugin stores.
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describe the personal data stored by this plugin.
     *
     * @param collection $collection The collection to add metadata to.
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(
            'local_paymentunlockassign_access',
            [
                'studentid'      => 'privacy:metadata:local_paymentunlockassign_access',
                'assignid'       => 'privacy:metadata:local_paymentunlockassign_access',
                'status'         => 'privacy:metadata:local_paymentunlockassign_access',
                'currentattempt' => 'privacy:metadata:local_paymentunlockassign_access',
                'unlockexpiry'   => 'privacy:metadata:local_paymentunlockassign_access',
                'moodlelock'     => 'privacy:metadata:local_paymentunlockassign_access',
            ],
            'privacy:metadata:local_paymentunlockassign_access'
        );

        $collection->add_database_table(
            'local_paymentunlockassign_payments',
            [
                'studentid'       => 'privacy:metadata:local_paymentunlockassign_payments',
                'assignid'        => 'privacy:metadata:local_paymentunlockassign_payments',
                'amount'          => 'privacy:metadata:local_paymentunlockassign_payments',
                'currency'        => 'privacy:metadata:local_paymentunlockassign_payments',
                'stripesessionid' => 'privacy:metadata:local_paymentunlockassign_payments',
                'status'          => 'privacy:metadata:local_paymentunlockassign_payments',
            ],
            'privacy:metadata:local_paymentunlockassign_payments'
        );

        $collection->add_database_table(
            'local_paymentunlockassign_overrides',
            [
                'studentid'    => 'privacy:metadata:local_paymentunlockassign_overrides:studentid',
                'assignid'     => 'privacy:metadata:local_paymentunlockassign_overrides:assignid',
                'adminid'      => 'privacy:metadata:local_paymentunlockassign_overrides:adminid',
                'overridetype' => 'privacy:metadata:local_paymentunlockassign_overrides:overridetype',
                'reason'       => 'privacy:metadata:local_paymentunlockassign_overrides:reason',
                'newexpiry'    => 'privacy:metadata:local_paymentunlockassign_overrides:newexpiry',
                'timecreated'  => 'privacy:metadata:local_paymentunlockassign_overrides:timecreated',
            ],
            'privacy:metadata:local_paymentunlockassign_overrides'
        );

        $collection->add_database_table(
            'local_paymentunlockassign_audit',
            [
                'userid'      => 'privacy:metadata:local_paymentunlockassign_audit',
                'studentid'   => 'privacy:metadata:local_paymentunlockassign_audit',
                'assignid'    => 'privacy:metadata:local_paymentunlockassign_audit',
                'eventtype'   => 'privacy:metadata:local_paymentunlockassign_audit',
                'eventdata'   => 'privacy:metadata:local_paymentunlockassign_audit',
                'timecreated' => 'privacy:metadata:local_paymentunlockassign_audit',
            ],
            'privacy:metadata:local_paymentunlockassign_audit'
        );

        $collection->add_external_location_link('stripe', [
            'studentid' => 'privacy:metadata:stripe:studentid',
            'assignid' => 'privacy:metadata:stripe:assignid',
            'courseid' => 'privacy:metadata:stripe:courseid',
        ], 'privacy:metadata:stripe');

        return $collection;
    }

    /**
     * Get the contexts that hold data for a user.
     *
     * All data is stored against the system context.
     *
     * @param int $userid The user ID.
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        if (self::user_has_data($userid)) {
            $contextlist->add_system_context();
        }
        return $contextlist;
    }

    /**
     * Whether any table of this plugin holds data about the user.
     *
     * @param int $userid
     * @return bool
     */
    protected static function user_has_data(int $userid): bool {
        global $DB;
        return $DB->record_exists('local_paymentunlockassign_access', ['studentid' => $userid])
            || $DB->record_exists('local_paymentunlockassign_payments', ['studentid' => $userid])
            || $DB->record_exists_select(
                'local_paymentunlockassign_overrides',
                'studentid = :s OR adminid = :a',
                ['s' => $userid, 'a' => $userid]
            )
            || $DB->record_exists_select(
                'local_paymentunlockassign_audit',
                'studentid = :s OR userid = :u',
                ['s' => $userid, 'u' => $userid]
            );
    }

    /**
     * Get the users who have data in a context.
     *
     * @param userlist $userlist The userlist to fill.
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if (!$context instanceof \context_system) {
            return;
        }
        $userlist->add_from_sql('studentid', 'SELECT studentid FROM {local_paymentunlockassign_access}', []);
        $userlist->add_from_sql('studentid', 'SELECT studentid FROM {local_paymentunlockassign_payments}', []);
        $userlist->add_from_sql('studentid', 'SELECT studentid FROM {local_paymentunlockassign_overrides}', []);
        $userlist->add_from_sql('adminid', 'SELECT adminid FROM {local_paymentunlockassign_overrides}', []);
        $userlist->add_from_sql(
            'studentid',
            'SELECT studentid FROM {local_paymentunlockassign_audit} WHERE studentid IS NOT NULL',
            []
        );
        $userlist->add_from_sql('userid', 'SELECT userid FROM {local_paymentunlockassign_audit} WHERE userid IS NOT NULL', []);
    }

    /**
     * Export a user's data for the approved contexts.
     *
     * @param approved_contextlist $contextlist The approved contexts.
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = (int)$contextlist->get_user()->id;
        $hassystem = false;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \context_system) {
                $hassystem = true;
            }
        }
        if (!$hassystem) {
            return;
        }
        $writer = writer::with_context(\context_system::instance());
        $subcontext = get_string('pluginname', 'local_paymentunlockassign');

        $access = $DB->get_records('local_paymentunlockassign_access', ['studentid' => $userid]);
        if ($access) {
            $writer->export_data([$subcontext, 'access'], (object)['records' => array_values($access)]);
        }

        $payments = $DB->get_records('local_paymentunlockassign_payments', ['studentid' => $userid]);
        if ($payments) {
            $writer->export_data([$subcontext, 'payments'], (object)['records' => array_values($payments)]);
        }

        $overrides = $DB->get_records_select(
            'local_paymentunlockassign_overrides',
            'studentid = :s OR adminid = :a',
            ['s' => $userid, 'a' => $userid],
            'timecreated ASC'
        );
        if ($overrides) {
            $records = [];
            foreach ($overrides as $override) {
                $records[] = (object)[
                    'studentid'    => $override->studentid,
                    'assignid'     => $override->assignid,
                    'adminid'      => $override->adminid,
                    'overridetype' => $override->overridetype,
                    'reason'       => $override->reason,
                    'newexpiry'    => $override->newexpiry ? transform::datetime($override->newexpiry) : null,
                    'timecreated'  => transform::datetime($override->timecreated),
                    'yourrole'     => ((int)$override->studentid === $userid) ? 'student' : 'administrator',
                ];
            }
            $writer->export_data([$subcontext, 'overrides'], (object)['records' => $records]);
        }

        $audit = $DB->get_records_select(
            'local_paymentunlockassign_audit',
            'studentid = :s OR userid = :u',
            ['s' => $userid, 'u' => $userid],
            'timecreated ASC'
        );
        if ($audit) {
            $writer->export_data([$subcontext, 'audit'], (object)['records' => array_values($audit)]);
        }
    }

    /**
     * Delete all users' data in a context.
     *
     * @param \context $context The context.
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if (!$context instanceof \context_system) {
            return;
        }
        $DB->delete_records('local_paymentunlockassign_access');
        $DB->delete_records('local_paymentunlockassign_payments');
        $DB->delete_records('local_paymentunlockassign_overrides');
        $DB->delete_records('local_paymentunlockassign_audit');
    }

    /**
     * Delete a user's data in the approved contexts.
     *
     * @param approved_contextlist $contextlist The approved contexts.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \context_system) {
                self::delete_users([(int)$contextlist->get_user()->id]);
            }
        }
    }

    /**
     * Delete the data of several users in a context.
     *
     * @param approved_userlist $userlist The approved users.
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        if (!$userlist->get_context() instanceof \context_system) {
            return;
        }
        self::delete_users($userlist->get_userids());
    }

    /**
     * Delete the given users' data.
     *
     * Records about a student are deleted. Where the user only acted as the
     * administrator (overrides) or the actor (audit), the record is kept for the
     * student it concerns and the user's id is removed from it.
     *
     * @param int[] $userids
     */
    protected static function delete_users(array $userids): void {
        global $DB;
        if (empty($userids)) {
            return;
        }
        [$insql, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);

        // Release the "Prevent submission changes" flags this plugin set, so deleting
        // the record of who set them cannot leave a student locked out for good.
        $locked = $DB->get_records_sql(
            "SELECT a.id, a.studentid, cm.instance
               FROM {local_paymentunlockassign_access} a
               JOIN {course_modules} cm ON cm.id = a.assignid
              WHERE a.moodlelock = 1 AND a.studentid $insql",
            $inparams
        );
        foreach ($locked as $row) {
            $DB->set_field('assign_user_flags', 'locked', 0, ['assignment' => $row->instance, 'userid' => $row->studentid]);
        }

        $DB->delete_records_select('local_paymentunlockassign_access', "studentid $insql", $inparams);
        $DB->delete_records_select('local_paymentunlockassign_payments', "studentid $insql", $inparams);
        $DB->delete_records_select('local_paymentunlockassign_overrides', "studentid $insql", $inparams);
        $DB->delete_records_select('local_paymentunlockassign_audit', "studentid $insql", $inparams);
        $DB->set_field_select('local_paymentunlockassign_overrides', 'adminid', 0, "adminid $insql", $inparams);
        $DB->set_field_select('local_paymentunlockassign_audit', 'userid', null, "userid $insql", $inparams);
    }
}
