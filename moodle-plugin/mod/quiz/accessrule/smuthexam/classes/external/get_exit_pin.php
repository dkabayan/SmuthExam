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
 * External function to fetch per-quiz exit PIN hash for offline verification (FR-33).
 */
class get_exit_pin extends external_api {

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
        self::validate_context(\context_module::instance($cm->id));

        $cfg = $DB->get_record('quizaccess_smuthexam', ['quizid' => $attempt->quiz]);
        $hash = $cfg ? (string)$cfg->exitpinhash : '';

        return [
            'haspin'      => $hash !== '',
            'exitpinhash' => $hash,
        ];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'haspin'      => new external_value(PARAM_BOOL, 'Whether quiz has a custom exit PIN'),
            'exitpinhash' => new external_value(PARAM_RAW, 'Bcrypt hash of exit PIN'),
        ]);
    }
}
