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

namespace quizaccess_smuthexam;

defined('MOODLE_INTERNAL') || die();

/**
 * Helper to notify proctors/teachers on critical exam events (FR-32).
 */
class notifier {

    /**
     * Send a Moodle notification to all users with viewreport capability in the quiz context.
     *
     * @param \context_module $context
     * @param int $courseid
     * @param string $subject
     * @param string $body
     * @param \moodle_url|null $contexturl
     */
    public static function notify_proctors(
        \context_module $context,
        int $courseid,
        string $subject,
        string $body,
        ?\moodle_url $contexturl = null
    ): void {
        $recipients = get_users_by_capability($context, 'quizaccess/smuthexam:viewreport', 'u.*');
        if (empty($recipients)) {
            return;
        }

        $noreply = \core_user::get_noreply_user();
        foreach ($recipients as $user) {
            $msg = new \core\message\message();
            $msg->component         = 'quizaccess_smuthexam';
            $msg->name              = 'proctoralert';
            $msg->userfrom          = $noreply;
            $msg->userto            = $user;
            $msg->subject           = $subject;
            $msg->fullmessage       = $body;
            $msg->fullmessageformat = FORMAT_PLAIN;
            $msg->fullmessagehtml   = '<p>' . s($body) . '</p>';
            $msg->smallmessage      = $subject;
            $msg->notification      = 1;
            $msg->courseid          = $courseid;
            if ($contexturl) {
                $msg->contexturl     = $contexturl->out(false);
                $msg->contexturlname = get_string('dashboard_title', 'quizaccess_smuthexam');
            }
            @message_send($msg);
        }
    }
}
