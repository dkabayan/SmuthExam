<?php
defined('MOODLE_INTERNAL') || die();

$plugin->component = 'local_smuthexam';
$plugin->version   = 2026112500;
$plugin->requires  = 2022112800; // Moodle 4.1 LTS.
$plugin->maturity  = MATURITY_STABLE;
$plugin->release   = '1.0.0';
$plugin->dependencies = [
    'quizaccess_smuthexam' => ANY_VERSION,
];
