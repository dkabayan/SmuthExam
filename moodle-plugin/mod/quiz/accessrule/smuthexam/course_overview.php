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

require_once(__DIR__ . '/../../../../config.php');

$courseid = optional_param('id', 0, PARAM_INT);

if ($courseid > 0) {
    $course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);
    require_login($course);
    $coursecontext = context_course::instance($course->id);
    require_capability('quizaccess/smuthexam:viewreport', $coursecontext);
    $PAGE->set_heading($course->fullname);
    $where = 'cm.course = :courseid AND cm.deletioninprogress = 0';
    $params = ['courseid' => $course->id];
} else {
    require_login();
    $PAGE->set_context(context_system::instance());
    $PAGE->set_heading(get_string('course_overview_all', 'quizaccess_smuthexam'));
    $where = 'cm.deletioninprogress = 0';
    $params = [];
}

$pageurl = new moodle_url('/mod/quiz/accessrule/smuthexam/course_overview.php', $courseid > 0 ? ['id' => $courseid] : []);
$PAGE->set_url($pageurl);
$PAGE->set_title(get_string('course_overview_title', 'quizaccess_smuthexam'));

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('course_overview_title', 'quizaccess_smuthexam'));

if ($courseid > 0) {
    $allurl = new moodle_url('/mod/quiz/accessrule/smuthexam/course_overview.php');
    echo html_writer::div(
        html_writer::link($allurl, get_string('course_overview_all', 'quizaccess_smuthexam'), ['class' => 'btn btn-outline-secondary btn-sm mb-3'])
    );
}

$sql = "SELECT cm.id AS cmid, q.id AS quizid, q.name, q.timeopen, q.timeclose,
               c.id AS courseid, c.fullname AS coursename,
               s.maxviolations, s.violationaction
          FROM {course_modules} cm
          JOIN {modules} m ON m.id = cm.module AND m.name = 'quiz'
          JOIN {quiz} q ON q.id = cm.instance
          JOIN {course} c ON c.id = cm.course
          JOIN {quizaccess_smuthexam} s ON s.quizid = q.id AND s.requireapp = 1
         WHERE $where
      ORDER BY c.fullname ASC, q.timeopen ASC, q.name ASC";

$quizzes = $DB->get_records_sql($sql, $params);
$visible = [];
foreach ($quizzes as $q) {
    $modctx = context_module::instance($q->cmid);
    if (has_capability('quizaccess/smuthexam:viewreport', $modctx)) {
        $visible[] = $q;
    }
}

if (empty($visible)) {
    echo $OUTPUT->notification(get_string('course_overview_empty', 'quizaccess_smuthexam'), \core\output\notification::NOTIFY_INFO);
} else {
    $table = new html_table();
    $table->head = [
        get_string('course'),
        get_string('modulename', 'quiz'),
        get_string('maxviolations', 'quizaccess_smuthexam'),
        get_string('violationaction', 'quizaccess_smuthexam'),
        get_string('actions'),
    ];
    foreach ($visible as $q) {
        $dashurl = new moodle_url('/mod/quiz/accessrule/smuthexam/dashboard.php', ['id' => $q->cmid]);
        $repurl = new moodle_url('/mod/quiz/accessrule/smuthexam/report.php', ['id' => $q->cmid]);
        $actions = html_writer::link($dashurl, get_string('dashboard_nav', 'quizaccess_smuthexam'), ['class' => 'btn btn-sm btn-primary mr-2']) . ' ' .
            html_writer::link($repurl, get_string('report_nav', 'quizaccess_smuthexam'), ['class' => 'btn btn-sm btn-secondary']);
        $table->data[] = [
            format_string($q->coursename),
            format_string($q->name),
            (int)$q->maxviolations === 0 ? get_string('unlimited') : (int)$q->maxviolations,
            get_string('action_' . $q->violationaction, 'quizaccess_smuthexam'),
            $actions,
        ];
    }
    echo html_writer::table($table);
}

echo $OUTPUT->footer();
