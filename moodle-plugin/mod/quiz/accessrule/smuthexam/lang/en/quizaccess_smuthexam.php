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

defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'SmuthExam access rule';
$string['smuthexam_section'] = 'SmuthExam';
$string['requireapp'] = 'Require SmuthExam app';
$string['requireapp_help'] = 'If enabled, students can only attempt this quiz using the official SmuthExam browser application.';
$string['maxviolations'] = 'Max app exits allowed';
$string['violationaction'] = 'Action when limit reached';
$string['action_warn'] = 'Warn only';
$string['action_lock'] = 'Lock attempt';
$string['action_autosubmit'] = 'Auto-submit attempt';
$string['quizdescription'] = 'This quiz requires the SmuthExam application.';

$string['settings_general'] = 'General settings';
$string['settings_secrettoken'] = 'Secret token';
$string['settings_secrettoken_desc'] = 'Shared secret token embedded in the SmuthExam client User-Agent and headers.';
$string['settings_minappversion'] = 'Minimum app version';
$string['settings_minappversion_desc'] = 'Minimum allowed SmuthExam client version (e.g., 1.0). Leave empty to skip check.';
$string['settings_downloadurl_windows'] = 'Windows download URL';
$string['settings_downloadurl_windows_desc'] = 'Download URL for SmuthExam Windows installer (.exe).';
$string['settings_downloadurl_android'] = 'Android download URL';
$string['settings_downloadurl_android_desc'] = 'Download URL for SmuthExam Android package (.apk).';
$string['settings_defaults'] = 'Default quiz settings';
$string['settings_default_requireapp'] = 'Require SmuthExam by default';
$string['settings_default_requireapp_desc'] = 'Enable SmuthExam requirement by default for newly created quizzes.';
$string['settings_default_maxviolations'] = 'Default max app exits';
$string['settings_default_maxviolations_desc'] = 'Default maximum app exits before action is triggered (0 = unlimited).';
$string['settings_default_violationaction'] = 'Default action when limit reached';
$string['settings_default_violationaction_desc'] = 'Default action taken when a student exceeds the maximum app exits.';

$string['error_app_required'] = 'This quiz can only be accessed using the SmuthExam application.';
$string['error_outdated_version'] = 'Your SmuthExam application is outdated. Please update to the latest version.';
$string['error_token_not_configured'] = 'SmuthExam secret token has not been configured by the Moodle administrator.';
$string['error_invalid_token'] = 'SmuthExam token mismatch. Please update the client config file (.smb / config.json).';
$string['error_ws_blocked'] = 'This quiz cannot be accessed via Web Services or Moodle Mobile App. Please use SmuthExam.';
$string['view_download_page'] = 'Download SmuthExam';

$string['blocked_title'] = 'SmuthExam Required';
$string['blocked_minversion'] = 'Minimum required version: {$a}';
$string['blocked_download_heading'] = 'Download SmuthExam';
$string['blocked_guide'] = 'Install and open SmuthExam, then log in to access this quiz.';
$string['download_windows'] = 'Download for Windows (.exe)';
$string['download_android'] = 'Download for Android (.apk)';
$string['blocked_contact_admin'] = 'Please contact your IT administrator or proctor to obtain the SmuthExam installer.';
$string['back_to_quiz'] = 'Back to quiz';

$string['settings_graceperiod'] = 'Focus-loss grace period (seconds)';
$string['settings_graceperiod_desc'] = 'Ignore focus losses shorter than this number of seconds to prevent false positives.';
$string['settings_heartbeattimeout'] = 'Heartbeat timeout (seconds)';
$string['settings_heartbeattimeout_desc'] = 'Mark attempt as suspicious if no heartbeat is received within this many seconds.';
$string['error_attempt_locked'] = 'Your attempt has been locked due to exceeding the allowed app exits. Contact your proctor.';
$string['event_violation_logged'] = 'SmuthExam violation logged';
$string['event_violation_reset'] = 'SmuthExam violation lock reset';
$string['report_nav'] = 'SmuthExam Log';
$string['report_title'] = 'SmuthExam Violation Log';
$string['report_attempt'] = 'Attempt';
$string['report_violations'] = 'Exits';
$string['report_duration'] = 'Total duration';
$string['report_status'] = 'Status';
$string['report_heartbeat'] = 'Last heartbeat';
$string['report_export_csv'] = 'Export CSV';
$string['report_reset_btn'] = 'Reset / Unlock';
$string['report_reset_done'] = 'Attempt lock has been reset.';
$string['status_normal'] = 'Normal';
$string['status_locked'] = 'Locked';
$string['status_suspicious'] = 'Suspicious';
$string['privacy:metadata:quizaccess_smuthexam_log'] = 'Logs of client focus-loss violations during quiz attempts.';
$string['privacy:metadata:quizaccess_smuthexam_log:quizid'] = 'Quiz ID';
$string['privacy:metadata:quizaccess_smuthexam_log:attemptid'] = 'Attempt ID';
$string['privacy:metadata:quizaccess_smuthexam_log:userid'] = 'User ID';
$string['privacy:metadata:quizaccess_smuthexam_log:eventtype'] = 'Violation event type';
$string['privacy:metadata:quizaccess_smuthexam_log:duration'] = 'Duration outside the app in seconds';
$string['privacy:metadata:quizaccess_smuthexam_log:platform'] = 'Client platform';
$string['privacy:metadata:quizaccess_smuthexam_log:timecreated'] = 'Timestamp of the violation';

$string['settings_maxdeviceresets'] = 'Max device resets per attempt';
$string['settings_maxdeviceresets_desc'] = 'Maximum device resets allowed for teachers (0 = unlimited). Beyond this limit, only site managers can reset.';
$string['error_device_mismatch'] = 'This attempt is bound to another device. Please contact your proctor.';
$string['event_device_mismatch'] = 'SmuthExam device mismatch detected';
$string['event_device_reset'] = 'SmuthExam device binding reset';
$string['report_device'] = 'Device';
$string['report_resetdevice_btn'] = 'Reset Device';
$string['report_resetdevice_reason'] = 'Reason for device reset';
$string['report_resetdevice_also_unlock'] = 'Also unlock attempt';
$string['report_resetdevice_done'] = 'Device binding has been reset ({$a} attempt(s)).';
$string['report_resetdevice_limit'] = 'Device reset limit exceeded; only a Manager can reset this attempt.';
$string['reason_broken'] = 'Device broken / battery dead';
$string['reason_moved'] = 'Moved to another computer';
$string['reason_other'] = 'Other';

$string['exitpin'] = 'Per-quiz exit PIN (optional)';
$string['exitpin_help'] = 'Optional PIN to exit SmuthExam for this quiz. Stored as a bcrypt hash.';
$string['usequizkey'] = 'Use per-quiz derived token';
$string['dashboard_nav'] = 'SmuthExam Live Dashboard';
$string['dashboard_title'] = 'SmuthExam Live Monitoring';
$string['broadcast_label'] = 'Broadcast announcement to active students';
$string['broadcast_placeholder'] = 'Example: 10 minutes remaining...';
$string['broadcast_send'] = 'Send Broadcast';
$string['broadcast_sent'] = 'Broadcast sent.';
$string['notify_locked_subject'] = 'SmuthExam Alert: {$a} attempt locked';
$string['notify_locked_body'] = 'Student {$a} exceeded the maximum app exits and their attempt has been locked.';
$string['notify_suspicious_subject'] = 'SmuthExam Alert: {$a} flagged suspicious';
$string['notify_suspicious_body'] = 'Student {$a} missed client heartbeats and was flagged suspicious.';
$string['configgen_title'] = 'SmuthExam Config Generator (.smb)';
$string['configgen_refresh'] = 'Update Preview';
$string['configgen_download'] = 'Download .smb Config';

$string['settings_logretentiondays'] = 'Log retention (days)';
$string['settings_logretentiondays_desc'] = 'Automatically delete violation and device logs older than this many days (0 = keep forever).';
$string['task_cleanup_logs'] = 'Clean up old SmuthExam logs';
$string['allowedips'] = 'Allowed IP addresses / subnets (optional)';
$string['allowedips_help'] = 'Comma-separated list of IP addresses or CIDR subnets allowed to access this quiz.';
$string['error_seb_conflict'] = 'Cannot enable SmuthExam while Safe Exam Browser (SEB) is active on the same quiz.';
$string['error_ip_not_allowed'] = 'Access denied from your current IP address/network.';
$string['report_stats'] = 'Summary: {$a->attempts} attempts | {$a->violations} total exits (avg {$a->avg}) | {$a->locked} locked | {$a->suspicious} suspicious';
$string['course_overview_nav'] = 'SmuthExam Monitoring';
$string['course_overview_title'] = 'SmuthExam Quizzes in This Course';
$string['course_overview_all'] = 'All Courses (SmuthExam Monitoring)';
$string['course_overview_empty'] = 'No quizzes in this course currently require SmuthExam.';
$string['mintime'] = 'Minimum time before submit';
$string['mintime_help'] = 'Set the minimum duration a student must spend on the quiz before the "Submit all and finish" button becomes active. Leave disabled for no minimum duration.';
$string['mintimedescription'] = 'Minimum attempt duration before submission: {$a}.';
$string['error_negative'] = 'Minimum time cannot be negative.';
$string['error_exceedstimelimit'] = 'Minimum time before submit must be less than the quiz time limit.';
$string['lockedmessage'] = 'You cannot submit this quiz yet. Minimum working time remaining:';
$string['unlockedmessage'] = 'Minimum working time has been reached. You may now submit your quiz.';
$string['waitlabel'] = 'Wait';
$string['settings_sha256_windows'] = 'Windows SHA-256 hash (optional)';
$string['settings_sha256_windows_desc'] = '64-character SHA-256 checksum of smuthexam.exe to verify auto-update integrity.';
$string['settings_sha256_android'] = 'Android SHA-256 hash (optional)';
$string['settings_sha256_android_desc'] = '64-character SHA-256 checksum of smuthexam.apk to verify auto-update integrity.';
