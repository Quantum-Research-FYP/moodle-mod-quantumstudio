<?php
// Page students see: embeds Quantum Studio via SSO launch.
require('../../config.php');

$id       = required_param('id', PARAM_INT); // Course module id.
$cm       = get_coursemodule_from_id('quantumstudio', $id, 0, false, MUST_EXIST);
$course   = get_course($cm->course);
$instance = $DB->get_record('quantumstudio', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/quantumstudio:view', $context);
require_once($CFG->dirroot . '/mod/quantumstudio/lib.php');

$PAGE->set_url('/mod/quantumstudio/view.php', ['id' => $cm->id]);
$PAGE->set_title(format_string($instance->name));
$PAGE->set_heading(format_string($course->fullname));

echo $OUTPUT->header();
echo $OUTPUT->heading(format_string($instance->name));
if (trim(strip_tags($instance->intro))) {
    echo $OUTPUT->box(format_module_intro('quantumstudio', $instance, $cm->id), 'generalbox mod_introbox');
}

$isassignment = ($instance->mode === 'assignment');
$isteacher = has_capability('moodle/grade:managegrades', $context);

if ($isassignment) {
    $action = optional_param('qsaction', '', PARAM_ALPHA);
    $now = time();

    if ($action === 'start' && !$isteacher && confirm_sesskey()) {
        if (!empty($instance->duedate) && $now > $instance->duedate) {
            echo $OUTPUT->notification(get_string('assignmentclosed', 'mod_quantumstudio'), 'error');
        } else if (!empty($instance->timelimit)) {
            $existing = $DB->get_record('quantumstudio_submissions', [
                'quantumstudioid' => $instance->id,
                'userid' => $USER->id,
            ]);
            if (!$existing) {
                $DB->insert_record('quantumstudio_submissions', (object)[
                    'quantumstudioid' => $instance->id,
                    'userid' => $USER->id,
                    'circuitjson' => '',
                    'status' => 'inprogress',
                    'attempt' => 0,
                    'timestart' => $now,
                    'timefinish' => 0,
                    'rawgrade' => null,
                    'feedback' => '',
                    'timecreated' => $now,
                    'timemodified' => $now,
                ]);
            } else if (empty($existing->timestart)) {
                $existing->status = 'inprogress';
                $existing->timestart = $now;
                $existing->timefinish = 0;
                $existing->timemodified = $now;
                $DB->update_record('quantumstudio_submissions', $existing);
            }
            redirect($PAGE->url);
        }
    }

    if (!$isteacher && !empty($instance->timelimit)) {
        $prechecksub = $DB->get_record('quantumstudio_submissions', [
            'quantumstudioid' => $instance->id,
            'userid' => $USER->id,
        ]);
        // Only auto-expire on GET/page view or after the 15s grace period on submit.
        if ($prechecksub && $prechecksub->status === 'inprogress') {
            $deadline = quantumstudio_get_attempt_deadline($instance, $prechecksub);
            $grace = ($action === 'submit') ? 15 : 0;
            if ($deadline > 0 && $now > $deadline + $grace) {
                $expired = quantumstudio_finalize_expired_attempt($instance, $course->id, $USER->id, $prechecksub);
                echo $OUTPUT->notification(
                    get_string('timeexpired', 'mod_quantumstudio') . ' ' .
                    get_string('grade') . ': ' . s((string)$expired->rawgrade) . '/' . (int)$instance->grade,
                    'warning'
                );
            }
        }
    }

    if ($action !== '' && $action !== 'start' && confirm_sesskey()) {
        if ($action === 'saveanswer' && $isteacher) {
            $qasm = required_param('qasm', PARAM_RAW);
            $operations = optional_param('operations', '[]', PARAM_RAW);
            $qubits = required_param('qubits', PARAM_INT);
            $decodedops = json_decode($operations, true);
            $candidate = json_encode([
                'qasm' => trim($qasm),
                'qubits' => max(1, min((int)$qubits, 8)),
                'operations' => is_array($decodedops) ? $decodedops : [],
            ]);
            if (trim($qasm) === '' || !is_array($decodedops) ||
                \mod_quantumstudio\local\quantum_circuit::signature($candidate) === null) {
                echo $OUTPUT->notification(get_string('invalidassignmentcircuit', 'mod_quantumstudio'), 'error');
            } else {
                $instance->teacheranswer = $candidate;
                $instance->timemodified = time();
                $DB->update_record('quantumstudio', $instance);
                echo $OUTPUT->notification(get_string('teacheranswersaved', 'mod_quantumstudio'), 'success');
            }
        } else if ($action === 'submit' && !$isteacher) {
            $submission = $DB->get_record('quantumstudio_submissions', [
                'quantumstudioid' => $instance->id,
                'userid' => $USER->id,
            ]);
            $timedblocked = false;
            if (!empty($instance->timelimit)) {
                if (!$submission || empty($submission->timestart)) {
                    echo $OUTPUT->notification(get_string('attemptnotstarted', 'mod_quantumstudio'), 'error');
                    $timedblocked = true;
                } else if ($submission->status !== 'inprogress') {
                    echo $OUTPUT->notification(get_string('attemptclosed', 'mod_quantumstudio'), 'warning');
                    $timedblocked = true;
                } else {
                    $deadline = quantumstudio_get_attempt_deadline($instance, $submission);
                    if ($deadline > 0 && $now > $deadline + 15) {
                        $timedblocked = true;
                    }
                }
            }
            if ($timedblocked) {
                // Already handled above.
            } else if (!empty($instance->duedate) && $now > $instance->duedate + (!empty($instance->timelimit) ? 15 : 0)) {
                echo $OUTPUT->notification(get_string('assignmentclosed', 'mod_quantumstudio'), 'error');
            } else {
                $qasm = trim(required_param('qasm', PARAM_RAW));
                $operations = optional_param('operations', '[]', PARAM_RAW);
                $qubits = required_param('qubits', PARAM_INT);
                $autoexpired = optional_param('autoexpired', 0, PARAM_INT);
                $decodedops = json_decode($operations, true);
                $submitted = json_encode([
                    'qasm' => $qasm,
                    'qubits' => max(1, min((int)$qubits, 8)),
                    'operations' => is_array($decodedops) ? $decodedops : [],
                ]);
                if ($qasm === '' || !is_array($decodedops)) {
                    echo $OUTPUT->notification(get_string('invalidassignmentcircuit', 'mod_quantumstudio'), 'warning');
                } else {
                    $grading = quantumstudio_grade_submission($instance, $submitted);
                    $matched = $grading['matched'];
                    $usedchecks = $submission ? (int)$submission->checkcount : 0;
                    $rawgrade = quantumstudio_apply_check_penalty($instance, $grading['rawgrade'], $usedchecks);
                    $feedback = $grading['feedback'];
                    $deduction = round($grading['rawgrade'] - $rawgrade, 2);
                    if ($deduction > 0) {
                        $feedback .= ' ' . get_string('checkpenalty_applied', 'mod_quantumstudio', (object)[
                            'deduction' => $deduction,
                            'checks' => $usedchecks,
                        ]);
                    }
                    if ($autoexpired && !empty($instance->timelimit)) {
                        $feedback = get_string('timeexpired', 'mod_quantumstudio') . ' ' . $feedback;
                    }
                    if ($submission) {
                        $submission->circuitjson = $submitted;
                        $submission->status = 'submitted';
                        $submission->attempt = max(1, (int)$submission->attempt + ($submission->attempt > 0 ? 1 : 0));
                        $submission->rawgrade = $rawgrade;
                        $submission->feedback = $feedback;
                        $submission->timefinish = $now;
                        $submission->timemodified = $now;
                        $DB->update_record('quantumstudio_submissions', $submission);
                    } else {
                        $DB->insert_record('quantumstudio_submissions', (object)[
                            'quantumstudioid' => $instance->id,
                            'userid' => $USER->id,
                            'circuitjson' => $submitted,
                            'status' => 'submitted',
                            'attempt' => 1,
                            'timestart' => $now,
                            'timefinish' => $now,
                            'rawgrade' => $rawgrade,
                            'feedback' => $feedback,
                            'timecreated' => $now,
                            'timemodified' => $now,
                        ]);
                    }
                    quantumstudio_grade_student($course->id, $instance->id, $USER->id, $rawgrade, $feedback);
                    echo $OUTPUT->notification(
                        $feedback . ' ' . get_string('grade') . ': ' . $rawgrade . '/' . (int)$instance->grade,
                        $matched ? 'success' : ($rawgrade > 0 ? 'info' : 'warning')
                    );
                }
            }
        } else if ($action === 'checkonly' && !$isteacher) {
            // "Check my answer" — grade the circuit, increment checkcount, and keep submission open.
            $timedblocked = false;
            $sub = $DB->get_record('quantumstudio_submissions', [
                'quantumstudioid' => $instance->id,
                'userid'          => $USER->id,
            ]);
            $checklimit = isset($instance->checklimit) ? (int)$instance->checklimit : 0;
            $usedchecks = $sub ? (int)$sub->checkcount : 0;

            if (!empty($instance->timelimit)) {
                if (!$sub || empty($sub->timestart)) {
                    echo $OUTPUT->notification(get_string('attemptnotstarted', 'mod_quantumstudio'), 'error');
                    $timedblocked = true;
                } else if ($sub->status !== 'inprogress') {
                    echo $OUTPUT->notification(get_string('attemptclosed', 'mod_quantumstudio'), 'warning');
                    $timedblocked = true;
                }
            }
            if (!$timedblocked && $checklimit > 0 && $usedchecks >= $checklimit) {
                echo $OUTPUT->notification(get_string('nochecksleft', 'mod_quantumstudio'), 'warning');
                $timedblocked = true;
            }
            if (!$timedblocked && (empty($instance->duedate) || time() <= $instance->duedate)) {
                $qasm       = trim(required_param('qasm', PARAM_RAW));
                $operations = optional_param('operations', '[]', PARAM_RAW);
                $qubits     = required_param('qubits', PARAM_INT);
                $decodedops = json_decode($operations, true);
                $checked    = json_encode([
                    'qasm'       => $qasm,
                    'qubits'     => max(1, min((int)$qubits, 8)),
                    'operations' => is_array($decodedops) ? $decodedops : [],
                ]);
                if ($qasm === '' || !is_array($decodedops)) {
                    echo $OUTPUT->notification(get_string('invalidassignmentcircuit', 'mod_quantumstudio'), 'warning');
                } else {
                    $newcheckcount = $usedchecks + 1;
                    if ($sub) {
                        $sub->circuitjson = $checked;
                        $sub->checkcount = $newcheckcount;
                        $sub->timemodified = $now;
                        $DB->update_record('quantumstudio_submissions', $sub);
                    } else {
                        $DB->insert_record('quantumstudio_submissions', (object)[
                            'quantumstudioid' => $instance->id,
                            'userid'          => $USER->id,
                            'circuitjson'     => $checked,
                            'status'          => 'inprogress',
                            'attempt'         => 0,
                            'timestart'       => $now,
                            'timefinish'      => 0,
                            'checkcount'      => $newcheckcount,
                            'rawgrade'        => null,
                            'feedback'        => '',
                            'timecreated'     => $now,
                            'timemodified'    => $now,
                        ]);
                    }
                    $grading  = quantumstudio_grade_submission($instance, $checked);
                    $pct      = ($instance->grade > 0)
                        ? round($grading['rawgrade'] / (float)$instance->grade * 100)
                        : 0;
                    if ($grading['matched']) {
                        $notiftype = \core\output\notification::NOTIFY_SUCCESS;
                        $msg       = get_string('checkresult_matched', 'mod_quantumstudio');
                    } else if ($grading['rawgrade'] > 0) {
                        $notiftype = \core\output\notification::NOTIFY_WARNING;
                        $msg       = get_string('checkresult_partial', 'mod_quantumstudio', $pct);
                    } else {
                        $notiftype = \core\output\notification::NOTIFY_ERROR;
                        $msg       = get_string('checkresult_wrong', 'mod_quantumstudio');
                    }
                    $penaltyrate = isset($instance->checkpenalty) ? (float)$instance->checkpenalty : 0.0;
                    if ($penaltyrate > 0.0) {
                        $projected = quantumstudio_apply_check_penalty($instance, $grading['rawgrade'], $newcheckcount);
                        $deduction = round($grading['rawgrade'] - $projected, 2);
                        if ($deduction > 0) {
                            $msg .= ' ' . get_string('checkpenalty_applied', 'mod_quantumstudio', (object)[
                                'deduction' => $deduction,
                                'checks'    => $newcheckcount,
                            ]);
                        }
                    }
                    echo $OUTPUT->notification($msg, $notiftype);
                }
            }
        } else if ($action === 'grade' && $isteacher) {
            $userid = required_param('userid', PARAM_INT);
            $rawgrade = required_param('rawgrade', PARAM_FLOAT);
            $feedback = optional_param('feedback', '', PARAM_TEXT);
            $rawgrade = max(0, min((float)$rawgrade, (float)$instance->grade));
            $submission = $DB->get_record('quantumstudio_submissions', [
                'quantumstudioid' => $instance->id,
                'userid' => $userid,
            ]);
            if ($submission) {
                $submission->rawgrade = $rawgrade;
                $submission->feedback = $feedback;
                $submission->timemodified = time();
                $submission->status = 'graded';
                $DB->update_record('quantumstudio_submissions', $submission);
                quantumstudio_grade_student($course->id, $instance->id, $userid, $rawgrade, $feedback);
                echo $OUTPUT->notification(get_string('gradesuccess', 'grades'), 'success');
            }
        } else if ($action === 'resetattempt' && $isteacher) {
            $userid = required_param('userid', PARAM_INT);
            $DB->delete_records('quantumstudio_submissions', [
                'quantumstudioid' => $instance->id,
                'userid' => $userid,
            ]);
            $DB->delete_records('quantumstudio_circuits', [
                'quantumstudioid' => $instance->id,
                'userid' => $userid,
                'name' => '__assignment_draft__',
            ]);
            echo $OUTPUT->notification(get_string('attemptreset', 'mod_quantumstudio'), 'success');
        }
    }

    $infoparts = [];
    if (!empty($instance->duedate)) {
        $infoparts[] = get_string('duedate', 'mod_quantumstudio') . ': ' . userdate($instance->duedate);
    }
    if (!empty($instance->timelimit)) {
        $infoparts[] = get_string('timelimit', 'mod_quantumstudio') . ': ' . format_time((int)$instance->timelimit);
    }
    if (!empty($instance->checklimit)) {
        $infoparts[] = get_string('checklimit', 'mod_quantumstudio') . ': ' . (int)$instance->checklimit;
    }
    if (!empty($instance->checkpenalty) && (float)$instance->checkpenalty > 0) {
        $infoparts[] = get_string('checkpenalty', 'mod_quantumstudio') . ': ' .
            round((float)$instance->checkpenalty * 100, 1) . '%';
    }
    if ($infoparts) {
        echo $OUTPUT->box(implode(' &nbsp;|&nbsp; ', $infoparts), 'generalbox quizinfo');
    }

    $currentsubmission = null;
    if (!$isteacher) {
        $currentsubmission = $DB->get_record('quantumstudio_submissions', [
            'quantumstudioid' => $instance->id,
            'userid' => $USER->id,
        ]);
    }

    $hastimelimit = !empty($instance->timelimit);
    $duepassed = !empty($instance->duedate) && time() > $instance->duedate;
    $needsstart = !$isteacher && $hastimelimit && (!$currentsubmission || empty($currentsubmission->timestart));
    $isclosed = !$isteacher && (
        $duepassed ||
        ($hastimelimit && $currentsubmission && $currentsubmission->status !== 'inprogress')
    );

    if ($needsstart) {
        if ($duepassed) {
            echo $OUTPUT->notification(get_string('assignmentclosed', 'mod_quantumstudio'), 'error');
        } else {
            echo $OUTPUT->box_start('generalbox');
            echo '<p>' . s(get_string('timelimitinfo', 'mod_quantumstudio', format_time((int)$instance->timelimit))) . '</p>';
            echo '<form method="post" action="' . s($PAGE->url->out(false)) . '">';
            echo '<input type="hidden" name="sesskey" value="' . sesskey() . '">';
            echo '<input type="hidden" name="qsaction" value="start">';
            echo '<button class="btn btn-primary" type="submit">' .
                s(get_string('startattempt', 'mod_quantumstudio')) . '</button>';
            echo '</form>';
            echo $OUTPUT->box_end();
        }
    } else {
        $initialanswer = (object)['qubits' => 2, 'operations' => []];
        if ($isteacher && !empty($instance->teacheranswer)) {
            $parsedanswer = \mod_quantumstudio\local\quantum_circuit::parse_circuit($instance->teacheranswer);
            if ($parsedanswer !== null) {
                $initialanswer->qubits = $parsedanswer['qubits'];
                $initialanswer->operations = $parsedanswer['operations'];
            }
        }
        if (!$isteacher) {
            $loadjson = quantumstudio_get_latest_draft_json((int)$instance->id, (int)$USER->id, $currentsubmission);
            if ($loadjson !== '') {
                $decodedsubmission = json_decode($loadjson, true);
                if (is_array($decodedsubmission)) {
                    $initialanswer->qubits = isset($decodedsubmission['qubits']) ? (int)$decodedsubmission['qubits'] : 2;
                    $initialanswer->operations = isset($decodedsubmission['operations']) && is_array($decodedsubmission['operations'])
                        ? $decodedsubmission['operations'] : [];
                }
            }
        }

        $remainingseconds = 0;
        $showtimer = false;
        if (!$isteacher && $hastimelimit && $currentsubmission && $currentsubmission->status === 'inprogress') {
            $deadline = quantumstudio_get_attempt_deadline($instance, $currentsubmission);
            $remainingseconds = max(0, $deadline - time());
            $showtimer = true;
        }

        $palette = [
            'Pauli &amp; H' => ['H' => 'H', 'X' => 'X', 'Y' => 'Y', 'Z' => 'Z', 'I' => 'I'],
            'Phase' => ['S' => 'S', 'Sdg' => 'S&#8224;', 'T' => 'T', 'Tdg' => 'T&#8224;',
                'SX' => '&#8730;X', 'SXdg' => '&#8730;X&#8224;'],
            'Rotation' => ['Rx' => 'Rx', 'Ry' => 'Ry', 'Rz' => 'Rz', 'P' => 'P', 'U' => 'U'],
            '2-qubit' => ['CX' => 'CX', 'CZ' => 'CZ', 'CY' => 'CY', 'CH' => 'CH', 'SWAP' => 'SWAP',
                'CRx' => 'CRx', 'CRy' => 'CRy', 'CRz' => 'CRz', 'CP' => 'CP'],
            '3-qubit' => ['CCX' => 'CCX', 'CSWAP' => 'CSWAP'],
            'Measure' => ['M' => 'M'],
        ];

        $designerattrs = ' data-qs-designer="1" data-initial="' . s(json_encode($initialanswer)) . '"';
        if ($showtimer) {
            $designerattrs .= ' data-remaining="' . (int)$remainingseconds . '"';
            $designerattrs .= ' data-cmid="' . (int)$cm->id . '"';
            $designerattrs .= ' data-sesskey="' . s(sesskey()) . '"';
            $designerattrs .= ' data-wwwroot="' . s($CFG->wwwroot) . '"';
        }
        if ($isclosed) {
            $designerattrs .= ' data-readonly="1"';
        }

        echo '<section class="qs-designer' . ($isclosed ? ' qs-designer-readonly' : '') . '"' . $designerattrs . '>';
        if ($showtimer) {
            echo '<div class="qs-timer-wrapper" data-role="timer-bar">';
            echo '<div class="qs-timer-box" data-role="timer-box">';
            echo s(get_string('timeleft', 'mod_quantumstudio')) . ' ';
            echo '<span class="qs-timer-value" data-role="timer-display">0:00:00</span>';
            echo '</div>';
            echo '<button type="button" class="qs-timer-toggle" data-role="timer-toggle" ' .
                'data-hide="' . s(get_string('hide')) . '" data-show="' . s(get_string('show')) . '">' .
                s(get_string('hide')) . '</button>';
            echo '</div>';
        } else if (!$isteacher && $hastimelimit && $isclosed) {
            echo $OUTPUT->notification(get_string('attemptclosed', 'mod_quantumstudio'), 'info');
        }
        echo '<h3>' . ($isteacher ? get_string('buildreferencecircuit', 'mod_quantumstudio') : get_string('buildsolutioncircuit', 'mod_quantumstudio')) . '</h3>';
        echo '<div class="qs-d-toolbar">';
        echo '<span class="qs-d-label">Qubits</span>';
        echo '<button type="button" class="qs-d-btn" data-act="minus" aria-label="Remove qubit">&minus;</button>';
        echo '<strong class="qs-d-qcount" data-role="qubits">' . (int)$initialanswer->qubits . '</strong>';
        echo '<button type="button" class="qs-d-btn" data-act="plus" aria-label="Add qubit">+</button>';
        echo '<button type="button" class="qs-d-btn" data-act="undo" title="Undo">&#8630;</button>';
        echo '<button type="button" class="qs-d-btn" data-act="redo" title="Redo">&#8631;</button>';
        echo '<span class="qs-d-spacer"></span>';
        echo '<button type="button" class="qs-d-btn qs-d-clear" data-act="clear">Clear</button>';
        echo '</div>';
        echo '<div class="qs-d-body">';
        echo '<aside class="qs-d-palette"><div class="qs-d-title">Gates</div>';
        foreach ($palette as $group => $gates) {
            echo '<div class="qs-d-group">' . $group . '</div><div class="qs-d-gates">';
            foreach ($gates as $key => $label) {
                echo '<button type="button" class="qs-gate" draggable="true" data-qsgate="' .
                    s($key) . '">' . $label . '</button>';
            }
            echo '</div>';
        }
        echo '</aside>';
        echo '<div class="qs-d-main">';
        echo '<div class="qs-d-canvas" data-role="canvas"></div>';
        echo '<div class="qs-d-status" data-role="status" aria-live="polite"></div>';
        echo '<details class="qs-d-code"><summary>OpenQASM preview</summary>';
        echo '<pre data-role="preview"></pre></details>';
        echo '</div></div>';
        echo '<form method="post" action="' . s($PAGE->url->out(false)) . '">';
        echo '<input type="hidden" name="sesskey" value="' . sesskey() . '">';
        echo '<input type="hidden" name="qsaction" value="' . ($isteacher ? 'saveanswer' : 'submit') . '" data-role="f-action">';
        echo '<input type="hidden" name="qubits" value="' . (int)$initialanswer->qubits . '" data-role="f-qubits">';
        echo '<input type="hidden" name="qasm" value="" data-role="f-qasm">';
        echo '<input type="hidden" name="operations" value="[]" data-role="f-ops">';
        echo '<input type="hidden" name="autoexpired" value="0" data-role="f-autoexpired">';
        if (!$isteacher) {
            $checklimit = isset($instance->checklimit) ? (int)$instance->checklimit : 0;
            $usedchecks = $currentsubmission ? (int)$currentsubmission->checkcount : 0;
            $remainingchecks = ($checklimit > 0) ? max(0, $checklimit - $usedchecks) : -1;
            $checkdisabled = ($isclosed || ($checklimit > 0 && $remainingchecks <= 0));
            $checklabel = ($checklimit > 0)
                ? get_string('checkanswer_count', 'mod_quantumstudio', $remainingchecks)
                : get_string('checkanswer', 'mod_quantumstudio');
            $penaltyrate = isset($instance->checkpenalty) ? (float)$instance->checkpenalty : 0.0;

            // Students get standard Moodle buttons: "Check" (btn-secondary) and "Submit" (btn-primary).
            echo '<div class="qs-check-actions">';
            echo '<button class="btn btn-secondary mt-3" type="submit"' .
                ($checkdisabled ? ' disabled' : '') .
                ' onclick="document.querySelector(\'[data-role=f-action]\').value=\'checkonly\';">' .
                s($checklabel) . '</button>';
            echo '<button class="btn btn-primary mt-3" type="submit"' .
                ($isclosed ? ' disabled' : '') .
                ' onclick="document.querySelector(\'[data-role=f-action]\').value=\'submit\';">' .
                s(get_string('submitfinal', 'mod_quantumstudio')) . '</button>';
            echo '</div>';
            if ($penaltyrate > 0.0) {
                echo '<p class="text-muted small mt-2 mb-0">' .
                    s(get_string('checkpenalty_notice', 'mod_quantumstudio', round($penaltyrate * 100, 1))) .
                    '</p>';
            }
        } else {
            echo '<button class="btn btn-primary mt-3" type="submit">' .
                s(get_string('savereferencecircuit', 'mod_quantumstudio')) . '</button>';
        }
        echo '</form></section>';
        $PAGE->requires->js(new moodle_url('/mod/quantumstudio/js/circuitbuilder.js'));
    }

    if ($isteacher) {
        echo $OUTPUT->heading(get_string('submissions', 'assign'), 3);
        $submissions = $DB->get_records('quantumstudio_submissions',
            ['quantumstudioid' => $instance->id], 'timemodified DESC');
        if (!$submissions) {
            echo $OUTPUT->notification(get_string('nosubmissions', 'assign'), 'info');
        } else {
            foreach ($submissions as $submission) {
                $student = $DB->get_record('user', ['id' => $submission->userid], 'id,firstname,lastname');
                echo '<div class="card mb-3"><div class="card-body">';
                echo '<h5 class="card-title">' . s($student ? fullname($student) : ('User #' . (int)$submission->userid)) . '</h5>';
                $timeinfo = '';
                if (!empty($submission->timestart)) {
                    $end = !empty($submission->timefinish) ? (int)$submission->timefinish : time();
                    $timeinfo = ' | Time: ' . format_time(max(0, $end - (int)$submission->timestart));
                }
                echo '<p>' . get_string('status') . ': ' . s($submission->status) .
                    ' | ' . get_string('attempt', 'assign') . ': ' . (int)$submission->attempt . $timeinfo . '</p>';
                echo '<form method="post" action="' . s($PAGE->url->out(false)) . '">';
                echo '<input type="hidden" name="sesskey" value="' . sesskey() . '">';
                echo '<input type="hidden" name="qsaction" value="grade">';
                echo '<input type="hidden" name="userid" value="' . (int)$submission->userid . '">';
                echo '<div class="form-group"><label>' . get_string('grade') . ' (0-' .
                    (int)$instance->grade . ')</label>';
                echo '<input class="form-control" type="number" name="rawgrade" min="0" max="' .
                    (int)$instance->grade . '" step="0.01" value="' . s((string)$submission->rawgrade) . '"></div>';
                echo '<div class="form-group"><label>' . get_string('feedback', 'assign') . '</label>';
                echo '<textarea class="form-control" name="feedback" rows="2">' .
                    s((string)$submission->feedback) . '</textarea></div>';
                echo '<button class="btn btn-primary" type="submit">' . get_string('savechanges') . '</button>';
                echo '</form>';
                if (!empty($instance->timelimit)) {
                    echo '<form method="post" action="' . s($PAGE->url->out(false)) . '" class="mt-2">';
                    echo '<input type="hidden" name="sesskey" value="' . sesskey() . '">';
                    echo '<input type="hidden" name="qsaction" value="resetattempt">';
                    echo '<input type="hidden" name="userid" value="' . (int)$submission->userid . '">';
                    echo '<button class="btn btn-outline-secondary btn-sm" type="submit">' .
                        s(get_string('resetattempt', 'mod_quantumstudio')) . '</button>';
                    echo '</form>';
                }
                echo '</div></div>';
            }
        }
    } else {
        $submission = $DB->get_record('quantumstudio_submissions', [
            'quantumstudioid' => $instance->id,
            'userid' => $USER->id,
        ]);
        if ($submission && $submission->status !== 'inprogress') {
            $statuskey = 'status_' . $submission->status;
            $statuslabel = get_string_manager()->string_exists($statuskey, 'mod_quantumstudio')
                ? get_string($statuskey, 'mod_quantumstudio')
                : s($submission->status);
            echo $OUTPUT->heading(get_string('submissionstatus', 'mod_quantumstudio'), 4, 'mt-4');
            $table = new html_table();
            $table->attributes['class'] = 'generaltable';
            $table->data = [
                [get_string('status'), $statuslabel],
                [get_string('attempt', 'assign'), (int)$submission->attempt],
            ];
            if (!empty($submission->timestart) && !empty($submission->timefinish)) {
                $table->data[] = [
                    get_string('timetaken', 'quiz'),
                    format_time(max(0, (int)$submission->timefinish - (int)$submission->timestart)),
                ];
            }
            $table->data[] = [
                get_string('grade'),
                s((string)$submission->rawgrade) . ' / ' . (int)$instance->grade,
            ];
            if (trim((string)$submission->feedback) !== '') {
                $table->data[] = [get_string('feedback', 'assign'), s((string)$submission->feedback)];
            }
            echo html_writer::table($table);
        }
    }
}

if (!$isassignment) {
    if (isguestuser()) {
        // Guests cannot use SSO – show a friendly warning instead of crashing.
        echo $OUTPUT->notification(get_string('guestnotallowed', 'mod_quantumstudio'), 'warning');
    } else {
        // Prefer embedding the configured Studio frontend URL directly so browsers do not
        // hit CSP frame-ancestors 'self' or cross-site 401 cookie blocks on the API host.
        $studiourl = trim((string)$instance->studiourl);
        if ($studiourl === '') {
            $studiourl = trim((string)get_config('mod_quantumstudio', 'studiourl'));
        }
        $launch = new moodle_url('/mod/quantumstudio/launch.php', ['id' => $cm->id]);
        $has_sso = ((string)get_config('mod_quantumstudio', 'apiurl') !== '' &&
            (string)get_config('mod_quantumstudio', 'ssosecret') !== '');

        if ($studiourl !== '') {
            $embedurl = $studiourl;
            if (strpos($embedurl, 'embedded=') === false) {
                $embedurl .= (strpos($embedurl, '?') === false ? '?' : '&') . 'embedded=1';
            }
            $newtaburl = $has_sso ? $launch->out(false) : $studiourl;
        } else if ($has_sso) {
            $embedurl = $launch->out(false);
            $newtaburl = $launch->out(false);
        } else {
            echo $OUTPUT->notification(get_string('nostudiourl', 'mod_quantumstudio'), 'error');
            $embedurl = '';
            $newtaburl = '';
        }

        if ($embedurl !== '') {
            echo $OUTPUT->render_from_template('mod_quantumstudio/view', [
                'src'       => $embedurl,
                'newtaburl' => $newtaburl,
                'height'    => (int)$instance->height,
                'title'     => format_string($instance->name),
            ]);

            $PAGE->requires->js_call_amd('mod_quantumstudio/app', 'init');
        }
    }
}

echo $OUTPUT->footer();
