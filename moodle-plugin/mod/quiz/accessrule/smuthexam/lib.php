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

/**
 * Add SmuthExam Log link to quiz settings navigation.
 *
 * @param settings_navigation $settingsnav
 * @param context $context
 */
function quizaccess_smuthexam_extend_settings_navigation(settings_navigation $settingsnav, context $context): void {
    global $PAGE;

    if ($context->contextlevel !== CONTEXT_MODULE || $PAGE->cm->modname !== 'quiz') {
        return;
    }

    if (!has_capability('quizaccess/smuthexam:viewreport', $context)) {
        return;
    }

    $quiznode = $settingsnav->find('modulesettings', navigation_node::TYPE_SETTING);
    if (!$quiznode) {
        return;
    }

    $url = new moodle_url('/mod/quiz/accessrule/smuthexam/report.php', ['id' => $PAGE->cm->id]);
    $quiznode->add(
        get_string('report_nav', 'quizaccess_smuthexam'),
        $url,
        navigation_node::TYPE_SETTING,
        null,
        'smuthexamreport',
        new pix_icon('i/report', '')
    );

    $dashurl = new moodle_url('/mod/quiz/accessrule/smuthexam/dashboard.php', ['id' => $PAGE->cm->id]);
    $quiznode->add(
        get_string('dashboard_nav', 'quizaccess_smuthexam'),
        $dashurl,
        navigation_node::TYPE_SETTING,
        null,
        'smuthexamdashboard',
        new pix_icon('i/dashboard', '')
    );
}
