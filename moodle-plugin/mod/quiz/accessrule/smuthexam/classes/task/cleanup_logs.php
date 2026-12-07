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

namespace quizaccess_smuthexam\task;

defined('MOODLE_INTERNAL') || die();

/**
 * Scheduled task to clean up old violation logs and expired broadcasts (FR-39).
 */
class cleanup_logs extends \core\task\scheduled_task {

    public function get_name(): string {
        return get_string('task_cleanup_logs', 'quizaccess_smuthexam');
    }

    public function execute(): void {
        global $DB;

        $now = time();
        $DB->delete_records_select('quizaccess_smuthexam_broadcast', 'timeexpire < :now', ['now' => $now]);

        $days = (int)get_config('quizaccess_smuthexam', 'logretentiondays');
        if ($days <= 0) {
            return;
        }

        $cutoff = $now - ($days * DAYSECS);
        $DB->delete_records_select('quizaccess_smuthexam_log', 'timecreated < :cutoff', ['cutoff' => $cutoff]);
        $DB->delete_records_select('quizaccess_smuthexam_devicelog', 'timecreated < :cutoff', ['cutoff' => $cutoff]);
    }
}
