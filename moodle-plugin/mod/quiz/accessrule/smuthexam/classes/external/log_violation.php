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

require_once($CFG->dirroot . '/mod/quiz/locallib.php');

/**
 * External function to log a client focus-loss violation.
 */
class log_violation extends external_api {

    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'attemptid' => new external_value(PARAM_INT, 'Quiz attempt ID'),
            'eventtype' => new external_value(PARAM_ALPHANUMEXT, 'Event type: focus_lost, unpinned, minimized'),
            'duration'  => new external_value(PARAM_INT, 'Duration outside app in seconds', VALUE_DEFAULT, 0),
            'platform'  => new external_value(PARAM_ALPHA, 'Platform: windows or android', VALUE_DEFAULT, 'windows'),
        ]);
    }

    public static function execute(int $attemptid, string $eventtype, int $duration = 0, string $platform = 'windows'): array {
        global $DB, $USER;

        $params = self::validate_parameters(self::execute_parameters(), [
            'attemptid' => $attemptid,
            'eventtype' => $eventtype,
            'duration'  => $duration,
            'platform'  => $platform,
        ]);

        $attempt = $DB->get_record('quiz_attempts', ['id' => $params['attemptid']], '*', MUST_EXIST);
        if ((int)$attempt->userid !== (int)$USER->id) {
            throw new \moodle_exception('notyourattempt', 'quiz');
        }

        $cm = get_coursemodule_from_instance('quiz', $attempt->quiz, 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        self::validate_context($context);

        $ruleconfig = $DB->get_record('quizaccess_smuthexam', ['quizid' => $attempt->quiz]);
        $maxviolations = $ruleconfig ? (int)$ruleconfig->maxviolations : 0;
        $action = $ruleconfig ? $ruleconfig->violationaction : 'warn';
        $grace = max(0, (int)get_config('quizaccess_smuthexam', 'graceperiod'));
        $now = time();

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
            $state->id = $DB->insert_record('quizaccess_smuthexam_state', $state);
        }

        // Filter false positives below grace period (only for focus_lost / minimized).
        $applygrace = in_array($params['eventtype'], ['focus_lost', 'minimized'], true);
        if ($applygrace && $params['duration'] < $grace) {
            return [
                'ignored'       => true,
                'count'         => (int)$state->violationcount,
                'maxviolations' => $maxviolations,
                'action'        => $action,
                'locked'        => (bool)$state->locked,
            ];
        }

        $log = (object)[
            'quizid'      => $attempt->quiz,
            'attemptid'   => $attempt->id,
            'userid'      => $USER->id,
            'eventtype'   => substr($params['eventtype'], 0, 32),
            'duration'    => max(0, $params['duration']),
            'platform'    => substr($params['platform'], 0, 16),
            'timecreated' => $now,
        ];
        $logid = $DB->insert_record('quizaccess_smuthexam_log', $log);

        $state->violationcount = (int)$state->violationcount + 1;
        $state->timemodified = $now;

        if ($maxviolations > 0 && $state->violationcount >= $maxviolations) {
            if ($action === 'lock') {
                $state->locked = 1;
            } else if ($action === 'autosubmit') {
                $state->locked = 1;
                if ($attempt->state === \quiz_attempt::IN_PROGRESS) {
                    $attemptobj = \quiz_attempt::create($attempt->id);
                    $attemptobj->process_finish($now, false);
                }
            }
        }

        $DB->update_record('quizaccess_smuthexam_state', $state);

        $event = \quizaccess_smuthexam\event\violation_logged::create([
            'objectid' => $logid,
            'context'  => $context,
            'other'    => [
                'attemptid' => $attempt->id,
                'eventtype' => $log->eventtype,
                'duration'  => $log->duration,
            ],
        ]);
        $event->trigger();

        if ($state->locked) {
            $dashurl = new \moodle_url('/mod/quiz/accessrule/smuthexam/dashboard.php', ['id' => $cm->id]);
            \quizaccess_smuthexam\notifier::notify_proctors(
                $context,
                $cm->course,
                get_string('notify_locked_subject', 'quizaccess_smuthexam', fullname($USER)),
                get_string('notify_locked_body', 'quizaccess_smuthexam', fullname($USER)),
                $dashurl
            );
        }

        return [
            'ignored'       => false,
            'count'         => (int)$state->violationcount,
            'maxviolations' => $maxviolations,
            'action'        => $action,
            'locked'        => (bool)$state->locked,
        ];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'ignored'       => new external_value(PARAM_BOOL, 'Whether event was ignored by grace period'),
            'count'         => new external_value(PARAM_INT, 'Total violation count on server'),
            'maxviolations' => new external_value(PARAM_INT, 'Configured max violations'),
            'action'        => new external_value(PARAM_ALPHANUMEXT, 'Action when limit reached'),
            'locked'        => new external_value(PARAM_BOOL, 'Whether attempt is locked'),
        ]);
    }
}
