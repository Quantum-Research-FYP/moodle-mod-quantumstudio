<?php
namespace mod_quantumstudio\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;

class get_circuit extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'name' => new external_value(PARAM_TEXT, 'Circuit name; empty = most recently saved', VALUE_DEFAULT, ''),
        ]);
    }

    public static function execute(int $cmid, string $name = ''): array {
        global $DB, $USER;
        $params = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid, 'name' => $name]);

        $cm = get_coursemodule_from_id('quantumstudio', $params['cmid'], 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/quantumstudio:use', $context);

        $conditions = ['quantumstudioid' => $cm->instance, 'userid' => $USER->id];
        if ($params['name'] !== '') {
            $conditions['name'] = $params['name'];
        }
        $rows = $DB->get_records('quantumstudio_circuits', $conditions, 'timemodified DESC', '*', 0, 1);
        $row = reset($rows);
        if (!$row) {
            return ['found' => false, 'name' => '', 'circuit' => ''];
        }
        return ['found' => true, 'name' => $row->name, 'circuit' => $row->circuitjson];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'found' => new external_value(PARAM_BOOL, 'Whether a circuit was found'),
            'name' => new external_value(PARAM_TEXT, 'Circuit name'),
            'circuit' => new external_value(PARAM_RAW, 'Circuit JSON'),
        ]);
    }
}
