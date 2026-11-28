<?php
// Core callbacks for mod_quantumstudio.
defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/classes/local/quantum_circuit.php');

use mod_quantumstudio\local\quantum_circuit;

function quantumstudio_supports($feature) {
    switch ($feature) {
        case FEATURE_MOD_INTRO:
            return true;
        case FEATURE_SHOW_DESCRIPTION:
            return true;
        case FEATURE_MOD_PURPOSE:
            return MOD_PURPOSE_CONTENT;
        case FEATURE_GRADE_HAS_GRADE:
            return true;
        case FEATURE_GRADE_OUTCOMES:
            return true;
        default:
            return null;
    }
}

/**
 * Extract a validated teacher answer circuit JSON string from form submission data,
 * or return empty string if no quantum gates were defined.
 */
function quantumstudio_resolve_teacher_answer($data) {
    $answer = isset($data->teacheranswer) ? trim((string)$data->teacheranswer) : '';
    if ($answer !== '' && quantum_circuit::signature($answer) !== null) {
        return $answer;
    }
    if (isset($data->qasm) || isset($data->operations)) {
        $ops = isset($data->operations) ? json_decode((string)$data->operations, true) : [];
        $qasm = isset($data->qasm) ? trim((string)$data->qasm) : '';
        $qubits = isset($data->qubits) ? max(1, min((int)$data->qubits, quantum_circuit::MAX_QUBITS)) : 2;
        if (is_array($ops) && !empty($ops)) {
            $candidate = json_encode([
                'qasm' => $qasm,
                'qubits' => $qubits,
                'operations' => $ops,
            ]);
            if (quantum_circuit::signature($candidate) !== null) {
                return $candidate;
            }
        }
        if ($qasm !== '' && stripos($qasm, 'OPENQASM') === 0) {
            $parsed = quantum_circuit::parse_qasm($qasm);
            if ($parsed !== null && !empty(quantum_circuit::canonicalize_operations($parsed))) {
                return json_encode($parsed);
            }
        }
    }
    return '';
}

function quantumstudio_add_instance($data, $mform = null) {
    global $DB;
    $data->timecreated = time();
    $data->timemodified = $data->timecreated;
    if (empty($data->height)) {
        $data->height = 700;
    }
    $data->mode = isset($data->mode) ? $data->mode : 'studio';
    $data->teacheranswer = ($data->mode === 'assignment') ? quantumstudio_resolve_teacher_answer($data) : '';
    $data->duedate = isset($data->duedate) ? (int)$data->duedate : 0;
    $data->timelimit = isset($data->timelimit) ? max(0, (int)$data->timelimit) : 0;
    $data->checklimit = isset($data->checklimit) ? max(0, (int)$data->checklimit) : 0;
    $data->checkpenalty = isset($data->checkpenalty) ? max(0.0, min(1.0, (float)$data->checkpenalty)) : 0.0;
    $data->gradingmethod = isset($data->gradingmethod) ? $data->gradingmethod : 'exact';
    $data->shots = isset($data->shots) ? max(100, min((int)$data->shots, 100000)) : 4096;
    $data->tolerance = isset($data->tolerance) ? max(0, min((float)$data->tolerance, 1)) : 0.95;
    $id = $DB->insert_record('quantumstudio', $data);
    quantumstudio_grade_item_update($data, true);
    return $id;
}

function quantumstudio_update_instance($data, $mform = null) {
    global $DB;
    $data->timemodified = time();
    $data->id = $data->instance;
    if (empty($data->height)) {
        $data->height = 700;
    }
    $data->mode = isset($data->mode) ? $data->mode : 'studio';
    if ($data->mode === 'assignment') {
        $answer = quantumstudio_resolve_teacher_answer($data);
        // If no form circuit fields were submitted (e.g. partial API update), preserve existing answer.
        if ($answer === '' && !isset($data->teacheranswer) && !isset($data->operations) && !isset($data->qasm)) {
            $existing = $DB->get_record('quantumstudio', ['id' => $data->instance], 'teacheranswer');
            $answer = $existing ? (string)$existing->teacheranswer : '';
        }
    } else {
        $existing = $DB->get_record('quantumstudio', ['id' => $data->instance], 'teacheranswer');
        $answer = $existing ? (string)$existing->teacheranswer : '';
    }
    $data->teacheranswer = $answer;
    $data->duedate = isset($data->duedate) ? (int)$data->duedate : 0;
    $data->timelimit = isset($data->timelimit) ? max(0, (int)$data->timelimit) : 0;
    $data->checklimit = isset($data->checklimit) ? max(0, (int)$data->checklimit) : 0;
    $data->checkpenalty = isset($data->checkpenalty) ? max(0.0, min(1.0, (float)$data->checkpenalty)) : 0.0;
    $data->gradingmethod = isset($data->gradingmethod) ? $data->gradingmethod : 'exact';
    $data->shots = isset($data->shots) ? max(100, min((int)$data->shots, 100000)) : 4096;
    $data->tolerance = isset($data->tolerance) ? max(0, min((float)$data->tolerance, 1)) : 0.95;
    $updated = $DB->update_record('quantumstudio', $data);
    quantumstudio_grade_item_update($data);
    return $updated;
}

function quantumstudio_delete_instance($id) {
    global $DB;
    $instance = $DB->get_record('quantumstudio', ['id' => $id]);
    if (!$instance) {
        return false;
    }
    quantumstudio_grade_item_delete($instance->course, $id);
    $DB->delete_records('quantumstudio_submissions', ['quantumstudioid' => $id]);
    $DB->delete_records('quantumstudio_circuits', ['quantumstudioid' => $id]);
    $DB->delete_records('quantumstudio', ['id' => $id]);
    return true;
}

function quantumstudio_grade_item_update($instance, $resetgrades = false) {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');
    $item = [
        'itemname' => $instance->name,
        'gradetype' => GRADE_TYPE_VALUE,
        'grademax' => isset($instance->grade) ? (int)$instance->grade : 100,
        'grademin' => 0,
    ];
    if (($instance->mode ?? 'studio') !== 'assignment') {
        $item['gradetype'] = GRADE_TYPE_NONE;
    }
    return grade_update('mod/quantumstudio', $instance->course, 'mod', 'quantumstudio',
        $instance->id, 0, null, $item);
}

function quantumstudio_grade_item_delete($courseid, $instanceid) {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');
    $instance = (object)['itemtype' => 'mod', 'itemmodule' => 'quantumstudio',
        'iteminstance' => $instanceid, 'courseid' => 0, 'id' => 0];
    return grade_update('mod/quantumstudio', $courseid, 'mod', 'quantumstudio', $instanceid, 0,
        null, ['deleted' => 1]);
}

function quantumstudio_grade_student($courseid, $instanceid, $userid, $rawgrade, $feedback = '') {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');
    $grade = (object)[
        'userid' => $userid,
        'rawgrade' => $rawgrade,
        'feedback' => $feedback,
        'feedbackformat' => FORMAT_PLAIN,
    ];
    return grade_update('mod/quantumstudio', $courseid, 'mod', 'quantumstudio',
        $instanceid, 0, $grade);
}

function quantumstudio_circuits_match($submittedjson, $expectedjson) {
    $comparison = quantum_circuit::compare_exact($submittedjson, $expectedjson);
    return $comparison['matched'];
}

function quantumstudio_circuit_signature($circuit) {
    return quantum_circuit::signature($circuit);
}

function quantumstudio_normalize_angle($angle) {
    return quantum_circuit::normalize_angle((string)$angle);
}

function quantumstudio_circuit_comparison($submittedjson, $expectedjson) {
    return quantum_circuit::compare_exact($submittedjson, $expectedjson);
}

/**
 * Grade a student circuit submission against the activity's teacher answer.
 * Supports full marks on match and proportional partial credit for partially correct circuits.
 *
 * @param object $instance Activity record from {quantumstudio}
 * @param string $submittedjson Submitted circuit JSON or OpenQASM string
 * @return array{matched: bool, score: float, rawgrade: float, grademax: int, feedback: string}
 */
function quantumstudio_grade_submission($instance, $submittedjson) {
    $grademax = isset($instance->grade) ? (int)$instance->grade : 100;
    $answer = trim((string)($instance->teacheranswer ?? ''));
    $gradingmethod = $instance->gradingmethod ?? 'exact';

    $expparsed = quantum_circuit::parse_circuit($answer);
    if ($answer === '' || $expparsed === null || empty(quantum_circuit::canonicalize_operations($expparsed))) {
        return [
            'matched' => false,
            'score' => 0.0,
            'rawgrade' => 0.0,
            'grademax' => $grademax,
            'feedback' => get_string('submissionnotmatched', 'mod_quantumstudio') .
                ' The teacher has not saved an answer circuit.',
        ];
    }

    $subparsed = quantum_circuit::parse_circuit($submittedjson);
    if ($subparsed === null || empty(quantum_circuit::canonicalize_operations($subparsed))) {
        return [
            'matched' => false,
            'score' => 0.0,
            'rawgrade' => 0.0,
            'grademax' => $grademax,
            'feedback' => get_string('submissionnotmatched', 'mod_quantumstudio') .
                ' No quantum gates were placed in the submitted circuit.',
        ];
    }

    $comparison = quantum_circuit::compare_exact($submittedjson, $answer);

    if ($gradingmethod === 'probability') {
        $tolerance = isset($instance->tolerance) ? (float)$instance->tolerance : 0.95;

        if ($subparsed['qubits'] !== $expparsed['qubits']) {
            $partialscore = round(0.7 * $comparison['score'], 4);
            $rawgrade = ($grademax > 0 && $partialscore > 0.0)
                ? min((float)$grademax - 0.01, round((float)$grademax * $partialscore, 2))
                : 0.0;
            $percent = round($partialscore * 100, 1);
            $feedback = ($rawgrade > 0
                ? get_string('submissionpartial', 'mod_quantumstudio', $percent)
                : get_string('submissionnotmatched', 'mod_quantumstudio')) .
                " Qubit count differs: submitted {$subparsed['qubits']}, expected {$expparsed['qubits']}.";
            return [
                'matched' => false,
                'score' => $partialscore,
                'rawgrade' => $rawgrade,
                'grademax' => $grademax,
                'feedback' => $feedback,
            ];
        }

        $fidelity = quantum_circuit::unitary_fidelity($submittedjson, $answer);

        if ($fidelity !== null) {
            $similarity = $fidelity;
        } else {
            // Fallback to remote simulation only if an unsupported OpenQASM gate is present.
            $studentqasm = quantumstudio_extract_qasm($submittedjson);
            $expectedqasm = quantumstudio_extract_qasm($answer);
            if ($studentqasm === '' || $expectedqasm === '') {
                return [
                    'matched' => false,
                    'score' => 0.0,
                    'rawgrade' => 0.0,
                    'grademax' => $grademax,
                    'feedback' => 'The submission or teacher answer could not be converted to OpenQASM.',
                ];
            }
            $shots = isset($instance->shots) ? (int)$instance->shots : 4096;
            $studentcounts = quantumstudio_simulate_qasm($studentqasm, $shots);
            $expectedcounts = quantumstudio_simulate_qasm($expectedqasm, $shots);
            $similarity = quantumstudio_probability_similarity($studentcounts, $expectedcounts);
        }

        $matched = ($similarity >= $tolerance);
        if ($matched) {
            $score = 1.0;
            $rawgrade = (float)$grademax;
            $feedback = get_string('submissionmatched', 'mod_quantumstudio') .
                ' Similarity: ' . round($similarity * 100, 2) . '%';
        } else {
            $score = min(0.99, max($similarity, 0.7 * $comparison['score']));
            $rawgrade = ($grademax > 0 && $score > 0.0)
                ? min((float)$grademax - 0.01, round((float)$grademax * $score, 2))
                : 0.0;
            $percent = round($score * 100, 1);
            $feedback = ($rawgrade > 0
                ? get_string('submissionpartial', 'mod_quantumstudio', $percent)
                : get_string('submissionnotmatched', 'mod_quantumstudio')) .
                ' Similarity: ' . round($similarity * 100, 2) . '%';
        }

        return [
            'matched' => $matched,
            'score' => $score,
            'rawgrade' => $rawgrade,
            'grademax' => $grademax,
            'feedback' => $feedback,
        ];
    }

    $matched = $comparison['matched'];
    $score = $comparison['score'];
    if ($matched) {
        $rawgrade = (float)$grademax;
        $feedback = get_string('submissionmatched', 'mod_quantumstudio');
    } else {
        $rawgrade = ($grademax > 0 && $score > 0.0)
            ? min((float)$grademax - 0.01, round((float)$grademax * $score, 2))
            : 0.0;
        $percent = round($score * 100, 1);
        $feedback = ($rawgrade > 0
            ? get_string('submissionpartial', 'mod_quantumstudio', $percent)
            : get_string('submissionnotmatched', 'mod_quantumstudio')) .
            ' Differences: ' . implode(' ', $comparison['differences']);
    }

    return [
        'matched' => $matched,
        'score' => $score,
        'rawgrade' => $rawgrade,
        'grademax' => $grademax,
        'feedback' => $feedback,
    ];
}

/**
 * Compute the effective closing timestamp for a student attempt, or 0 if unlimited.
 */
function quantumstudio_get_attempt_deadline($instance, $submission = null): int {
    $duedate = !empty($instance->duedate) ? (int)$instance->duedate : 0;
    $timelimit = !empty($instance->timelimit) ? (int)$instance->timelimit : 0;
    if ($timelimit > 0 && $submission && !empty($submission->timestart)) {
        $limitend = (int)$submission->timestart + $timelimit;
        return $duedate > 0 ? min($limitend, $duedate) : $limitend;
    }
    return $duedate;
}

/**
 * Return the most recent non-empty draft circuit JSON for a user on an assignment.
 */
function quantumstudio_get_latest_draft_json(int $instanceid, int $userid, $submission = null): string {
    global $DB;
    $subjson = ($submission && !empty($submission->circuitjson)) ? (string)$submission->circuitjson : '';
    $subtime = ($submission && !empty($submission->timemodified)) ? (int)$submission->timemodified : 0;

    $draft = $DB->get_record('quantumstudio_circuits', [
        'quantumstudioid' => $instanceid,
        'userid' => $userid,
        'name' => '__assignment_draft__',
    ]);
    if ($draft && !empty($draft->circuitjson) && (int)$draft->timemodified >= $subtime) {
        return (string)$draft->circuitjson;
    }
    return $subjson;
}

/**
 * Deduct configured check penalty from a raw grade based on checks used.
 */
function quantumstudio_apply_check_penalty($instance, float $rawgrade, int $checkcount): float {
    $penaltyrate = isset($instance->checkpenalty) ? (float)$instance->checkpenalty : 0.0;
    $maxgrade = isset($instance->grade) ? (float)$instance->grade : 100.0;
    $checks = max(0, $checkcount);
    if ($penaltyrate <= 0.0 || $checks <= 0 || $maxgrade <= 0.0) {
        return round($rawgrade, 2);
    }
    $deduction = $maxgrade * $penaltyrate * $checks;
    return round(max(0.0, $rawgrade - $deduction), 2);
}

/**
 * Automatically close and grade an in-progress timed attempt whose deadline has passed.
 */
function quantumstudio_finalize_expired_attempt($instance, int $courseid, int $userid, $submission = null) {
    global $DB;
    if (empty($instance->timelimit) || !$submission || $submission->status !== 'inprogress') {
        return $submission;
    }
    $deadline = quantumstudio_get_attempt_deadline($instance, $submission);
    $now = time();
    if ($deadline <= 0 || $now <= $deadline) {
        return $submission;
    }

    $draftjson = quantumstudio_get_latest_draft_json((int)$instance->id, $userid, $submission);
    if (trim($draftjson) !== '') {
        $grading = quantumstudio_grade_submission($instance, $draftjson);
        $rawgrade = quantumstudio_apply_check_penalty($instance, $grading['rawgrade'], (int)($submission->checkcount ?? 0));
        $feedback = get_string('timeexpired', 'mod_quantumstudio') . ' ' . $grading['feedback'];
        $submission->circuitjson = $draftjson;
    } else {
        $rawgrade = 0.0;
        $feedback = get_string('timeexpired', 'mod_quantumstudio');
    }

    $submission->status = 'submitted';
    $submission->attempt = max(1, (int)$submission->attempt);
    $submission->rawgrade = $rawgrade;
    $submission->feedback = $feedback;
    $submission->timefinish = $deadline;
    $submission->timemodified = $now;
    $DB->update_record('quantumstudio_submissions', $submission);
    quantumstudio_grade_student($courseid, $instance->id, $userid, $rawgrade, $feedback);

    return $submission;
}

function quantumstudio_sort_json(&$value) {
    if (!is_array($value)) {
        return;
    }
    $keys = array_keys($value);
    $islist = $keys === range(0, count($value) - 1);
    if ($islist) {
        foreach ($value as &$item) {
            quantumstudio_sort_json($item);
        }
        unset($item);
        return;
    }
    ksort($value, SORT_STRING);
    foreach ($value as &$item) {
        quantumstudio_sort_json($item);
    }
    unset($item);
}

function quantumstudio_extract_qasm($savedvalue) {
    $savedvalue = trim((string)$savedvalue);
    if ($savedvalue === '') {
        return '';
    }
    if (stripos($savedvalue, 'OPENQASM') === 0) {
        return quantumstudio_normalize_qasm_measurements($savedvalue);
    }
    $decoded = json_decode($savedvalue, true);
    if (!is_array($decoded)) {
        return '';
    }
    foreach (['qasm', 'code', 'circuit'] as $key) {
        if (isset($decoded[$key]) && is_string($decoded[$key]) && trim($decoded[$key]) !== '') {
            $qasm = trim($decoded[$key]);
            if (stripos($qasm, 'OPENQASM') === 0) {
                return quantumstudio_normalize_qasm_measurements($qasm);
            }
        }
    }

    $operations = null;
    if (isset($decoded['operations']) && is_array($decoded['operations'])) {
        $operations = $decoded['operations'];
    }
    $qubits = isset($decoded['qubits']) ? max(1, min((int)$decoded['qubits'], 8)) : 2;
    if ($operations !== null) {
        return quantumstudio_operations_to_qasm($qubits, $operations);
    }
    return '';
}

function quantumstudio_normalize_qasm_measurements($qasm) {
    $lower = strtolower($qasm);
    if (strpos($lower, 'measure') !== false) {
        return trim($qasm);
    }
    $qubitcount = 0;
    if (preg_match('/qreg\s+q\s*\[\s*(\d+)\s*\]/i', $qasm, $matches)) {
        $qubitcount = (int)$matches[1];
    }
    if ($qubitcount <= 0) {
        return trim($qasm);
    }
    $qasm = rtrim(trim($qasm));
    for ($q = 0; $q < $qubitcount; $q++) {
        $qasm .= "\nmeasure q[$q] -> c[$q];";
    }
    return $qasm;
}

function quantumstudio_operations_to_qasm($qubits, $operations) {
    return quantum_circuit::operations_to_qasm((int)$qubits, is_array($operations) ? $operations : []);
}

function quantumstudio_simulate_qasm($qasm, $shots) {
    global $CFG;
    require_once($CFG->libdir . '/filelib.php');
    $apiurl = rtrim((string)get_config('mod_quantumstudio', 'apiurl'), '/');
    if ($apiurl === '' || preg_match('#quantum-studio-[0-9]+\.onrender\.com#i', $apiurl)) {
        $apiurl = 'https://quantum-studio-2.onrender.com';
    }
    if ($apiurl === '') {
        throw new moodle_exception('noapiurl', 'mod_quantumstudio');
    }
    $headers = ['Content-Type: application/json'];
    $apikey = get_config('mod_quantumstudio', 'apikey');
    if (!empty($apikey)) {
        $headers[] = 'Authorization: Bearer ' . $apikey;
    }
    $curl = new curl();
    $curl->setHeader($headers);
    $body = json_encode([
        'qasm' => $qasm,
        'shots' => max(100, min((int)$shots, 100000)),
        'mode' => 'qasm',
    ]);
    $response = $curl->post($apiurl . '/simulate', $body, ['CURLOPT_TIMEOUT' => 60]);
    $info = $curl->get_info();
    if ($curl->get_errno() || ($info['http_code'] ?? 0) >= 400) {
        throw new moodle_exception('simulationfailed', 'mod_quantumstudio');
    }
    $decoded = json_decode($response, true);
    if (!is_array($decoded) || !isset($decoded['counts']) || !is_array($decoded['counts'])) {
        throw new moodle_exception('simulationfailed', 'mod_quantumstudio');
    }
    return $decoded['counts'];
}

/**
 * Returns per-instance metadata used by Moodle's course view.
 * Assignment mode gets the standard Quiz icon; Studio mode keeps the quantum atom icon.
 *
 * @param stdClass $coursemodule Row from {course_modules}.
 * @return cached_cm_info|null
 */
function quantumstudio_get_coursemodule_info($coursemodule) {
    global $DB;
    $instance = $DB->get_record('quantumstudio', ['id' => $coursemodule->instance], 'id, name, mode');
    if (!$instance) {
        return null;
    }
    $info = new cached_cm_info();
    if ($instance->mode === 'assignment') {
        // Show the standard Quiz icon for graded circuit assessments so students
        // can tell at a glance that this is a graded activity, not a free-practice studio.
        $info->icon = 'monologo';
        $info->iconcomponent = 'mod_quiz';
        $info->customdata['filtericon'] = true;
    }
    // Studio (practice) mode: leave icon empty → Moodle uses the plugin's own monologo.svg (quantum atom).
    return $info;
}

function quantumstudio_probability_similarity($studentcounts, $expectedcounts) {
    $sumstudent = array_sum(array_map('intval', $studentcounts));
    $sumexpected = array_sum(array_map('intval', $expectedcounts));
    if ($sumstudent <= 0 || $sumexpected <= 0) {
        return 0.0;
    }
    $student = [];
    foreach ($studentcounts as $state => $count) {
        $student[(string)$state] = ((int)$count) / $sumstudent;
    }
    $expected = [];
    foreach ($expectedcounts as $state => $count) {
        $expected[(string)$state] = ((int)$count) / $sumexpected;
    }
    $states = array_unique(array_merge(array_keys($student), array_keys($expected)));
    $coefficient = 0.0;
    foreach ($states as $state) {
        $coefficient += sqrt(($student[$state] ?? 0.0) * ($expected[$state] ?? 0.0));
    }
    return max(0.0, min(1.0, $coefficient));
}
