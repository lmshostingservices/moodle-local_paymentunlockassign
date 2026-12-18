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
 * English language strings for local_paymentunlockassign.
 *
 * @package    local_paymentunlockassign
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['actions'] = 'Actions';
$string['already_reopened'] = 'Your assignment is currently unlocked and active until {$a}. You do not need to pay again.';
$string['already_submitted'] = 'You have already submitted this assessment.';
$string['amount'] = 'Amount';
$string['approval_granted'] = 'Approval';
$string['assignment'] = 'Assignment';
$string['assignment_locked_notice'] = 'This assignment is locked. Pay to reopen it and submit your work.';
$string['assignment_status'] = 'Assignment Status';
$string['attempt1_fee'] = 'Attempt 1 Fee';
$string['attempt2_fee'] = 'Attempt 2 Fee';
$string['attempt3_approval'] = 'Requires admin approval before payment';
$string['attempt3_approval_msg'] = 'Your next attempt requires admin approval. Please contact your teacher.';
$string['attempt3_blocked'] = 'Blocked (no further attempts)';
$string['attempt3_blocked_msg'] = 'Further attempts are blocked. Please contact your teacher.';
$string['attempt_label'] = 'Attempt {$a}';
$string['attempt_number'] = 'Attempt';
$string['audit_assignid'] = 'Assignment ID';
$string['audit_studentid'] = 'Student ID';
$string['configure_assignment'] = 'Configure Assignment';
$string['course'] = 'Course';
$string['currency'] = 'Currency';
$string['current_attempt'] = 'Attempt #';
$string['data'] = 'Data';
$string['edit'] = 'Edit';
$string['enabled'] = 'Enabled';
$string['error_stripe'] = 'Stripe error: {$a}';
$string['error_stripe_connect'] = 'Failed to connect to Stripe. Please try again later.';
$string['error_stripe_not_configured'] = 'Stripe is not configured. Contact your administrator.';
$string['error_stripe_unknown'] = 'Unknown Stripe error';
$string['event'] = 'Event';
$string['extra_days'] = 'Extra Days';
$string['fee_amount'] = 'Fee';
$string['fee_attempt3_approval'] = 'Requires admin approval';
$string['fee_attempt3_blocked'] = 'Blocked';
$string['fee_display'] = '{$a->currency} ${$a->amount}';
$string['fee_label'] = 'Fee: {$a}';
$string['fee_rules_heading'] = 'Late Submission Fees';
$string['form_attempt1_fee'] = 'Attempt 1 fee ({$a})';
$string['form_attempt2_fee'] = 'Attempt 2 fee ({$a})';
$string['form_attempt3_policy'] = 'Attempt 3+ policy';
$string['form_reopen_days'] = 'Reopen duration (days)';
$string['hide_passing'] = 'Hide button for students who have passed';
$string['hide_passing_desc'] = 'When ticked, the "Reopen Assignment" payment button will not be shown to students who have already achieved a passing grade on this assignment. Recommended: keep this ticked to avoid confusing students who have already passed.';
$string['invoice'] = 'Invoice';
$string['lock_date'] = 'Lock Date';
$string['lock_date_custom'] = 'Custom lock date override';
$string['lock_date_custom_desc'] = 'Set a specific date to lock the assignment. When set, this overrides the Lock Date Source above. Leave empty to use the Lock Date Source setting instead.';
$string['lock_date_source'] = 'Lock Date Source';
$string['lock_date_source_cutoffdate'] = 'Cut-off date (recommended)';
$string['lock_date_source_desc'] = 'Which assignment date triggers the lock when no custom lock date is set. Cut-off date is the hard deadline in Moodle; due date is the soft deadline. Falls back to due date if the assignment has no cut-off configured.';
$string['lock_date_source_duedate'] = 'Due date';
$string['manage'] = 'Manage Payment Unlock';
$string['manage_desc'] = 'Configure per-assignment payment unlock settings, view student access, payments, and overrides.';
$string['no_payment_history'] = 'No previous payments.';
$string['noaccess'] = 'No student access records found.';
$string['noassignments'] = 'No assignments found in any course. Create an assignment in Moodle first.';
$string['noaudit'] = 'No audit events yet.';
$string['nopayments'] = 'No successful payments yet.';
$string['not_configured'] = 'Payment unlock is not configured for this assignment.';
$string['notactive_creds_missing'] = 'Configure credentials first.';
$string['notactive_creds_missing_desc'] = 'Your Site ID and/or API key are not yet saved for this plugin. Enter the Site ID and API key from your lms-labs.com dashboard in the plugin settings.';
$string['notactive_creds_ok'] = 'Credentials are configured.';
$string['notactive_creds_ok_desc'] = 'The Site ID and API key are set. Review the settings if this message persists.';
$string['notactive_docs_link'] = 'lms-labs.com: Payment Unlock Assignment';
$string['notactive_footer'] = 'If you believe the plugin is already unlocked, the activation server may be temporarily unreachable. Please wait a few minutes and try again, or contact support at lms-labs.com.';
$string['notactive_heading'] = 'Payment Unlock is not active on this site';
$string['notactive_intro'] = 'This plugin requires a one-time activation using 1,000 LMS Labs credits. Complete the two steps below to activate it.';
$string['notactive_settings_link'] = 'Go to plugin settings';
$string['notactive_unlock'] = 'Unlock the plugin with 1,000 LMS Labs credits.';
$string['notactive_unlock_desc'] = 'On the plugin page at lms-labs.com, click Unlock Plugin, enter your Site ID and API key, and confirm. The Manage page becomes available as soon as the unlock is processed.';
$string['override'] = 'Override';
$string['override_approve'] = 'Approve Attempt';
$string['override_confirm_apply'] = 'Apply';
$string['override_confirm_approve'] = 'Approve another attempt for {$a} and reopen the assignment?';
$string['override_confirm_extend'] = 'Extend the unlock for {$a} by 7 days?';
$string['override_confirm_lock'] = 'Lock this assignment for {$a} now? They will not be able to submit until they pay or are reopened.';
$string['override_confirm_reopen'] = 'Reopen this assignment for {$a} without a fee?';
$string['override_confirm_title'] = 'Apply override';
$string['override_default_reason'] = 'Admin override';
$string['override_extend'] = 'Extend Expiry';
$string['override_lock'] = 'Lock Immediately';
$string['override_reason'] = 'Reason';
$string['override_reopen'] = 'Reopen (Waive Fee)';
$string['override_saved'] = 'Override applied successfully.';
$string['paid_at'] = 'Paid At';
$string['pay_now'] = 'Pay & Unlock Now';
$string['payment_cancelled'] = 'Payment was cancelled. No charge was made.';
$string['payment_history'] = 'Payment History';
$string['payment_required'] = 'Payment Required to Reopen';
$string['payment_success'] = 'Payment successful! Your assignment has been unlocked. You can now submit your work.';
$string['payments_count'] = '{$a} payments';
$string['plugin_globally_disabled'] = 'Payment unlock is currently disabled by the site administrator.';
$string['plugin_not_unlocked'] = 'This plugin requires an active LMS Labs subscription. Please contact your administrator.';
$string['plugindesc'] = 'Payment Unlock Assignment allows RTOs and training organisations to charge students a fee to reopen a closed or past-due assignment submission window — for example, when a student submits late and needs to pay a resubmission fee.

Teachers configure a per-assignment fee schedule (Attempt 1 fee and Attempt 2 fee), a reopen duration in days, and the currency. When a student\'s submission window has closed, they see a payment button on the assignment page. Clicking it initiates a Stripe checkout session; on successful payment, the assignment is automatically reopened for the configured number of days and the student can submit immediately.

Stripe webhook integration confirms payments in real time so reopening is instant. Administrators configure the Stripe secret key, webhook endpoint secret, default fees, currency, and reopen duration at the site level, with per-assignment overrides available. The plugin reads LMS Labs API credentials from Central Config if installed.';
$string['pluginname'] = 'Payment Unlock Assignment';
$string['privacy:metadata:local_paymentunlockassign_access'] = 'Stores student assignment access status and attempt information.';
$string['privacy:metadata:local_paymentunlockassign_audit'] = 'Stores audit log events related to student assignment access.';
$string['privacy:metadata:local_paymentunlockassign_overrides'] = 'Stores the manual overrides administrators apply to a student\'s access (reopen, extend, lock, approve).';
$string['privacy:metadata:local_paymentunlockassign_overrides:adminid'] = 'The administrator who applied the override.';
$string['privacy:metadata:local_paymentunlockassign_overrides:assignid'] = 'The assignment the override applies to.';
$string['privacy:metadata:local_paymentunlockassign_overrides:newexpiry'] = 'The new unlock expiry date set by the override.';
$string['privacy:metadata:local_paymentunlockassign_overrides:overridetype'] = 'The type of override (reopen, extend, lock or approve).';
$string['privacy:metadata:local_paymentunlockassign_overrides:reason'] = 'The reason given for the override.';
$string['privacy:metadata:local_paymentunlockassign_overrides:studentid'] = 'The student the override applies to.';
$string['privacy:metadata:local_paymentunlockassign_overrides:timecreated'] = 'When the override was applied.';
$string['privacy:metadata:local_paymentunlockassign_payments'] = 'Stores payment records for late submission unlock fees.';
$string['privacy:metadata:stripe'] = 'When a student pays to reopen an assignment, a Stripe Checkout session is created. Stripe processes the payment; the student enters their payment details on Stripe, not on this site.';
$string['privacy:metadata:stripe:assignid'] = 'The assignment being reopened, sent as payment metadata.';
$string['privacy:metadata:stripe:courseid'] = 'The course of the assignment, sent as payment metadata.';
$string['privacy:metadata:stripe:studentid'] = 'The Moodle user ID of the student paying, sent as payment metadata.';
$string['reopen_assignment'] = 'Reopen Assignment';
$string['reopen_days'] = 'Reopen Days';
$string['reopen_expires'] = 'Your access expires: {$a}';
$string['return_to_assignment'] = 'Return to Assignment';
$string['save'] = 'Save Settings';
$string['saved'] = 'Settings saved.';
$string['settings_apikey'] = 'LMS Labs API key';
$string['settings_apikey_desc'] = 'Your LMS Labs API key (used if Central Config is not installed).';
$string['settings_attempt1_fee'] = 'Default Attempt 1 Fee';
$string['settings_attempt1_fee_desc'] = 'Default fee in dollars for the first late-submission reopen attempt.';
$string['settings_attempt2_fee'] = 'Default Attempt 2 Fee';
$string['settings_attempt2_fee_desc'] = 'Default fee in dollars for the second late-submission reopen attempt.';
$string['settings_attempt3_mode'] = 'Attempt 3 Policy';
$string['settings_attempt3_mode_desc'] = 'What happens on a third late-submission attempt.';
$string['settings_currency'] = 'Default Currency';
$string['settings_currency_desc'] = 'Default currency for all payments (e.g. AUD, USD, NZD).';
$string['settings_defaults_heading'] = 'Default payment settings';
$string['settings_defaults_heading_desc'] = 'These defaults apply to new assignments. You can change them per assignment on the Manage page.';
$string['settings_enabled'] = 'Enable Payment Unlock (Global)';
$string['settings_enabled_desc'] = 'When ticked, the payment unlock feature is active across all assignments where it has been enabled in the Manage page. <strong>Untick to instantly pause the entire plugin site-wide</strong> — no payment prompts will appear to students, and all assignments will behave as standard Moodle™ assignments. Individual assignment settings are preserved and will resume when you re-enable this toggle.';
$string['settings_heading'] = 'Payment Unlock Assignment Settings';
$string['settings_heading_desc'] = 'If Central Config (local_aiconfig) is installed, its Site ID and API key are used automatically. The fields below are only needed when Central Config is not installed.';
$string['settings_notify_email'] = 'Notification From Email';
$string['settings_notify_email_desc'] = 'Email address used as the sender for student reminder emails.';
$string['settings_reopen_days'] = 'Default Reopen Duration (Days)';
$string['settings_reopen_days_desc'] = 'How many days the assignment is reopened after a successful payment.';
$string['settings_siteid'] = 'LMS Labs Site ID';
$string['settings_siteid_desc'] = 'Your LMS Labs Site ID (used if Central Config is not installed).';
$string['settings_stripe_heading'] = 'Stripe settings';
$string['settings_stripe_heading_desc'] = 'Enter your Stripe keys. They are used to take student payments for late submission reopens.';
$string['settings_stripe_secret'] = 'Stripe Secret Key';
$string['settings_stripe_secret_desc'] = 'Your Stripe secret key (sk_live_... or sk_test_...).';
$string['settings_stripe_webhook_secret'] = 'Stripe Webhook Secret';
$string['settings_stripe_webhook_secret_desc'] = 'Stripe webhook endpoint signing secret (whsec_...). Create a webhook in your Stripe dashboard pointing to: {$a}';
$string['status'] = 'Status';
$string['status_available'] = 'Open for submission';
$string['status_locked'] = 'Locked';
$string['status_reopened'] = 'Unlocked (active)';
$string['status_submitted'] = 'Submitted';
$string['stripe_product_name'] = 'Late submission unlock - attempt {$a}';
$string['stripe_session'] = 'Stripe Session';
$string['student'] = 'Student';
$string['student_page_title'] = 'Assignment Late Submission Unlock';
$string['tab_access'] = 'Student Access';
$string['tab_assignments'] = 'Assignments';
$string['tab_audit'] = 'Audit Log';
$string['tab_payments'] = 'Payments';
$string['task_sync_locks'] = 'Apply payment unlock submission locks';
$string['time'] = 'Time';
$string['unlock_duration'] = 'Unlocked for {$a} days after payment.';
$string['unlock_expiry'] = 'Unlock Expiry';
$string['unlock_not_active'] = 'Payment Unlock is not active on this site. Please contact your administrator.';
$string['webhook_error_json'] = 'Invalid JSON';
$string['webhook_error_metadata'] = 'Missing metadata';
$string['webhook_error_nosecret'] = 'Webhook secret not configured';
$string['webhook_error_signature'] = 'Invalid signature';
$string['webhook_note_notfound'] = 'Payment record not found, ignoring';
$string['webhook_note_processed'] = 'Already processed';
$string['webhook_note_unpaid'] = 'Payment not completed, not unlocking';
