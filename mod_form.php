<?php
// Form shown to teachers when adding/editing the activity.
defined('MOODLE_INTERNAL') || die();
require_once($CFG->dirroot . '/course/moodleform_mod.php');

class mod_quantumstudio_mod_form extends moodleform_mod {
    public function definition() {
        $mform = $this->_form;

        $mform->addElement('header', 'general', get_string('general', 'form'));
        $mform->addElement('text', 'name', get_string('name'), ['size' => '64']);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $this->standard_intro_elements();

        $mform->addElement('header', 'studiosettings', get_string('studiosettings', 'mod_quantumstudio'));
        $mform->setExpanded('studiosettings', true);

        $mform->addElement('select', 'mode', get_string('mode', 'mod_quantumstudio'), [
            'studio' => get_string('mode_studio', 'mod_quantumstudio'),
            'assignment' => get_string('mode_assignment', 'mod_quantumstudio'),
        ]);
        $mform->setDefault('mode', 'studio');

        $mform->addElement('text', 'studiourl', get_string('studiourl', 'mod_quantumstudio'), ['size' => '64']);
        $mform->setType('studiourl', PARAM_URL);
        $mform->addHelpButton('studiourl', 'studiourl', 'mod_quantumstudio');
        $mform->hideIf('studiourl', 'mode', 'neq', 'studio');

        $mform->addElement('text', 'height', get_string('height', 'mod_quantumstudio'), ['size' => '6']);
        $mform->setType('height', PARAM_INT);
        $mform->setDefault('height', 700);
        $mform->hideIf('height', 'mode', 'neq', 'studio');

        $mform->addElement('header', 'assignmentsettings', get_string('assignmentsettings', 'mod_quantumstudio'));
        $mform->setExpanded('assignmentsettings', true);

        global $PAGE;
        $apiurl = rtrim((string)get_config('mod_quantumstudio', 'apiurl'), '/');
        if ($apiurl === '' || preg_match('#quantum-studio-[0-9]+\.onrender\.com#i', $apiurl)) {
            $apiurl = 'https://quantum-studio-2.onrender.com';
        }

        $initialanswer = (object)['qubits' => 2, 'operations' => []];
        if (!empty($this->_instance)) {
            global $DB;
            require_once(__DIR__ . '/lib.php');
            $instance = $DB->get_record('quantumstudio', ['id' => $this->_instance], 'teacheranswer');
            if ($instance && !empty($instance->teacheranswer)) {
                $parsed = \mod_quantumstudio\local\quantum_circuit::parse_circuit($instance->teacheranswer);
                if ($parsed !== null) {
                    $initialanswer->qubits = $parsed['qubits'];
                    $initialanswer->operations = $parsed['operations'];
                }
            }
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

        $designer = '<section class="qs-designer" data-qs-designer="1" ' .
            'data-apiurl="' . s($apiurl) . '" data-initial="' .
            s(json_encode($initialanswer)) . '">';
        $designer .= '<h4>' . s(get_string('teacheranswer', 'mod_quantumstudio')) . '</h4>';
        $designer .= '<div class="qs-d-toolbar">';
        $designer .= '<span class="qs-d-label">Qubits</span>';
        $designer .= '<button type="button" class="qs-d-btn" data-act="minus" aria-label="Remove qubit">&minus;</button>';
        $designer .= '<strong class="qs-d-qcount" data-role="qubits">' . (int)$initialanswer->qubits . '</strong>';
        $designer .= '<button type="button" class="qs-d-btn" data-act="plus" aria-label="Add qubit">+</button>';
        $designer .= '<button type="button" class="qs-d-btn" data-act="undo" title="Undo">&#8630;</button>';
        $designer .= '<button type="button" class="qs-d-btn" data-act="redo" title="Redo">&#8631;</button>';
        $designer .= '<span class="qs-d-spacer"></span>';
        $designer .= '<button type="button" class="qs-d-btn" data-act="simulate">Run simulation</button>';
        $designer .= '<button type="button" class="qs-d-btn qs-d-clear" data-act="clear">Clear</button>';
        $designer .= '</div>';
        $designer .= '<div class="qs-d-body"><aside class="qs-d-palette"><div class="qs-d-title">Gates</div>';
        foreach ($palette as $group => $gates) {
            $designer .= '<div class="qs-d-group">' . $group . '</div><div class="qs-d-gates">';
            foreach ($gates as $key => $label) {
                $designer .= '<button type="button" class="qs-gate" draggable="true" data-qsgate="' .
                    s($key) . '">' . $label . '</button>';
            }
            $designer .= '</div>';
        }
        $designer .= '</aside><div class="qs-d-main">';
        $designer .= '<div class="qs-d-canvas" data-role="canvas"></div>';
        $designer .= '<div class="qs-d-status" data-role="status" aria-live="polite"></div>';
        $designer .= '<details class="qs-d-code"><summary>OpenQASM preview</summary>';
        $designer .= '<pre data-role="preview"></pre></details>';
        $designer .= '<div class="qs-d-results" data-role="results"></div>';
        $designer .= '</div></div></section>';

        $mform->addElement('static', 'teacheranswerdesigner', '', $designer);
        $mform->hideIf('teacheranswerdesigner', 'mode', 'neq', 'assignment');
        $mform->addElement('hidden', 'qubits', (int)$initialanswer->qubits);
        $mform->setType('qubits', PARAM_INT);
        $mform->addElement('hidden', 'qasm', '');
        $mform->setType('qasm', PARAM_RAW);
        $mform->addElement('hidden', 'operations', '[]');
        $mform->setType('operations', PARAM_RAW);
        $mform->addElement('hidden', 'teacheranswer', '');
        $mform->setType('teacheranswer', PARAM_RAW);

        $PAGE->requires->js(new moodle_url('/mod/quantumstudio/js/circuitbuilder.js'));

        $mform->addElement('date_time_selector', 'duedate', get_string('duedate', 'mod_quantumstudio'),
            ['optional' => true]);
        $mform->hideIf('duedate', 'mode', 'neq', 'assignment');

        $mform->addElement('duration', 'timelimit', get_string('timelimit', 'mod_quantumstudio'),
            ['optional' => true, 'defaultunit' => MINSECS]);
        $mform->addHelpButton('timelimit', 'timelimit', 'mod_quantumstudio');
        $mform->hideIf('timelimit', 'mode', 'neq', 'assignment');

        $checklimitoptions = [
            0 => get_string('checklimit_unlimited', 'mod_quantumstudio'),
            1 => '1',
            2 => '2',
            3 => '3',
            4 => '4',
            5 => '5',
            10 => '10',
        ];
        $mform->addElement('select', 'checklimit', get_string('checklimit', 'mod_quantumstudio'), $checklimitoptions);
        $mform->setDefault('checklimit', 0);
        $mform->addHelpButton('checklimit', 'checklimit', 'mod_quantumstudio');
        $mform->hideIf('checklimit', 'mode', 'neq', 'assignment');

        $penaltyoptions = [
            '0.00' => get_string('checkpenalty_none', 'mod_quantumstudio'),
            '0.05' => get_string('checkpenalty_pct', 'mod_quantumstudio', '5'),
            '0.10' => get_string('checkpenalty_pct', 'mod_quantumstudio', '10'),
            '0.20' => get_string('checkpenalty_pct', 'mod_quantumstudio', '20'),
            '0.25' => get_string('checkpenalty_pct', 'mod_quantumstudio', '25'),
            '0.33' => get_string('checkpenalty_pct', 'mod_quantumstudio', '33.3'),
            '0.50' => get_string('checkpenalty_pct', 'mod_quantumstudio', '50'),
        ];
        $mform->addElement('select', 'checkpenalty', get_string('checkpenalty', 'mod_quantumstudio'), $penaltyoptions);
        $mform->setDefault('checkpenalty', '0.00');
        $mform->addHelpButton('checkpenalty', 'checkpenalty', 'mod_quantumstudio');
        $mform->hideIf('checkpenalty', 'mode', 'neq', 'assignment');

        $mform->addElement('select', 'gradingmethod', get_string('gradingmethod', 'mod_quantumstudio'), [
            'probability' => get_string('gradingmethod_probability', 'mod_quantumstudio'),
            'exact' => get_string('gradingmethod_exact', 'mod_quantumstudio'),
        ]);
        $mform->setDefault('gradingmethod', 'exact');
        $mform->hideIf('gradingmethod', 'mode', 'neq', 'assignment');

        $mform->addElement('text', 'shots', get_string('shots', 'mod_quantumstudio'), ['size' => '10']);
        $mform->setType('shots', PARAM_INT);
        $mform->setDefault('shots', 4096);
        $mform->hideIf('shots', 'mode', 'neq', 'assignment');
        $mform->hideIf('shots', 'gradingmethod', 'neq', 'probability');

        $mform->addElement('text', 'tolerance', get_string('tolerance', 'mod_quantumstudio'), ['size' => '8']);
        $mform->setType('tolerance', PARAM_FLOAT);
        $mform->setDefault('tolerance', 0.95);
        $mform->addHelpButton('tolerance', 'tolerance', 'mod_quantumstudio');
        $mform->hideIf('tolerance', 'mode', 'neq', 'assignment');
        $mform->hideIf('tolerance', 'gradingmethod', 'neq', 'probability');

        $this->standard_grading_coursemodule_elements();
        foreach (['grade', 'gradecat', 'gradepass'] as $gradefield) {
            if ($mform->elementExists($gradefield)) {
                $mform->hideIf($gradefield, 'mode', 'neq', 'assignment');
            }
        }

        $this->standard_coursemodule_elements();
        $this->add_action_buttons();
    }

    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        return $errors;
    }
}
