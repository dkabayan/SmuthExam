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
$groupid = optional_param('group', 0, PARAM_INT);
$broadcastmsg = trim(optional_param('broadcastmsg', '', PARAM_TEXT));

$cm = get_coursemodule_from_id('quiz', $cmid, 0, false, MUST_EXIST);
$course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
$quiz = $DB->get_record('quiz', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('quizaccess/smuthexam:viewreport', $context);

$pageurl = new moodle_url('/mod/quiz/accessrule/smuthexam/dashboard.php', ['id' => $cmid, 'group' => $groupid]);

// Handle Broadcast submission (FR-35).
if ($broadcastmsg !== '' && confirm_sesskey()) {
    $now = time();
    $DB->insert_record('quizaccess_smuthexam_broadcast', (object)[
        'quizid'      => $quiz->id,
        'message'     => $broadcastmsg,
        'userid'      => $USER->id,
        'timecreated' => $now,
        'timeexpire'  => $now + 600, // 10 minutes TTL.
    ]);
    redirect($pageurl, get_string('broadcast_sent', 'quizaccess_smuthexam'));
}

$PAGE->set_url($pageurl);
$PAGE->set_title(get_string('dashboard_title', 'quizaccess_smuthexam'));
$PAGE->set_heading($course->fullname);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('dashboard_title', 'quizaccess_smuthexam') . ': ' . format_string($quiz->name));

$reporturl = new moodle_url('/mod/quiz/accessrule/smuthexam/report.php', ['id' => $cmid]);
echo html_writer::div(
    html_writer::link($reporturl, get_string('report_title', 'quizaccess_smuthexam'), ['class' => 'btn btn-secondary mb-3'])
);

// Group filter (FR-36).
$groups = groups_get_activity_allowed_groups($cm);
if (!empty($groups)) {
    $gopts = [0 => get_string('allparticipants')];
    foreach ($groups as $g) {
        $gopts[$g->id] = format_string($g->name);
    }
    echo html_writer::start_tag('form', ['method' => 'get', 'action' => $pageurl->out_omit_querystring(), 'class' => 'mb-3 form-inline']);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'id', 'value' => $cmid]);
    echo html_writer::select($gopts, 'group', $groupid, false, ['class' => 'form-control mr-2', 'onchange' => 'this.form.submit()']);
    echo html_writer::end_tag('form');
}

// Broadcast form (FR-35).
echo html_writer::start_tag('form', ['method' => 'post', 'action' => $pageurl->out(false), 'class' => 'card p-3 mb-3']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::tag('label', get_string('broadcast_label', 'quizaccess_smuthexam'), ['class' => 'font-weight-bold']);
echo html_writer::start_div('d-flex gap-2');
echo html_writer::empty_tag('input', [
    'type'        => 'text',
    'name'        => 'broadcastmsg',
    'placeholder' => get_string('broadcast_placeholder', 'quizaccess_smuthexam'),
    'class'       => 'form-control mr-2',
]);
echo html_writer::tag('button', get_string('broadcast_send', 'quizaccess_smuthexam'), ['type' => 'submit', 'class' => 'btn btn-primary']);
echo html_writer::end_div();
echo html_writer::end_tag('form');

// Live table container (populated via AJAX polling every 10s).
echo html_writer::div('', 'mb-2 text-muted', ['id' => 'smuthexam-dash-status']);
echo '<table class="generaltable" id="smuthexam-dash-table">
<thead><tr>
  <th>' . get_string('fullname') . '</th>
  <th>' . get_string('report_status', 'quizaccess_smuthexam') . '</th>
  <th>' . get_string('report_violations', 'quizaccess_smuthexam') . '</th>
  <th>' . get_string('report_device', 'quizaccess_smuthexam') . '</th>
  <th>' . get_string('report_heartbeat', 'quizaccess_smuthexam') . '</th>
  <th>' . get_string('actions') . '</th>
</tr></thead>
<tbody id="smuthexam-dash-body"><tr><td colspan="6">Loading...</td></tr></tbody>
</table>';

$sesskey = sesskey();
$ajaxurl = (new moodle_url('/lib/ajax/service.php'))->out(false);
$repbase = (new moodle_url('/mod/quiz/accessrule/smuthexam/report.php', ['id' => $cmid]))->out(false);
echo "<script>
(function() {
  const cmid = {$cmid};
  const groupid = {$groupid};
  const sesskey = " . json_encode($sesskey) . ";
  const ajaxUrl = " . json_encode($ajaxurl) . ";
  const repBase = " . json_encode($repbase) . ";
  const tbody = document.getElementById('smuthexam-dash-body');
  const statusEl = document.getElementById('smuthexam-dash-status');

  function formatAgo(sec) {
    if (sec < 60) return sec + ' dtk lalu';
    const m = Math.floor(sec / 60);
    const s = sec % 60;
    if (m < 60) return m + ' mnt ' + s + ' dtk lalu';
    const h = Math.floor(m / 60);
    return h + ' jam ' + (m % 60) + ' mnt lalu';
  }

  async function refresh() {
    try {
      const res = await fetch(ajaxUrl + '?sesskey=' + encodeURIComponent(sesskey) + '&info=quizaccess_smuthexam_dashboard_data', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify([{ index: 0, methodname: 'quizaccess_smuthexam_dashboard_data', args: { cmid, groupid } }])
      });
      const json = await res.json();
      if (!json[0] || json[0].error) return;
      const d = json[0].data;
      statusEl.textContent = 'Updated: ' + new Date(d.servertime * 1000).toLocaleTimeString() + ' (' + d.students.length + ' attempts)';
      tbody.innerHTML = d.students.map(s => {
        const diff = s.lastheartbeat ? Math.max(0, d.servertime - s.lastheartbeat) : null;
        const badge = s.locked ? '<span class=\"badge badge-danger bg-danger text-white\">Terkunci</span>'
          : s.suspicious ? '<span class=\"badge badge-warning bg-warning text-dark\">Mencurigakan</span>'
          : s.attemptstate === 'finished' ? '<span class=\"badge badge-info bg-info text-white\">Selesai</span>'
          : s.online ? '<span class=\"badge badge-success bg-success text-white\">Online</span>'
          : '<span class=\"badge badge-secondary bg-secondary text-white\">Offline (' + (diff !== null ? formatAgo(diff) : 'belum ada') + ')</span>';
        const hb = s.lastheartbeat
          ? new Date(s.lastheartbeat * 1000).toLocaleTimeString() + ' (' + formatAgo(diff) + ')'
          : 'Belum pernah mengirim heartbeat';
        const detailBtn = '<a class=\"btn btn-sm btn-outline-secondary mr-1\" href=\"' + repBase + '&attemptdetail=' + s.attemptid + '\">Detail</a>';
        const unlockBtn = (s.locked || s.suspicious)
          ? '<a class=\"btn btn-sm btn-warning mr-1\" href=\"' + repBase + '&resetattempt=' + s.attemptid + '&sesskey=' + encodeURIComponent(sesskey) + '\">Buka Kunci</a>'
          : '';
        return '<tr>' +
          '<td>' + s.fullname + '</td>' +
          '<td>' + badge + '</td>' +
          '<td>' + s.violationcount + '</td>' +
          '<td>' + s.platform + ' ' + s.appversion + ' (' + s.deviceid + ')</td>' +
          '<td>' + hb + '</td>' +
          '<td>' + detailBtn + unlockBtn + '</td>' +
          '</tr>';
      }).join('') || '<tr><td colspan=\"6\">No attempts yet.</td></tr>';
    } catch (e) {}
  }
  refresh();
  setInterval(refresh, 10000);
})();
</script>";

echo $OUTPUT->footer();
