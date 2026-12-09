untuk apk ketika layar mati, kemudian device dihidupkan kembali maka terhitung keluar sampai 2 kali hitungan. Kemudian jika ke beranda elearning dan buka kembali ujian terhitung juga<?php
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

$cmid = required_param('id', PARAM_INT);
$reason = optional_param('reason', 'missing_app', PARAM_ALPHANUMEXT);

$cm = get_coursemodule_from_id('quiz', $cmid, 0, false, MUST_EXIST);
$course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
$quiz = $DB->get_record('quiz', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, true, $cm);

$PAGE->set_url('/mod/quiz/accessrule/smuthexam/blocked.php', ['id' => $cmid, 'reason' => $reason]);
$PAGE->set_title(get_string('blocked_title', 'quizaccess_smuthexam'));
$PAGE->set_heading($course->fullname);

$winurl = trim((string)get_config('quizaccess_smuthexam', 'downloadurl_windows'));
$andurl = trim((string)get_config('quizaccess_smuthexam', 'downloadurl_android'));
$minver = trim((string)get_config('quizaccess_smuthexam', 'minappversion'));

echo $OUTPUT->header();
echo $OUTPUT->heading(format_string($quiz->name));

$messagekey = match ($reason) {
    'outdated_version'     => 'error_outdated_version',
    'token_not_configured' => 'error_token_not_configured',
    'invalid_token'        => 'error_invalid_token',
    default                => 'error_app_required',
};
echo $OUTPUT->notification(get_string($messagekey, 'quizaccess_smuthexam'), \core\output\notification::NOTIFY_ERROR);

if ($minver !== '') {
    echo html_writer::tag('p', get_string('blocked_minversion', 'quizaccess_smuthexam', $minver));
}

echo html_writer::start_div('mt-3 mb-3');
echo html_writer::tag('h4', get_string('blocked_download_heading', 'quizaccess_smuthexam'));
echo html_writer::tag('p', get_string('blocked_guide', 'quizaccess_smuthexam'));

if ($winurl !== '') {
    echo html_writer::link($winurl, get_string('download_windows', 'quizaccess_smuthexam'), [
        'class'  => 'btn btn-primary mr-2',
        'target' => '_blank',
        'rel'    => 'noopener noreferrer',
    ]) . ' ';
}
if ($andurl !== '') {
    echo html_writer::link($andurl, get_string('download_android', 'quizaccess_smuthexam'), [
        'class'  => 'btn btn-secondary',
        'target' => '_blank',
        'rel'    => 'noopener noreferrer',
    ]);
}
if ($winurl === '' && $andurl === '') {
    echo html_writer::tag('p', get_string('blocked_contact_admin', 'quizaccess_smuthexam'));
}
echo html_writer::end_div();

$quizurl = new moodle_url('/mod/quiz/view.php', ['id' => $cmid]);
echo html_writer::link($quizurl, get_string('back_to_quiz', 'quizaccess_smuthexam'), ['class' => 'btn btn-link']);

echo $OUTPUT->footer();
