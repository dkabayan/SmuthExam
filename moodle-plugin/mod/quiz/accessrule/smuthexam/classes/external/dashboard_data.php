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
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

defined('MOODLE_INTERNAL') || die();

/**
 * External function for live proctor monitoring dashboard polling (FR-31).
 */
class dashboard_data extends external_api {

    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid'    => new external_value(PARAM_INT, 'Course module ID'),
            'groupid' => new external_value(PARAM_INT, 'Optional group ID filter', VALUE_DEFAULT, 0),
        ]);
    }

    public static function execute(int $cmid, int $groupid = 0): array {
        global $DB;

        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid'    => $cmid,
            'groupid' => $groupid,
        ]);

        $cm = get_coursemodule_from_id('quiz', $params['cmid'], 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('quizaccess/smuthexam:viewreport', $context);

        $groupjoin = '';
        $sqlparams = ['quizid' => $cm->instance];
        if ($params['groupid'] > 0) {
            $groupjoin = 'JOIN {groups_members} gm ON gm.userid = u.id AND gm.groupid = :groupid';
            $sqlparams['groupid'] = $params['groupid'];
        }

        $sql = "SELECT qa.id AS attemptid, qa.state AS attemptstate, qa.timestart,
                       u.id AS userid, u.firstname, u.lastname, u.email,
                       COALESCE(s.violationcount, 0) AS violationcount,
                       COALESCE(s.locked, 0) AS locked,
                       COALESCE(s.suspicious, 0) AS suspicious,
                       COALESCE(s.deviceid, '') AS deviceid,
                       COALESCE(s.platform, '') AS platform,
                       COALESCE(s.appversion, '') AS appversion,
                       COALESCE(s.lastheartbeat, 0) AS lastheartbeat
                  FROM {quiz_attempts} qa
                  JOIN {user} u ON u.id = qa.userid
                  $groupjoin
             LEFT JOIN {quizaccess_smuthexam_state} s ON s.attemptid = qa.id
                 WHERE qa.quiz = :quizid
              ORDER BY s.locked DESC, s.suspicious DESC, qa.timestart DESC";

        $rows = $DB->get_records_sql($sql, $sqlparams);
        $timeout = max(30, (int)get_config('quizaccess_smuthexam', 'heartbeattimeout'));
        $now = time();
        $result = [];

        foreach ($rows as $r) {
            $online = ($r->attemptstate === 'inprogress')
                && ((int)$r->lastheartbeat > 0)
                && (($now - (int)$r->lastheartbeat) <= $timeout);
            $result[] = [
                'attemptid'      => (int)$r->attemptid,
                'userid'         => (int)$r->userid,
                'fullname'       => fullname($r),
                'attemptstate'   => $r->attemptstate,
                'online'         => $online,
                'violationcount' => (int)$r->violationcount,
                'locked'         => (bool)$r->locked,
                'suspicious'     => (bool)$r->suspicious,
                'platform'       => (string)$r->platform,
                'appversion'     => (string)$r->appversion,
                'deviceid'       => $r->deviceid !== '' ? substr($r->deviceid, 0, 8) : '-',
                'lastheartbeat'  => (int)$r->lastheartbeat,
            ];
        }

        return ['students' => $result, 'servertime' => $now];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'servertime' => new external_value(PARAM_INT, 'Current server unix timestamp'),
            'students'   => new external_multiple_structure(new external_single_structure([
                'attemptid'      => new external_value(PARAM_INT, 'Attempt ID'),
                'userid'         => new external_value(PARAM_INT, 'User ID'),
                'fullname'       => new external_value(PARAM_TEXT, 'Student full name'),
                'attemptstate'   => new external_value(PARAM_ALPHA, 'Attempt state'),
                'online'         => new external_value(PARAM_BOOL, 'Whether heartbeat is active'),
                'violationcount' => new external_value(PARAM_INT, 'Violation count'),
                'locked'         => new external_value(PARAM_BOOL, 'Locked state'),
                'suspicious'     => new external_value(PARAM_BOOL, 'Suspicious state'),
                'platform'       => new external_value(PARAM_TEXT, 'Platform'),
                'appversion'     => new external_value(PARAM_TEXT, 'App version'),
                'deviceid'       => new external_value(PARAM_TEXT, 'Short device ID'),
                'lastheartbeat'  => new external_value(PARAM_INT, 'Last heartbeat timestamp'),
            ])),
        ]);
    }
}
