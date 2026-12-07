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

$functions = [
    'quizaccess_smuthexam_log_violation' => [
        'classname'     => 'quizaccess_smuthexam\external\log_violation',
        'description'   => 'Log an application focus-loss violation during a quiz attempt.',
        'type'          => 'write',
        'ajax'          => true,
        'loginrequired' => true,
    ],
    'quizaccess_smuthexam_heartbeat' => [
        'classname'     => 'quizaccess_smuthexam\external\heartbeat',
        'description'   => 'Record client heartbeat during a quiz attempt.',
        'type'          => 'write',
        'ajax'          => true,
        'loginrequired' => true,
    ],
    'quizaccess_smuthexam_dashboard_data' => [
        'classname'     => 'quizaccess_smuthexam\external\dashboard_data',
        'description'   => 'Fetch live monitoring data for proctor dashboard.',
        'type'          => 'read',
        'ajax'          => true,
        'loginrequired' => true,
    ],
    'quizaccess_smuthexam_get_exit_pin' => [
        'classname'     => 'quizaccess_smuthexam\external\get_exit_pin',
        'description'   => 'Fetch exit PIN hash for a quiz.',
        'type'          => 'read',
        'ajax'          => true,
        'loginrequired' => true,
    ],
];
