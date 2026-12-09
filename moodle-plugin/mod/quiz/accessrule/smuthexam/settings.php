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

if ($hassiteconfig) {
    $settings->add(new admin_setting_heading(
        'quizaccess_smuthexam/generalheading',
        get_string('settings_general', 'quizaccess_smuthexam'),
        ''
    ));

    $settings->add(new admin_setting_configpasswordunmask(
        'quizaccess_smuthexam/secrettoken',
        get_string('settings_secrettoken', 'quizaccess_smuthexam'),
        get_string('settings_secrettoken_desc', 'quizaccess_smuthexam'),
        ''
    ));

    $settings->add(new admin_setting_configtext(
        'quizaccess_smuthexam/minappversion',
        get_string('settings_minappversion', 'quizaccess_smuthexam'),
        get_string('settings_minappversion_desc', 'quizaccess_smuthexam'),
        '1.0',
        PARAM_TEXT
    ));

    $settings->add(new admin_setting_configtext(
        'quizaccess_smuthexam/graceperiod',
        get_string('settings_graceperiod', 'quizaccess_smuthexam'),
        get_string('settings_graceperiod_desc', 'quizaccess_smuthexam'),
        '1',
        PARAM_INT
    ));

    $settings->add(new admin_setting_configtext(
        'quizaccess_smuthexam/heartbeattimeout',
        get_string('settings_heartbeattimeout', 'quizaccess_smuthexam'),
        get_string('settings_heartbeattimeout_desc', 'quizaccess_smuthexam'),
        '90',
        PARAM_INT
    ));

    $settings->add(new admin_setting_configtext(
        'quizaccess_smuthexam/maxdeviceresets',
        get_string('settings_maxdeviceresets', 'quizaccess_smuthexam'),
        get_string('settings_maxdeviceresets_desc', 'quizaccess_smuthexam'),
        '0',
        PARAM_INT
    ));

    $settings->add(new admin_setting_configtext(
        'quizaccess_smuthexam/logretentiondays',
        get_string('settings_logretentiondays', 'quizaccess_smuthexam'),
        get_string('settings_logretentiondays_desc', 'quizaccess_smuthexam'),
        '365',
        PARAM_INT
    ));

    $settings->add(new admin_setting_configtext(
        'quizaccess_smuthexam/downloadurl_windows',
        get_string('settings_downloadurl_windows', 'quizaccess_smuthexam'),
        get_string('settings_downloadurl_windows_desc', 'quizaccess_smuthexam'),
        '',
        PARAM_URL
    ));

    $settings->add(new admin_setting_configtext(
        'quizaccess_smuthexam/downloadurl_android',
        get_string('settings_downloadurl_android', 'quizaccess_smuthexam'),
        get_string('settings_downloadurl_android_desc', 'quizaccess_smuthexam'),
        '',
        PARAM_URL
    ));

    $settings->add(new admin_setting_configtext(
        'quizaccess_smuthexam/sha256_windows',
        get_string('settings_sha256_windows', 'quizaccess_smuthexam'),
        get_string('settings_sha256_windows_desc', 'quizaccess_smuthexam'),
        '',
        PARAM_ALPHANUM
    ));

    $settings->add(new admin_setting_configtext(
        'quizaccess_smuthexam/sha256_android',
        get_string('settings_sha256_android', 'quizaccess_smuthexam'),
        get_string('settings_sha256_android_desc', 'quizaccess_smuthexam'),
        '',
        PARAM_ALPHANUM
    ));

    $settings->add(new admin_setting_heading(
        'quizaccess_smuthexam/defaultsheading',
        get_string('settings_defaults', 'quizaccess_smuthexam'),
        ''
    ));

    $settings->add(new admin_setting_configcheckbox(
        'quizaccess_smuthexam/default_requireapp',
        get_string('settings_default_requireapp', 'quizaccess_smuthexam'),
        get_string('settings_default_requireapp_desc', 'quizaccess_smuthexam'),
        0
    ));

    $settings->add(new admin_setting_configtext(
        'quizaccess_smuthexam/default_maxviolations',
        get_string('settings_default_maxviolations', 'quizaccess_smuthexam'),
        get_string('settings_default_maxviolations_desc', 'quizaccess_smuthexam'),
        '3',
        PARAM_INT
    ));

    $actions = [
        'warn'       => get_string('action_warn', 'quizaccess_smuthexam'),
        'lock'       => get_string('action_lock', 'quizaccess_smuthexam'),
        'autosubmit' => get_string('action_autosubmit', 'quizaccess_smuthexam'),
    ];
    $settings->add(new admin_setting_configselect(
        'quizaccess_smuthexam/default_violationaction',
        get_string('settings_default_violationaction', 'quizaccess_smuthexam'),
        get_string('settings_default_violationaction_desc', 'quizaccess_smuthexam'),
        'warn',
        $actions
    ));
}
