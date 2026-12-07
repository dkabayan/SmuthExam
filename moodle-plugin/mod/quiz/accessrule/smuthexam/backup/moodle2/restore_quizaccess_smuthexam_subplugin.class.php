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

require_once($CFG->dirroot . '/mod/quiz/backup/moodle2/restore_mod_quiz_access_subplugin.class.php');

/**
 * Restore subplugin for quizaccess_smuthexam.
 */
class restore_quizaccess_smuthexam_subplugin extends restore_mod_quiz_access_subplugin {

    /**
     * Define paths for restore.
     *
     * @return array
     */
    protected function define_quiz_subplugin_structure() {
        $paths = [];
        $elename = $this->get_namefor('');
        $elepath = $this->get_pathfor('/quizaccess_smuthexam');
        $paths[] = new restore_path_element($elename, $elepath);
        return $paths;
    }

    /**
     * Process restored quizaccess_smuthexam settings.
     *
     * @param array $data
     */
    public function process_quizaccess_smuthexam($data): void {
        global $DB;

        $data = (object)$data;
        $data->quizid = $this->get_new_parentid('quiz');
        $DB->insert_record('quizaccess_smuthexam', $data);
    }
}
