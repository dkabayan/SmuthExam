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

namespace quizaccess_smuthexam\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;

defined('MOODLE_INTERNAL') || die();

/**
 * External function to record client heartbeat during an active attempt.
 */
class heartbeat extends external_api {

    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'attemptid' => new external_value(PARAM_INT, 'Quiz attempt ID'),
        ]);
    }

    public static function execute(int $attemptid): array {
        global $DB, $USER;

        $params = self::validate_parameters(self::execute_parameters(), [
            'attemptid' => $attemptid,
        ]);

        $attempt = $DB->get_record('quiz_attempts', ['id' => $params['attemptid']], '*', MUST_EXIST);
        if ((int)$attempt->userid !== (int)$USER->id) {
            throw new \moodle_exception('notyourattempt', 'quiz');
        }

        $cm = get_coursemodule_from_instance('quiz', $attempt->quiz, 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        self::validate_context($context);

        $now = time();
        $timeout = max(30, (int)get_config('quizaccess_smuthexam', 'heartbeattimeout'));
        $state = $DB->get_record('quizaccess_smuthexam_state', ['attemptid' => $attempt->id]);

        if (!$state) {
            $state = (object)[
                'attemptid'      => $attempt->id,
                'violationcount' => 0,
                'locked'         => 0,
                'suspicious'     => 0,
                'lastheartbeat'  => $now,
                'timemodified'   => $now,
            ];
            $DB->insert_record('quizaccess_smuthexam_state', $state);
        } else {
            $was_suspicious = (bool)$state->suspicious;
            if ($state->lastheartbeat > 0 && ($now - (int)$state->lastheartbeat) > $timeout) {
                $state->suspicious = 1;
            }
            $state->lastheartbeat = $now;
            $state->timemodified = $now;
            $DB->update_record('quizaccess_smuthexam_state', $state);

            if (!$was_suspicious && $state->suspicious) {
                $dashurl = new \moodle_url('/mod/quiz/accessrule/smuthexam/dashboard.php', ['id' => $cm->id]);
                \quizaccess_smuthexam\notifier::notify_proctors(
                    $context,
                    $cm->course,
                    get_string('notify_suspicious_subject', 'quizaccess_smuthexam', fullname($USER)),
                    get_string('notify_suspicious_body', 'quizaccess_smuthexam', fullname($USER)),
                    $dashurl
                );
            }
        }

        // Fetch latest active broadcast message for this quiz (FR-35).
        $broadcast = $DB->get_records_select(
            'quizaccess_smuthexam_broadcast',
            'quizid = :quizid AND timeexpire >= :now',
            ['quizid' => $attempt->quiz, 'now' => $now],
            'timecreated DESC',
            'id, message',
            0,
            1
        );
        $bmsg = $broadcast ? reset($broadcast)->message : '';

        return [
            'locked'     => (bool)$state->locked,
            'suspicious' => (bool)$state->suspicious,
            'count'      => (int)$state->violationcount,
            'broadcast'  => (string)$bmsg,
        ];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'locked'     => new external_value(PARAM_BOOL, 'Whether attempt is locked'),
            'suspicious' => new external_value(PARAM_BOOL, 'Whether attempt was flagged suspicious'),
            'count'      => new external_value(PARAM_INT, 'Current violation count'),
            'broadcast'  => new external_value(PARAM_TEXT, 'Active proctor broadcast message'),
        ]);
    }
}
