<?php
// Web service functions callable from JavaScript (AJAX).
defined('MOODLE_INTERNAL') || die();

$functions = [
    'mod_quantumstudio_save_circuit' => [
        'classname' => 'mod_quantumstudio\external\save_circuit',
        'description' => 'Save the current user\'s circuit.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/quantumstudio:use',
    ],
    'mod_quantumstudio_get_circuit' => [
        'classname' => 'mod_quantumstudio\external\get_circuit',
        'description' => 'Load the current user\'s saved circuit.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'mod/quantumstudio:use',
    ],
    'mod_quantumstudio_run_simulation' => [
        'classname' => 'mod_quantumstudio\external\run_simulation',
        'description' => 'Send a circuit to the simulation backend and return the result.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'mod/quantumstudio:use',
    ],
    'mod_quantumstudio_submit_circuit' => [
        'classname' => 'mod_quantumstudio\external\submit_circuit',
        'description' => 'Submit the latest saved circuit for an assignment and compare it with the teacher answer.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/quantumstudio:use',
    ],
    'mod_quantumstudio_set_teacher_answer' => [
        'classname' => 'mod_quantumstudio\external\set_teacher_answer',
        'description' => 'Save a teacher-built circuit as the assignment reference answer.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'moodle/grade:managegrades',
    ],
];
