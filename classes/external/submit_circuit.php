<?php
namespace mod_quantumstudio\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;

class submit_circuit extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
        ]);
    }

    public static function execute(int $cmid): array {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/mod/quantumstudio/lib.php');

        $params = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid]);
        $cm = get_coursemodule_from_id('quantumstudio', $params['cmid'], 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/quantumstudio:use', $context);

        $instance = $DB->get_record('quantumstudio', ['id' => $cm->instance], '*', MUST_EXIST);
        if ($instance->mode !== 'assignment') {
            throw new \moodle_exception('notassignmentmode', 'mod_quantumstudio');
        }
        $now = time();
        if (!empty($instance->duedate) && $now > $instance->duedate) {
            throw new \moodle_exception('assignmentclosed', 'mod_quantumstudio');
        }

        $existing = $DB->get_record('quantumstudio_submissions', [
            'quantumstudioid' => $instance->id,
            'userid' => $USER->id,
        ]);
        if (!empty($instance->timelimit)) {
            if (!$existing || empty($existing->timestart)) {
                throw new \moodle_exception('attemptnotstarted', 'mod_quantumstudio');
            }
            if ($existing->status !== 'inprogress') {
                throw new \moodle_exception('attemptclosed', 'mod_quantumstudio');
            }
            $deadline = quantumstudio_get_attempt_deadline($instance, $existing);
            if ($deadline > 0 && $now > $deadline + 15) {
                quantumstudio_finalize_expired_attempt($instance, $instance->course, $USER->id, $existing);
                throw new \moodle_exception('assignmentclosed', 'mod_quantumstudio');
            }
        }

        $circuits = $DB->get_records('quantumstudio_circuits', [
            'quantumstudioid' => $instance->id,
            'userid' => $USER->id,
        ], 'timemodified DESC', '*', 0, 1);
        $circuit = reset($circuits);
        if (!$circuit) {
            throw new \moodle_exception('nocircuittosubmit', 'mod_quantumstudio');
        }

        $grading = quantumstudio_grade_submission($instance, $circuit->circuitjson);
        $matched = $grading['matched'];
        $rawgrade = $grading['rawgrade'];
        $grademax = $grading['grademax'];
        $feedback = $grading['feedback'];

        if ($existing) {
            $existing->circuitjson = $circuit->circuitjson;
            $existing->status = 'submitted';
            $existing->attempt = max(1, (int)$existing->attempt + ($existing->attempt > 0 ? 1 : 0));
            $existing->rawgrade = $rawgrade;
            $existing->feedback = $feedback;
            $existing->timefinish = $now;
            $existing->timemodified = $now;
            $DB->update_record('quantumstudio_submissions', $existing);
        } else {
            $existing = (object)[
                'quantumstudioid' => $instance->id,
                'userid' => $USER->id,
                'circuitjson' => $circuit->circuitjson,
                'status' => 'submitted',
                'attempt' => 1,
                'timestart' => $now,
                'timefinish' => $now,
                'rawgrade' => $rawgrade,
                'feedback' => $feedback,
                'timecreated' => $now,
                'timemodified' => $now,
            ];
            $DB->insert_record('quantumstudio_submissions', $existing);
        }

        quantumstudio_grade_student($instance->course, $instance->id, $USER->id, $rawgrade, $feedback);
        return [
            'matched' => $matched,
            'rawgrade' => $rawgrade,
            'grademax' => $grademax,
            'feedback' => $feedback,
        ];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'matched' => new external_value(PARAM_BOOL, 'Whether the circuit matches the teacher answer'),
            'rawgrade' => new external_value(PARAM_FLOAT, 'Grade awarded'),
            'grademax' => new external_value(PARAM_INT, 'Maximum grade'),
            'feedback' => new external_value(PARAM_TEXT, 'Submission feedback'),
        ]);
    }
}
