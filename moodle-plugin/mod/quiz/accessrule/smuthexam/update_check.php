<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Public JSON update-check endpoint for SmuthExam clients (Windows & Android).
 * Combines Moodle admin version control (minappversion) with GitHub Releases download URLs.
 *
 * @package    quizaccess_smuthexam
 * @copyright  2026 SmuthExam
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('NO_MOODLE_COOKIES', true);
require_once(__DIR__ . '/../../../../config.php');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$minver = trim((string)get_config('quizaccess_smuthexam', 'minappversion'));
$winurl = trim((string)get_config('quizaccess_smuthexam', 'downloadurl_windows'));
$andurl = trim((string)get_config('quizaccess_smuthexam', 'downloadurl_android'));
$winsha = strtolower(trim((string)get_config('quizaccess_smuthexam', 'sha256_windows')));
$andsha = strtolower(trim((string)get_config('quizaccess_smuthexam', 'sha256_android')));

$ghbase = 'https://github.com/dkabayan/SmuthExam/releases/latest/download';

echo json_encode([
    'version'        => $minver,
    'windows_url'    => $winurl !== '' ? $winurl : ($ghbase . '/smuthexam.exe'),
    'android_url'    => $andurl !== '' ? $andurl : ($ghbase . '/smuthexam.apk'),
    'windows_sha256' => $winsha,
    'android_sha256' => $andsha,
    'notes'          => '',
], JSON_UNESCAPED_SLASHES);
