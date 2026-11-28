<?php
namespace mod_quantumstudio\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Proxies a simulation request to YOUR backend, server-side, so the API key
 * never reaches the browser.
 *
 * ADJUST: the endpoint path ('/simulate') and the request/response format
 * to match your own simulation service.
 */
class run_simulation extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'circuit' => new external_value(PARAM_RAW, 'Circuit as JSON string'),
            'shots' => new external_value(PARAM_INT, 'Number of shots', VALUE_DEFAULT, 1024),
        ]);
    }

    public static function execute(int $cmid, string $circuit, int $shots = 1024): array {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');

        $params = self::validate_parameters(self::execute_parameters(),
            ['cmid' => $cmid, 'circuit' => $circuit, 'shots' => $shots]);

        $cm = get_coursemodule_from_id('quantumstudio', $params['cmid'], 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/quantumstudio:use', $context);

        $qasm = trim($params['circuit']);
        $decoded = json_decode($params['circuit'], true);
        if ($decoded !== null && is_array($decoded)) {
            foreach (['qasm', 'circuit', 'code'] as $key) {
                if (isset($decoded[$key]) && is_string($decoded[$key])) {
                    $qasm = trim($decoded[$key]);
                    break;
                }
            }
        }
        if ($qasm === '') {
            throw new \moodle_exception('invalidjson', 'mod_quantumstudio');
        }
        $apiurl = rtrim((string)get_config('mod_quantumstudio', 'apiurl'), '/');
        if ($apiurl === '' || preg_match('#quantum-studio-[0-9]+\.onrender\.com#i', $apiurl)) {
            $apiurl = 'https://quantum-studio-2.onrender.com';
        }

        $headers = ['Content-Type: application/json'];
        $apikey = get_config('mod_quantumstudio', 'apikey');
        if (!empty($apikey)) {
            $headers[] = 'Authorization: Bearer ' . $apikey;
        }

        $curl = new \curl();
        $curl->setHeader($headers);
        $body = json_encode([
            'qasm' => $qasm,
            'shots' => max(1, min($params['shots'], 100000)),
            'mode' => 'qasm',
        ]);
        $response = $curl->post($apiurl . '/simulate', $body, ['CURLOPT_TIMEOUT' => 60]);
        $info = $curl->get_info();

        if ($curl->get_errno() || ($info['http_code'] ?? 0) >= 400) {
            debugging('Quantum backend error: ' . $curl->error . ' HTTP ' . ($info['http_code'] ?? '?'), DEBUG_DEVELOPER);
            throw new \moodle_exception('simulationfailed', 'mod_quantumstudio');
        }
        return ['result' => (string)$response];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'result' => new external_value(PARAM_RAW, 'Raw JSON response from the backend'),
        ]);
    }
}
