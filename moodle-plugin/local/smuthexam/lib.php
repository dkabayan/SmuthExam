<?php
defined('MOODLE_INTERNAL') || die();

/**
 * Add SmuthExam Monitoring link into Course -> More (Selengkapnya).
 *
 * @param navigation_node $navigation
 * @param stdClass $course
 * @param context $context
 */
function local_smuthexam_extend_navigation_course(navigation_node $navigation, stdClass $course, context $context): void {
    if (!has_capability('quizaccess/smuthexam:viewreport', $context)) {
        return;
    }

    $url = new moodle_url('/mod/quiz/accessrule/smuthexam/course_overview.php', ['id' => $course->id]);
    $navigation->add(
        get_string('nav_monitoring', 'local_smuthexam'),
        $url,
        navigation_node::TYPE_SETTING,
        null,
        'localsmuthexam',
        new pix_icon('i/report', '')
    );
}
