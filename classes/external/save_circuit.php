<?php
namespace mod_quantumstudio\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;

class save_circuit extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'name' => new external_value(PARAM_TEXT, 'Circuit name', VALUE_DEFAULT, 'Untitled'),
            'circuit' => new external_value(PARAM_RAW, 'Circuit as JSON string'),
        ]);
    }

    public static function execute(int $cmid, string $name, string $circuit): array {
        global $DB, $USER;
        $params = self::validate_parameters(self::execute_parameters(),
            ['cmid' => $cmid, 'name' => $name, 'circuit' => $circuit]);

        $cm = get_coursemodule_from_id('quantumstudio', $params['cmid'], 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/quantumstudio:use', $context);

        if (strlen($params['circuit']) > 1000000) {
            throw new \moodle_exception('circuittoolarge', 'mod_quantumstudio');
        }
        if (json_decode($params['circuit']) === null) {
            throw new \moodle_exception('invalidjson', 'mod_quantumstudio');
        }

        $instance = $DB->get_record('quantumstudio', ['id' => $cm->instance], '*', MUST_EXIST);
        if ($instance->mode === 'assignment' && !has_capability('moodle/grade:managegrades', $context)) {
            $now = time();
            if (!empty($instance->duedate) && $now > $instance->duedate) {
                throw new \moodle_exception('assignmentclosed', 'mod_quantumstudio');
            }
            if (!empty($instance->timelimit)) {
                require_once($GLOBALS['CFG']->dirroot . '/mod/quantumstudio/lib.php');
                $sub = $DB->get_record('quantumstudio_submissions', [
                    'quantumstudioid' => $instance->id,
                    'userid' => $USER->id,
                ]);
                if (!$sub || empty($sub->timestart)) {
                    throw new \moodle_exception('attemptnotstarted', 'mod_quantumstudio');
                }
                if ($sub->status !== 'inprogress') {
                    throw new \moodle_exception('attemptclosed', 'mod_quantumstudio');
                }
                $deadline = quantumstudio_get_attempt_deadline($instance, $sub);
                if ($deadline > 0 && $now > $deadline + 5) {
                    throw new \moodle_exception('assignmentclosed', 'mod_quantumstudio');
                }
                $sub->circuitjson = $params['circuit'];
                $sub->timemodified = $now;
                $DB->update_record('quantumstudio_submissions', $sub);
            }
        }

        $now = time();
        $existing = $DB->get_record('quantumstudio_circuits', [
            'quantumstudioid' => $cm->instance,
            'userid' => $USER->id,
            'name' => $params['name'],
        ]);
        if ($existing) {
            $existing->circuitjson = $params['circuit'];
            $existing->timemodified = $now;
            $DB->update_record('quantumstudio_circuits', $existing);
            $id = $existing->id;
        } else {
            $id = $DB->insert_record('quantumstudio_circuits', (object)[
                'quantumstudioid' => $cm->instance,
                'userid' => $USER->id,
                'name' => $params['name'],
                'circuitjson' => $params['circuit'],
                'timecreated' => $now,
                'timemodified' => $now,
            ]);
        }
        return ['id' => (int)$id];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Saved circuit id'),
        ]);
    }
}
