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

namespace quizaccess_smuthexam\event;

defined('MOODLE_INTERNAL') || die();

/**
 * Event triggered when a client focus-loss violation is logged.
 */
class violation_logged extends \core\event\base {

    protected function init(): void {
        $this->data['objecttable'] = 'quizaccess_smuthexam_log';
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
    }

    public static function get_name(): string {
        return get_string('event_violation_logged', 'quizaccess_smuthexam');
    }

    public function get_description(): string {
        $attemptid = $this->other['attemptid'] ?? 0;
        $eventtype = $this->other['eventtype'] ?? '';
        $duration = $this->other['duration'] ?? 0;
        return "User {$this->userid} logged SmuthExam violation '{$eventtype}' ({$duration}s) on attempt {$attemptid}.";
    }
}
