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

$cmid = required_param('id', PARAM_INT);
$resetattemptid = optional_param('resetattempt', 0, PARAM_INT);
$attemptdetail = optional_param('attemptdetail', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$download = optional_param('download', '', PARAM_ALPHA);

$cm = get_coursemodule_from_id('quiz', $cmid, 0, false, MUST_EXIST);
$course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
$quiz = $DB->get_record('quiz', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('quizaccess/smuthexam:viewreport', $context);

$pageurl = new moodle_url('/mod/quiz/accessrule/smuthexam/report.php', ['id' => $cmid]);

// Handle Proctor Violation Reset / Unlock.
if ($resetattemptid > 0 && confirm_sesskey()) {
    require_capability('quizaccess/smuthexam:resetviolation', $context);
    $attempt = $DB->get_record('quiz_attempts', ['id' => $resetattemptid, 'quiz' => $quiz->id], '*', MUST_EXIST);
    $state = $DB->get_record('quizaccess_smuthexam_state', ['attemptid' => $attempt->id]);
    if ($state) {
        $state->locked = 0;
        $state->suspicious = 0;
        $state->timemodified = time();
        $DB->update_record('quizaccess_smuthexam_state', $state);

        $event = \quizaccess_smuthexam\event\violation_reset::create([
            'objectid'      => $state->id,
            'context'       => $context,
            'relateduserid' => $attempt->userid,
            'other'         => ['attemptid' => $attempt->id],
        ]);
        $event->trigger();
    }
    redirect($pageurl, get_string('report_reset_done', 'quizaccess_smuthexam'));
}

// Handle Proctor Device Reset (single or bulk) - FR-28a.
if ($action === 'resetdevice' && confirm_sesskey()) {
    require_capability('quizaccess/smuthexam:resetdevice', $context);
    $attemptids = optional_param_array('attemptids', [], PARAM_INT);
    $singleid = optional_param('deviceattemptid', 0, PARAM_INT);
    if ($singleid > 0) {
        $attemptids[] = $singleid;
    }
    $attemptids = array_unique(array_filter($attemptids));

    $reasonpreset = optional_param('reasonpreset', 'broken', PARAM_ALPHA);
    $reasoncustom = trim(optional_param('reasoncustom', '', PARAM_TEXT));
    $reasonmap = [
        'broken' => get_string('reason_broken', 'quizaccess_smuthexam'),
        'moved'  => get_string('reason_moved', 'quizaccess_smuthexam'),
        'other'  => $reasoncustom !== '' ? $reasoncustom : get_string('reason_other', 'quizaccess_smuthexam'),
    ];
    $reason = substr($reasonmap[$reasonpreset] ?? $reasonmap['broken'], 0, 255);
    $alsounlock = optional_param('alsounlock', 0, PARAM_BOOL);

    $maxresets = (int)get_config('quizaccess_smuthexam', 'maxdeviceresets');
    $ismanager = has_capability('moodle/site:config', context_system::instance());
    $now = time();
    $resetdone = 0;

    foreach ($attemptids as $aid) {
        $attempt = $DB->get_record('quiz_attempts', ['id' => $aid, 'quiz' => $quiz->id]);
        if (!$attempt) {
            continue;
        }
        $state = $DB->get_record('quizaccess_smuthexam_state', ['attemptid' => $attempt->id]);
        if (!$state) {
            continue;
        }
        if ($maxresets > 0 && (int)$state->resetcount >= $maxresets && !$ismanager) {
            redirect($pageurl, get_string('report_resetdevice_limit', 'quizaccess_smuthexam'), null, \core\output\notification::NOTIFY_ERROR);
        }

        $olddevice = (string)$state->deviceid;
        $state->deviceid = '';
        $state->resetcount = (int)$state->resetcount + 1;
        if ($alsounlock) {
            $state->locked = 0;
            $state->suspicious = 0;
        }
        $state->timemodified = $now;
        $DB->update_record('quizaccess_smuthexam_state', $state);

        $logid = $DB->insert_record('quizaccess_smuthexam_devicelog', (object)[
            'attemptid'   => $attempt->id,
            'userid'      => $attempt->userid,
            'action'      => 'reset',
            'deviceid'    => $olddevice,
            'platform'    => $state->platform,
            'appversion'  => $state->appversion,
            'reason'      => $reason,
            'actorid'     => $USER->id,
            'timecreated' => $now,
        ]);

        $event = \quizaccess_smuthexam\event\device_reset::create([
            'objectid'      => $logid,
            'context'       => $context,
            'relateduserid' => $attempt->userid,
            'other'         => ['attemptid' => $attempt->id, 'reason' => $reason],
        ]);
        $event->trigger();

        if ($alsounlock) {
            $vevent = \quizaccess_smuthexam\event\violation_reset::create([
                'objectid'      => $state->id,
                'context'       => $context,
                'relateduserid' => $attempt->userid,
                'other'         => ['attemptid' => $attempt->id],
            ]);
            $vevent->trigger();
        }
        $resetdone++;
    }

    redirect($pageurl, get_string('report_resetdevice_done', 'quizaccess_smuthexam', $resetdone));
}

// Fetch attempts + state + aggregated log duration.
$sql = "SELECT qa.id AS attemptid, qa.attempt, qa.state AS attemptstate, qa.timestart,
               u.id AS userid, u.firstname, u.lastname, u.email,
               COALESCE(s.violationcount, 0) AS violationcount,
               COALESCE(s.locked, 0) AS locked,
               COALESCE(s.suspicious, 0) AS suspicious,
               COALESCE(s.deviceid, '') AS deviceid,
               COALESCE(s.platform, '') AS platform,
               COALESCE(s.appversion, '') AS appversion,
               COALESCE(s.resetcount, 0) AS resetcount,
               COALESCE(s.lastheartbeat, 0) AS lastheartbeat,
               COALESCE(SUM(l.duration), 0) AS totalduration
          FROM {quiz_attempts} qa
          JOIN {user} u ON u.id = qa.userid
     LEFT JOIN {quizaccess_smuthexam_state} s ON s.attemptid = qa.id
     LEFT JOIN {quizaccess_smuthexam_log} l ON l.attemptid = qa.id
         WHERE qa.quiz = :quizid
      GROUP BY qa.id, qa.attempt, qa.state, qa.timestart,
               u.id, u.firstname, u.lastname, u.email,
               s.violationcount, s.locked, s.suspicious,
               s.deviceid, s.platform, s.appversion, s.resetcount, s.lastheartbeat
      ORDER BY violationcount DESC, qa.timestart DESC";

$rows = $DB->get_records_sql($sql, ['quizid' => $quiz->id]);

// CSV Export.
if ($download === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="smuthexam_log_' . $quiz->id . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Attempt ID', 'User', 'Email', 'Attempt #', 'Violations', 'Total Duration (s)', 'Locked', 'Suspicious', 'Platform', 'App Version', 'Device ID', 'Resets', 'Last Heartbeat']);
    foreach ($rows as $r) {
        fputcsv($out, [
            $r->attemptid,
            fullname($r),
            $r->email,
            $r->attempt,
            $r->violationcount,
            $r->totalduration,
            $r->locked ? 'Yes' : 'No',
            $r->suspicious ? 'Yes' : 'No',
            $r->platform,
            $r->appversion,
            $r->deviceid,
            $r->resetcount,
            $r->lastheartbeat ? userdate($r->lastheartbeat) : '-',
        ]);
    }
    fclose($out);
    exit;
}

$PAGE->set_url($pageurl);
$PAGE->set_title(get_string('report_title', 'quizaccess_smuthexam'));
$PAGE->set_heading($course->fullname);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('report_title', 'quizaccess_smuthexam') . ': ' . format_string($quiz->name));

if ($attemptdetail > 0) {
    $logs = $DB->get_records('quizaccess_smuthexam_log', ['attemptid' => $attemptdetail, 'quizid' => $quiz->id], 'timecreated DESC');
    $dlogs = $DB->get_records('quizaccess_smuthexam_devicelog', ['attemptid' => $attemptdetail], 'timecreated DESC');
    echo html_writer::link($pageurl, '&larr; ' . get_string('back_to_quiz', 'quizaccess_smuthexam'), ['class' => 'btn btn-secondary mb-3']);
    echo html_writer::tag('h4', 'Log Pelanggaran (Attempt #' . (int)$attemptdetail . ')');
    $lt = new html_table();
    $lt->head = ['Waktu', 'Event', 'Durasi (dtk)', 'Platform'];
    foreach ($logs as $l) {
        $lt->data[] = [userdate($l->timecreated), s($l->eventtype), (int)$l->duration, s($l->platform)];
    }
    echo $logs ? html_writer::table($lt) : html_writer::tag('p', 'Tidak ada log pelanggaran.');
    echo html_writer::tag('h4', 'Log Perangkat');
    $dt = new html_table();
    $dt->head = ['Waktu', 'Aksi', 'Device ID', 'Platform', 'Alasan'];
    foreach ($dlogs as $dl) {
        $dt->data[] = [userdate($dl->timecreated), s($dl->action), s(substr((string)$dl->deviceid, 0, 12)), s($dl->platform), s((string)$dl->reason)];
    }
    echo $dlogs ? html_writer::table($dt) : html_writer::tag('p', 'Tidak ada log perangkat.');
    echo $OUTPUT->footer();
    exit;
}

$csvurl = new moodle_url('/mod/quiz/accessrule/smuthexam/report.php', ['id' => $cmid, 'download' => 'csv']);
echo html_writer::div(
    html_writer::link($csvurl, get_string('report_export_csv', 'quizaccess_smuthexam'), ['class' => 'btn btn-secondary mb-3'])
);

// Violation statistics summary (FR-41).
$totalattempts = count($rows);
$totalviolations = 0;
$lockedcount = 0;
$suspiciouscount = 0;
foreach ($rows as $r) {
    $totalviolations += (int)$r->violationcount;
    if ($r->locked) {
        $lockedcount++;
    }
    if ($r->suspicious) {
        $suspiciouscount++;
    }
}
$avgviolations = $totalattempts > 0 ? round($totalviolations / $totalattempts, 2) : 0;
echo html_writer::div(
    get_string('report_stats', 'quizaccess_smuthexam', (object)[
        'attempts'   => $totalattempts,
        'violations' => $totalviolations,
        'avg'        => $avgviolations,
        'locked'     => $lockedcount,
        'suspicious' => $suspiciouscount,
    ]),
    'alert alert-info mb-3'
);

$canreset = has_capability('quizaccess/smuthexam:resetviolation', $context);
$canresetdevice = has_capability('quizaccess/smuthexam:resetdevice', $context);

if ($canresetdevice) {
    echo html_writer::start_tag('form', ['method' => 'post', 'action' => $pageurl->out(false)]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'resetdevice']);
}

$table = new html_table();
$table->head = [];
if ($canresetdevice) {
    $table->head[] = '';
}
$table->head = array_merge($table->head, [
    get_string('fullname'),
    get_string('report_attempt', 'quizaccess_smuthexam'),
    get_string('report_violations', 'quizaccess_smuthexam'),
    get_string('report_duration', 'quizaccess_smuthexam'),
    get_string('report_device', 'quizaccess_smuthexam'),
    get_string('report_status', 'quizaccess_smuthexam'),
    get_string('report_heartbeat', 'quizaccess_smuthexam'),
    get_string('actions'),
]);

foreach ($rows as $r) {
    $statusbadges = [];
    if ($r->locked) {
        $statusbadges[] = html_writer::span(get_string('status_locked', 'quizaccess_smuthexam'), 'badge badge-danger bg-danger text-white');
    }
    if ($r->suspicious) {
        $statusbadges[] = html_writer::span(get_string('status_suspicious', 'quizaccess_smuthexam'), 'badge badge-warning bg-warning text-dark');
    }
    if (empty($statusbadges)) {
        $statusbadges[] = html_writer::span(get_string('status_normal', 'quizaccess_smuthexam'), 'badge badge-success bg-success text-white');
    }

    $devicecell = $r->deviceid !== ''
        ? s($r->platform . ' ' . $r->appversion . ' (' . substr($r->deviceid, 0, 8) . '…)')
        : '-';
    if ((int)$r->resetcount > 0) {
        $devicecell .= ' [reset: ' . (int)$r->resetcount . ']';
    }

    $actions = [];
    if ($canreset && ($r->locked || $r->suspicious)) {
        $reseturl = new moodle_url('/mod/quiz/accessrule/smuthexam/report.php', [
            'id'           => $cmid,
            'resetattempt' => $r->attemptid,
            'sesskey'      => sesskey(),
        ]);
        $actions[] = html_writer::link($reseturl, get_string('report_reset_btn', 'quizaccess_smuthexam'), [
            'class' => 'btn btn-sm btn-warning',
        ]);
    }
    if ($canresetdevice && $r->deviceid !== '') {
        $actions[] = html_writer::tag('button', get_string('report_resetdevice_btn', 'quizaccess_smuthexam'), [
            'type'  => 'submit',
            'name'  => 'deviceattemptid',
            'value' => (int)$r->attemptid,
            'class' => 'btn btn-sm btn-outline-danger',
        ]);
    }

    $rowdata = [];
    if ($canresetdevice) {
        $rowdata[] = html_writer::empty_tag('input', [
            'type'  => 'checkbox',
            'name'  => 'attemptids[]',
            'value' => (int)$r->attemptid,
        ]);
    }
    $rowdata = array_merge($rowdata, [
        fullname($r),
        (int)$r->attempt,
        (int)$r->violationcount,
        (int)$r->totalduration . 's',
        $devicecell,
        implode(' ', $statusbadges),
        $r->lastheartbeat ? userdate($r->lastheartbeat) : '-',
        !empty($actions) ? implode(' ', $actions) : '-',
    ]);
    $table->data[] = $rowdata;
}

echo html_writer::table($table);

if ($canresetdevice) {
    echo html_writer::start_div('card p-3 mt-3');
    echo html_writer::tag('label', get_string('report_resetdevice_reason', 'quizaccess_smuthexam'), ['for' => 'reasonpreset', 'class' => 'font-weight-bold']);
    echo html_writer::select([
        'broken' => get_string('reason_broken', 'quizaccess_smuthexam'),
        'moved'  => get_string('reason_moved', 'quizaccess_smuthexam'),
        'other'  => get_string('reason_other', 'quizaccess_smuthexam'),
    ], 'reasonpreset', 'broken', false, ['class' => 'form-control mb-2', 'style' => 'max-width:320px']);
    echo html_writer::empty_tag('input', [
        'type'        => 'text',
        'name'        => 'reasoncustom',
        'placeholder' => get_string('reason_other', 'quizaccess_smuthexam'),
        'class'       => 'form-control mb-2',
        'style'       => 'max-width:320px',
    ]);
    echo html_writer::div(
        html_writer::checkbox('alsounlock', 1, false, get_string('report_resetdevice_also_unlock', 'quizaccess_smuthexam')),
        'mb-2'
    );
    echo html_writer::tag('button', get_string('report_resetdevice_btn', 'quizaccess_smuthexam') . ' (Terpilih)', [
        'type'  => 'submit',
        'class' => 'btn btn-danger',
        'style' => 'max-width:240px',
    ]);
    echo html_writer::end_div();
    echo html_writer::end_tag('form');
}

echo $OUTPUT->footer();
