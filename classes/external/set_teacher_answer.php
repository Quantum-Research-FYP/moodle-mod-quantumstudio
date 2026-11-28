<?php
namespace mod_quantumstudio\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;

class set_teacher_answer extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'circuit' => new external_value(PARAM_RAW, 'Teacher circuit as JSON or OpenQASM'),
        ]);
    }

    public static function execute(int $cmid, string $circuit): array {
        global $DB;
        $params = self::validate_parameters(self::execute_parameters(),
            ['cmid' => $cmid, 'circuit' => $circuit]);

        $cm = get_coursemodule_from_id('quantumstudio', $params['cmid'], 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('moodle/grade:managegrades', $context);

        $instance = $DB->get_record('quantumstudio', ['id' => $cm->instance], '*', MUST_EXIST);
        $instance->teacheranswer = trim($params['circuit']);
        $instance->timemodified = time();
        $DB->update_record('quantumstudio', $instance);
        return ['saved' => true];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'saved' => new external_value(PARAM_BOOL, 'Whether the reference circuit was saved'),
        ]);
    }
}
