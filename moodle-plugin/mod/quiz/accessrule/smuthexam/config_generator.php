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

require_login();
require_capability('moodle/site:config', context_system::instance());

$download = optional_param('download', 0, PARAM_BOOL);
$exitpin = optional_param('exitpin', '123456', PARAM_TEXT);
$ssidsraw = optional_param('ssids', '', PARAM_TEXT);
$allowedssids = array_values(array_filter(array_map('trim', explode(',', $ssidsraw))));

$payload = [
    'moodle_url'    => $CFG->wwwroot,
    'secret_token'  => (string)get_config('quizaccess_smuthexam', 'secrettoken'),
    'exit_pin'      => $exitpin,
    'app_version'   => trim((string)get_config('quizaccess_smuthexam', 'minappversion')) ?: '1.0',
    'lockdown'      => true,
    'allowed_ssids' => $allowedssids,
];
$json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
$compact = json_encode($payload, JSON_UNESCAPED_SLASHES);
$b64url = rtrim(strtr(base64_encode($compact), '+/', '-_'), '=');
$deeplink = 'smuthexam://config?d=' . $b64url;

if ($download && confirm_sesskey()) {
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="smuthexam-config.smb"');
    echo $json;
    exit;
}

$PAGE->set_url('/mod/quiz/accessrule/smuthexam/config_generator.php');
$PAGE->set_context(context_system::instance());
$PAGE->set_title(get_string('configgen_title', 'quizaccess_smuthexam'));
$PAGE->set_heading(get_string('configgen_title', 'quizaccess_smuthexam'));

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('configgen_title', 'quizaccess_smuthexam'));

$dlurl = new moodle_url('/mod/quiz/accessrule/smuthexam/config_generator.php', [
    'download' => 1,
    'exitpin'  => $exitpin,
    'ssids'    => $ssidsraw,
    'sesskey'  => sesskey(),
]);

echo html_writer::start_tag('form', ['method' => 'get', 'class' => 'mb-3']);
echo html_writer::tag('label', get_string('exitpin', 'quizaccess_smuthexam'), ['class' => 'mr-2']);
echo html_writer::empty_tag('input', ['type' => 'text', 'name' => 'exitpin', 'value' => s($exitpin), 'class' => 'form-control d-inline-block mr-2', 'style' => 'width:150px']);
echo html_writer::tag('label', 'Allowed SSIDs (koma):', ['class' => 'mr-2']);
echo html_writer::empty_tag('input', ['type' => 'text', 'name' => 'ssids', 'value' => s($ssidsraw), 'placeholder' => 'WIFI-UJIAN-1, LAB-1', 'class' => 'form-control d-inline-block mr-2', 'style' => 'width:220px']);
echo html_writer::tag('button', get_string('configgen_refresh', 'quizaccess_smuthexam'), ['type' => 'submit', 'class' => 'btn btn-secondary mr-2']);
echo html_writer::link($dlurl, get_string('configgen_download', 'quizaccess_smuthexam'), ['class' => 'btn btn-primary']);
echo html_writer::end_tag('form');

echo html_writer::tag('h5', 'Link Config / Paste ke Aplikasi Android');
echo html_writer::empty_tag('input', [
    'type'     => 'text',
    'value'    => $deeplink,
    'readonly' => 'readonly',
    'class'    => 'form-control mb-3',
    'onclick'  => 'this.select()',
]);
echo html_writer::tag('pre', s($json), ['class' => 'p-3 bg-light border rounded']);
echo $OUTPUT->footer();
