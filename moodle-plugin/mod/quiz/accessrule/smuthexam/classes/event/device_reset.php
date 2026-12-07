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
 * Event triggered when a proctor resets device binding for an attempt.
 */
class device_reset extends \core\event\base {

    protected function init(): void {
        $this->data['objecttable'] = 'quizaccess_smuthexam_devicelog';
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
    }

    public static function get_name(): string {
        return get_string('event_device_reset', 'quizaccess_smuthexam');
    }

    public function get_description(): string {
        $attemptid = $this->other['attemptid'] ?? 0;
        $reason = $this->other['reason'] ?? '';
        return "User {$this->userid} reset device binding for user {$this->relateduserid} on attempt {$attemptid} (reason: {$reason}).";
    }
}
