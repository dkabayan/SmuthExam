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

// Support Moodle 4.1 (access_rule_base) & 4.2+ (mod_quiz\local\access_rule_base).
if (class_exists('\mod_quiz\local\access_rule_base')) {
    class_alias('\mod_quiz\local\access_rule_base', 'quizaccess_smuthexam_base');
} else {
    require_once($CFG->dirroot . '/mod/quiz/accessrule/accessrulebase.php');
    class_alias('quiz_access_rule_base', 'quizaccess_smuthexam_base');
}

/**
 * Access rule for SmuthExam client enforcement.
 */
class quizaccess_smuthexam extends quizaccess_smuthexam_base {

    /**
     * Create rule instance if enabled for the quiz.
     *
     * @param quiz $quizobj
     * @param int $timenow
     * @param bool $canignoretimelimits
     * @return self|null
     */
    public static function make($quizobj, $timenow, $canignoretimelimits) {
        $quiz = $quizobj->get_quiz();
        $hasapp = !empty($quiz->smuthexam_requireapp);
        $hasmintime = !empty($quiz->smuthexam_mintime) && (int)$quiz->smuthexam_mintime > 0;
        if (!$hasapp && !$hasmintime) {
            return null;
        }
        return new self($quizobj, $timenow);
    }

    /**
     * Add fields to the quiz settings form.
     *
     * @param mod_quiz_mod_form $quizform
     * @param MoodleQuickForm $mform
     */
    public static function add_settings_form_fields($quizform, $mform) {
        $mform->addElement('header', 'smuthexamheader', get_string('smuthexam_section', 'quizaccess_smuthexam'));

        $defaultrequire = (int)get_config('quizaccess_smuthexam', 'default_requireapp');
        $defaultmax = (int)get_config('quizaccess_smuthexam', 'default_maxviolations');
        $defaultaction = get_config('quizaccess_smuthexam', 'default_violationaction') ?: 'warn';

        $mform->addElement(
            'selectyesno',
            'smuthexam_requireapp',
            get_string('requireapp', 'quizaccess_smuthexam')
        );
        $mform->addHelpButton('smuthexam_requireapp', 'requireapp', 'quizaccess_smuthexam');
        $mform->setDefault('smuthexam_requireapp', $defaultrequire);

        $mform->addElement(
            'text',
            'smuthexam_maxviolations',
            get_string('maxviolations', 'quizaccess_smuthexam'),
            ['size' => 4]
        );
        $mform->setType('smuthexam_maxviolations', PARAM_INT);
        $mform->setDefault('smuthexam_maxviolations', $defaultmax);
        $mform->hideIf('smuthexam_maxviolations', 'smuthexam_requireapp', 'eq', 0);

        $actions = [
            'warn'       => get_string('action_warn', 'quizaccess_smuthexam'),
            'lock'       => get_string('action_lock', 'quizaccess_smuthexam'),
            'autosubmit' => get_string('action_autosubmit', 'quizaccess_smuthexam'),
        ];
        $mform->addElement(
            'select',
            'smuthexam_violationaction',
            get_string('violationaction', 'quizaccess_smuthexam'),
            $actions
        );
        $mform->setDefault('smuthexam_violationaction', $defaultaction);
        $mform->hideIf('smuthexam_violationaction', 'smuthexam_requireapp', 'eq', 0);

        $mform->addElement(
            'passwordunmask',
            'smuthexam_exitpin',
            get_string('exitpin', 'quizaccess_smuthexam')
        );
        $mform->setType('smuthexam_exitpin', PARAM_TEXT);
        $mform->addHelpButton('smuthexam_exitpin', 'exitpin', 'quizaccess_smuthexam');
        $mform->hideIf('smuthexam_exitpin', 'smuthexam_requireapp', 'eq', 0);

        $mform->addElement(
            'selectyesno',
            'smuthexam_usequizkey',
            get_string('usequizkey', 'quizaccess_smuthexam')
        );
        $mform->setDefault('smuthexam_usequizkey', 0);
        $mform->hideIf('smuthexam_usequizkey', 'smuthexam_requireapp', 'eq', 0);

        $mform->addElement(
            'text',
            'smuthexam_allowedips',
            get_string('allowedips', 'quizaccess_smuthexam'),
            ['size' => 40]
        );
        $mform->setType('smuthexam_allowedips', PARAM_TEXT);
        $mform->addHelpButton('smuthexam_allowedips', 'allowedips', 'quizaccess_smuthexam');
        $mform->hideIf('smuthexam_allowedips', 'smuthexam_requireapp', 'eq', 0);

        $mform->addElement(
            'duration',
            'smuthexam_mintime',
            get_string('mintime', 'quizaccess_smuthexam'),
            ['optional' => true, 'defaultunit' => MINSECS]
        );
        $mform->addHelpButton('smuthexam_mintime', 'mintime', 'quizaccess_smuthexam');
    }

    /**
     * Validate quiz settings form (FR-42: warn if SEB and SmuthExam are enabled together).
     *
     * @param array $errors
     * @param array $data
     * @param array $files
     * @param mod_quiz_mod_form $quizform
     * @return array
     */
    public static function validate_settings_form_fields(array $errors, array $data, $files, $quizform) {
        if (!empty($data['smuthexam_requireapp']) && !empty($data['seb_requiresafeexambrowser'])) {
            $errors['smuthexam_requireapp'] = get_string('error_seb_conflict', 'quizaccess_smuthexam');
        }
        if (!empty($data['smuthexam_mintime'])) {
            $mintime = (int)$data['smuthexam_mintime'];
            if ($mintime < 0) {
                $errors['smuthexam_mintime'] = get_string('error_negative', 'quizaccess_smuthexam');
            } else if (!empty($data['timelimit']) && $mintime >= (int)$data['timelimit']) {
                $errors['smuthexam_mintime'] = get_string('error_exceedstimelimit', 'quizaccess_smuthexam');
            }
        }
        return $errors;
    }

    /**
     * Save per-quiz settings.
     *
     * @param stdClass $quiz
     */
    public static function save_settings($quiz) {
        global $DB;

        $requireapp = empty($quiz->smuthexam_requireapp) ? 0 : 1;
        $mintime = max(0, (int)($quiz->smuthexam_mintime ?? 0));
        $record = $DB->get_record('quizaccess_smuthexam', ['quizid' => $quiz->id]);

        if (!$requireapp && $mintime <= 0) {
            if ($record) {
                $DB->delete_records('quizaccess_smuthexam', ['quizid' => $quiz->id]);
            }
            return;
        }

        $secrettoken = (string)get_config('quizaccess_smuthexam', 'secrettoken');
        $quizkey = null;
        if ($requireapp && !empty($quiz->smuthexam_usequizkey) && $secrettoken !== '') {
            $quizkey = substr(hash_hmac('sha256', (string)$quiz->id, $secrettoken), 0, 32);
        }

        $exitpinhash = $record ? $record->exitpinhash : null;
        if ($requireapp && !empty($quiz->smuthexam_exitpin)) {
            $exitpinhash = password_hash(trim((string)$quiz->smuthexam_exitpin), PASSWORD_BCRYPT);
        }

        $data = (object)[
            'quizid'          => $quiz->id,
            'requireapp'      => $requireapp,
            'maxviolations'   => max(0, (int)($quiz->smuthexam_maxviolations ?? 0)),
            'violationaction' => in_array($quiz->smuthexam_violationaction ?? 'warn', ['warn', 'lock', 'autosubmit'], true)
                ? $quiz->smuthexam_violationaction
                : 'warn',
            'quizkey'         => $quizkey,
            'exitpinhash'     => $exitpinhash,
            'allowedips'      => substr(trim((string)($quiz->smuthexam_allowedips ?? '')), 0, 255),
            'mintime'         => $mintime,
        ];

        if ($record) {
            $data->id = $record->id;
            $DB->update_record('quizaccess_smuthexam', $data);
        } else {
            $DB->insert_record('quizaccess_smuthexam', $data);
        }
    }

    /**
     * Delete per-quiz settings when quiz is deleted.
     *
     * @param stdClass $quiz
     */
    public static function delete_settings($quiz) {
        global $DB;
        $DB->delete_records('quizaccess_smuthexam', ['quizid' => $quiz->id]);
    }

    /**
     * SQL fragment to load quiz settings.
     *
     * @param int $quizid
     * @return array
     */
    public static function get_settings_sql($quizid) {
        return [
            'smuthexam.requireapp AS smuthexam_requireapp, ' .
            'smuthexam.maxviolations AS smuthexam_maxviolations, ' .
            'smuthexam.violationaction AS smuthexam_violationaction, ' .
            'smuthexam.quizkey AS smuthexam_quizkey, ' .
            'smuthexam.exitpinhash AS smuthexam_exitpinhash, ' .
            'smuthexam.allowedips AS smuthexam_allowedips, ' .
            'smuthexam.mintime AS smuthexam_mintime, ' .
            'CASE WHEN smuthexam.quizkey IS NOT NULL AND smuthexam.quizkey <> \'\' THEN 1 ELSE 0 END AS smuthexam_usequizkey',
            'LEFT JOIN {quizaccess_smuthexam} smuthexam ON smuthexam.quizid = quiz.id',
            [],
        ];
    }

    /**
     * Information shown on quiz view page (plus proctor quick links).
     *
     * @return array
     */
    public function description() {
        $lines = [];
        if (!empty($this->quiz->smuthexam_requireapp)) {
            $lines[] = get_string('quizdescription', 'quizaccess_smuthexam');
        }
        $mintime = isset($this->quiz->smuthexam_mintime) ? (int)$this->quiz->smuthexam_mintime : 0;
        if ($mintime > 0) {
            $lines[] = get_string('mintimedescription', 'quizaccess_smuthexam', format_time($mintime));
        }
        $context = $this->quizobj->get_context();
        if (!empty($this->quiz->smuthexam_requireapp) && has_capability('quizaccess/smuthexam:viewreport', $context)) {
            $cmid = $this->quizobj->get_cmid();
            $dashurl = new moodle_url('/mod/quiz/accessrule/smuthexam/dashboard.php', ['id' => $cmid]);
            $repurl = new moodle_url('/mod/quiz/accessrule/smuthexam/report.php', ['id' => $cmid]);
            $lines[] = html_writer::div(
                html_writer::link($dashurl, get_string('dashboard_nav', 'quizaccess_smuthexam'), ['class' => 'btn btn-sm btn-primary mr-2']) . ' ' .
                html_writer::link($repurl, get_string('report_nav', 'quizaccess_smuthexam'), ['class' => 'btn btn-sm btn-secondary']),
                'mt-2'
            );
        }
        return $lines;
    }

    /**
     * Enforce SmuthExam client check on quiz view, attempt, summary, processattempt, review, and WS.
     *
     * @return string|false
     */
    public function prevent_access() {
        if (empty($this->quiz->smuthexam_requireapp)) {
            return false;
        }
        $context = $this->quizobj->get_context();
        if (has_capability('mod/quiz:preview', $context) && !self::is_viewing_as_student()) {
            // Teachers/admins with preview capability bypass client lock only when not previewing as student.
            return false;
        }

        $clientinfo = null;
        $validation = self::validate_client_request($clientinfo);
        if ($validation === true) {
            // IP / subnet restriction check (FR-44).
            $allowedips = trim((string)($this->quiz->smuthexam_allowedips ?? ''));
            if ($allowedips !== '' && !address_in_subnet(getremoteaddr(), $allowedips)) {
                return get_string('error_ip_not_allowed', 'quizaccess_smuthexam');
            }

            // Check lock state and device binding for active attempt.
            global $DB, $USER;
            $attemptid = optional_param('attempt', 0, PARAM_INT);
            $attempt = null;
            if ($attemptid > 0) {
                $attempt = $DB->get_record('quiz_attempts', ['id' => $attemptid, 'quiz' => $this->quiz->id, 'userid' => $USER->id]);
            } else {
                $attempt = $DB->get_record('quiz_attempts', ['quiz' => $this->quiz->id, 'userid' => $USER->id, 'state' => 'inprogress']);
            }

            if ($attempt) {
                $state = $DB->get_record('quizaccess_smuthexam_state', ['attemptid' => $attempt->id]);
                if ($state && !empty($state->locked)) {
                    return get_string('error_attempt_locked', 'quizaccess_smuthexam');
                }
                if ($state && $attempt->state === 'inprogress') {
                    $state->lastheartbeat = time();
                    $state->timemodified = $state->lastheartbeat;
                    $DB->update_record('quizaccess_smuthexam_state', $state);
                }

                // Device binding check (FR-28).
                $deviceid = $clientinfo['deviceid'] ?? '';
                if ($deviceid !== '') {
                    $now = time();
                    if (!$state) {
                        $state = (object)[
                            'attemptid'      => $attempt->id,
                            'violationcount' => 0,
                            'locked'         => 0,
                            'suspicious'     => 0,
                            'deviceid'       => $deviceid,
                            'platform'       => $clientinfo['platform'] ?? '',
                            'appversion'     => $clientinfo['version'] ?? '',
                            'resetcount'     => 0,
                            'lastheartbeat'  => $now,
                            'timemodified'   => $now,
                        ];
                        $DB->insert_record('quizaccess_smuthexam_state', $state);
                        $DB->insert_record('quizaccess_smuthexam_devicelog', (object)[
                            'attemptid'   => $attempt->id,
                            'userid'      => $USER->id,
                            'action'      => 'bind',
                            'deviceid'    => $deviceid,
                            'platform'    => $clientinfo['platform'] ?? '',
                            'appversion'  => $clientinfo['version'] ?? '',
                            'timecreated' => $now,
                        ]);
                    } else if (empty($state->deviceid)) {
                        $state->deviceid = $deviceid;
                        $state->platform = $clientinfo['platform'] ?? '';
                        $state->appversion = $clientinfo['version'] ?? '';
                        $state->timemodified = $now;
                        $DB->update_record('quizaccess_smuthexam_state', $state);
                        $DB->insert_record('quizaccess_smuthexam_devicelog', (object)[
                            'attemptid'   => $attempt->id,
                            'userid'      => $USER->id,
                            'action'      => 'bind',
                            'deviceid'    => $deviceid,
                            'platform'    => $clientinfo['platform'] ?? '',
                            'appversion'  => $clientinfo['version'] ?? '',
                            'timecreated' => $now,
                        ]);
                    } else if (!hash_equals((string)$state->deviceid, $deviceid)) {
                        $logid = $DB->insert_record('quizaccess_smuthexam_devicelog', (object)[
                            'attemptid'   => $attempt->id,
                            'userid'      => $USER->id,
                            'action'      => 'mismatch',
                            'deviceid'    => $deviceid,
                            'platform'    => $clientinfo['platform'] ?? '',
                            'appversion'  => $clientinfo['version'] ?? '',
                            'timecreated' => $now,
                        ]);
                        $event = \quizaccess_smuthexam\event\device_mismatch::create([
                            'objectid' => $logid,
                            'context'  => $context,
                            'other'    => ['attemptid' => $attempt->id],
                        ]);
                        $event->trigger();
                        return get_string('error_device_mismatch', 'quizaccess_smuthexam');
                    }
                }
            }
            return false;
        }

        // Reject Web Service / Moodle Mobile App calls cleanly with message.
        if (defined('WS_SERVER') && WS_SERVER) {
            return get_string('error_ws_blocked', 'quizaccess_smuthexam');
        }

        $cmid = $this->quizobj->get_cmid();
        $blockedurl = new moodle_url('/mod/quiz/accessrule/smuthexam/blocked.php', [
            'id'     => $cmid,
            'reason' => $validation,
        ]);

        if ($validation === 'outdated_version') {
            return get_string('error_outdated_version', 'quizaccess_smuthexam') . ' ' .
                html_writer::link($blockedurl, get_string('view_download_page', 'quizaccess_smuthexam'));
        }

        if ($validation === 'token_not_configured') {
            return get_string('error_token_not_configured', 'quizaccess_smuthexam');
        }

        if ($validation === 'invalid_token') {
            return get_string('error_invalid_token', 'quizaccess_smuthexam') . ' ' .
                html_writer::link($blockedurl, get_string('view_download_page', 'quizaccess_smuthexam'));
        }

        return get_string('error_app_required', 'quizaccess_smuthexam') . ' ' .
            html_writer::link($blockedurl, get_string('view_download_page', 'quizaccess_smuthexam'));
    }

    /**
     * Validate current HTTP request against secret token and minimum app version.
     *
     * @param array|null $clientinfo Populated with version, deviceid, platform on success.
     * @return true|string True on success, or error reason code.
     */
    public static function validate_client_request(?array &$clientinfo = null) {
        $secrettoken = (string)get_config('quizaccess_smuthexam', 'secrettoken');
        if ($secrettoken === '') {
            return 'token_not_configured';
        }

        $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $header = $_SERVER['HTTP_X_EXAM_APP_TOKEN'] ?? '';

        // Parse User-Agent: SmuthExam/<version> (Token: <SECRET_KEY>; Device: <HASH>; Platform: <win|and>)
        if (!preg_match('/SmuthExam\/([0-9]+(?:\.[0-9]+)*)\s*\(([^)]+)\)/i', $ua, $matches)) {
            return 'missing_app';
        }

        $appversion = $matches[1];
        $meta = $matches[2];
        if (!preg_match('/Token:\s*([^\s;]+)/i', $meta, $tokmatch)) {
            // Also support dynamic HMAC: Hmac: <hex>; Ts: <unix>
            if (preg_match('/Hmac:\s*([a-f0-9]+);\s*Ts:\s*([0-9]+)/i', $meta, $hmacmatch)) {
                $ts = (int)$hmacmatch[2];
                if (abs(time() - $ts) > 120) {
                    return 'invalid_token';
                }
                $devid = '';
                if (preg_match('/Device:\s*([^\s;]+)/i', $meta, $dm)) {
                    $devid = $dm[1];
                }
                $expectedhmac = hash_hmac('sha256', $ts . ':' . $devid, $secrettoken);
                if (!hash_equals($expectedhmac, strtolower($hmacmatch[1]))) {
                    return 'invalid_token';
                }
                $uatoken = $secrettoken;
            } else {
                return 'missing_app';
            }
        } else {
            $uatoken = $tokmatch[1];
        }

        if (!hash_equals($secrettoken, $uatoken)) {
            return 'invalid_token';
        }

        if ($header !== '' && !hash_equals($secrettoken, $header)) {
            return 'invalid_token';
        }

        $minversion = trim((string)get_config('quizaccess_smuthexam', 'minappversion'));
        if ($minversion !== '' && version_compare($appversion, $minversion, '<')) {
            return 'outdated_version';
        }

        $deviceid = '';
        if (preg_match('/Device:\s*([^\s;]+)/i', $meta, $devmatch)) {
            $deviceid = $devmatch[1];
        } else if (!empty($_SERVER['HTTP_X_EXAM_DEVICE_ID'])) {
            $deviceid = trim((string)$_SERVER['HTTP_X_EXAM_DEVICE_ID']);
        }

        $platform = '';
        if (preg_match('/Platform:\s*([^\s;]+)/i', $meta, $platmatch)) {
            $platform = strtolower($platmatch[1]);
        }

        $clientinfo = [
            'version'  => $appversion,
            'deviceid' => substr($deviceid, 0, 128),
            'platform' => substr($platform, 0, 16),
        ];

        return true;
    }

    /**
     * Lock the "Submit all and finish" button on summary.php until minimum duration elapses.
     *
     * @param moodle_page $page
     */
    public function setup_attempt_page($page) {
        global $DB;

        if ($page->pagetype !== 'mod-quiz-summary') {
            return;
        }
        if ($this->quizobj->is_preview_user()) {
            return;
        }
        $mintime = isset($this->quiz->smuthexam_mintime) ? (int)$this->quiz->smuthexam_mintime : 0;
        if ($mintime <= 0) {
            return;
        }
        $attemptid = optional_param('attempt', 0, PARAM_INT);
        if (!$attemptid) {
            return;
        }
        $attempt = $DB->get_record('quiz_attempts', ['id' => $attemptid], 'id, timestart, state, preview');
        if (!$attempt || $attempt->state !== 'inprogress' || !empty($attempt->preview)) {
            return;
        }
        $unlocktime = (int)$attempt->timestart + $mintime;
        if (!empty($this->quiz->timeclose) && (int)$this->quiz->timeclose < $unlocktime) {
            $unlocktime = (int)$this->quiz->timeclose;
        }
        $remaining = $unlocktime - time();
        if ($remaining > 0) {
            $page->requires->js_call_amd('quizaccess_smuthexam/locksubmit', 'init', [[
                'remaining'       => $remaining,
                'lockedMessage'   => get_string('lockedmessage', 'quizaccess_smuthexam'),
                'unlockedMessage' => get_string('unlockedmessage', 'quizaccess_smuthexam'),
                'waitLabel'       => get_string('waitlabel', 'quizaccess_smuthexam'),
            ]]);
        }
    }

    /**
     * Detect if user is viewing via role switch / student preview.
     *
     * @return bool
     */
    private static function is_viewing_as_student(): bool {
        global $USER;
        return !empty($USER->access['rsw']);
    }
}
