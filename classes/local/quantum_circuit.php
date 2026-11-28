<?php
// This file is part of Moodle - http://moodle.org/
//
// Canonicalization, comparison, OpenQASM parsing, and exact unitary simulation
// for Quantum Studio circuits.

namespace mod_quantumstudio\local;

defined('MOODLE_INTERNAL') || die();

/**
 * Helper class for parsing, canonicalizing, comparing, and simulating quantum circuits.
 */
class quantum_circuit {
    /** @var int Maximum supported qubits. */
    public const MAX_QUBITS = 8;

    /** @var array<string, string> Gate name aliases mapped to canonical uppercase names. */
    private const GATE_ALIASES = [
        'ID' => 'I',
        'IDENTITY' => 'I',
        'CNOT' => 'CX',
        'CONTROLED-X' => 'CX',
        'CONTROLLED-X' => 'CX',
        'S-DAGGER' => 'SDG',
        'T-DAGGER' => 'TDG',
        'SX-DAGGER' => 'SXDG',
        'U3' => 'U',
        'U1' => 'P',
        'CU1' => 'CP',
        'M' => 'MEASURE',
    ];

    /** @var array<string, string> Canonical uppercase gate names mapped to OpenQASM commands. */
    private const QASM_COMMANDS = [
        'H' => 'h',
        'X' => 'x',
        'Y' => 'y',
        'Z' => 'z',
        'I' => 'id',
        'S' => 's',
        'SDG' => 'sdg',
        'T' => 't',
        'TDG' => 'tdg',
        'SX' => 'sx',
        'SXDG' => 'sxdg',
        'RX' => 'rx',
        'RY' => 'ry',
        'RZ' => 'rz',
        'P' => 'p',
        'U' => 'u3',
        'U2' => 'u2',
        'CX' => 'cx',
        'CZ' => 'cz',
        'CY' => 'cy',
        'CH' => 'ch',
        'SWAP' => 'swap',
        'CCX' => 'ccx',
        'CSWAP' => 'cswap',
        'CRX' => 'crx',
        'CRY' => 'cry',
        'CRZ' => 'crz',
        'CP' => 'cp',
    ];

    /** @var array<string, int> Expected qubit arity per canonical gate. */
    private const GATE_ARITY = [
        'H' => 1, 'X' => 1, 'Y' => 1, 'Z' => 1, 'I' => 1,
        'S' => 1, 'SDG' => 1, 'T' => 1, 'TDG' => 1, 'SX' => 1, 'SXDG' => 1,
        'RX' => 1, 'RY' => 1, 'RZ' => 1, 'P' => 1, 'U' => 1, 'U2' => 1,
        'CX' => 2, 'CZ' => 2, 'CY' => 2, 'CH' => 2, 'SWAP' => 2,
        'CRX' => 2, 'CRY' => 2, 'CRZ' => 2, 'CP' => 2,
        'CCX' => 3, 'CSWAP' => 3,
        'MEASURE' => 1,
    ];

    /**
     * Normalize a raw gate name to its canonical uppercase form.
     */
    public static function normalize_gate_name(string $gate): string {
        $gate = strtoupper(trim($gate));
        return self::GATE_ALIASES[$gate] ?? $gate;
    }

    /**
     * Safely evaluate an arithmetic angle expression (numbers, +, -, *, /, parentheses, pi, tau).
     * Returns null if the expression is invalid.
     */
    public static function evaluate_angle(string $expr): ?float {
        $expr = strtolower(trim($expr));
        if ($expr === '') {
            return null;
        }
        $expr = preg_replace('/\s+/', '', $expr);
        if ($expr === null || $expr === '') {
            return null;
        }
        if (is_numeric($expr)) {
            $val = (float)$expr;
            return is_finite($val) ? $val : null;
        }
        // Tokenize: numbers, pi, tau, operators, parens.
        $tokens = [];
        $len = strlen($expr);
        $i = 0;
        while ($i < $len) {
            $ch = $expr[$i];
            if (($ch >= '0' && $ch <= '9') || $ch === '.') {
                $start = $i;
                $hasdot = ($ch === '.');
                $i++;
                while ($i < $len) {
                    $c = $expr[$i];
                    if ($c >= '0' && $c <= '9') {
                        $i++;
                    } else if ($c === '.' && !$hasdot) {
                        $hasdot = true;
                        $i++;
                    } else {
                        break;
                    }
                }
                // Optional scientific notation e.g. 1e-5.
                if ($i < $len && ($expr[$i] === 'e' || $expr[$i] === 'E')) {
                    $expstart = $i;
                    $i++;
                    if ($i < $len && ($expr[$i] === '+' || $expr[$i] === '-')) {
                        $i++;
                    }
                    $digits = 0;
                    while ($i < $len && $expr[$i] >= '0' && $expr[$i] <= '9') {
                        $i++;
                        $digits++;
                    }
                    if ($digits === 0) {
                        $i = $expstart;
                    }
                }
                $numstr = substr($expr, $start, $i - $start);
                if (!is_numeric($numstr)) {
                    return null;
                }
                $tokens[] = ['num', (float)$numstr];
                continue;
            }
            if (substr($expr, $i, 2) === 'pi') {
                $tokens[] = ['num', M_PI];
                $i += 2;
                continue;
            }
            if (substr($expr, $i, 3) === 'tau') {
                $tokens[] = ['num', 2.0 * M_PI];
                $i += 3;
                continue;
            }
            if (in_array($ch, ['+', '-', '*', '/', '(', ')'], true)) {
                $tokens[] = [$ch, $ch];
                $i++;
                continue;
            }
            return null;
        }

        // Insert implicit multiplication where valid, e.g. 2pi or 2(pi/3) or (pi)(2).
        $expanded = [];
        $count = count($tokens);
        for ($idx = 0; $idx < $count; $idx++) {
            $cur = $tokens[$idx];
            if ($idx > 0) {
                $prev = $tokens[$idx - 1];
                $prevends = ($prev[0] === 'num' || $prev[0] === ')');
                $curstarts = ($cur[0] === 'num' || $cur[0] === '(');
                if ($prevends && $curstarts) {
                    $expanded[] = ['*', '*'];
                }
            }
            $expanded[] = $cur;
        }

        $pos = 0;
        $total = count($expanded);
        $parseExpr = null;
        $parseTerm = null;
        $parseFactor = null;

        $parseFactor = function() use (&$expanded, &$pos, $total, &$parseExpr, &$parseFactor): ?float {
            if ($pos >= $total) {
                return null;
            }
            $tok = $expanded[$pos];
            if ($tok[0] === '+') {
                $pos++;
                return $parseFactor();
            }
            if ($tok[0] === '-') {
                $pos++;
                $val = $parseFactor();
                return $val === null ? null : -$val;
            }
            if ($tok[0] === 'num') {
                $pos++;
                return $tok[1];
            }
            if ($tok[0] === '(') {
                $pos++;
                $val = $parseExpr();
                if ($val === null || $pos >= $total || $expanded[$pos][0] !== ')') {
                    return null;
                }
                $pos++;
                return $val;
            }
            return null;
        };

        $parseTerm = function() use (&$expanded, &$pos, $total, &$parseFactor): ?float {
            $left = $parseFactor();
            if ($left === null) {
                return null;
            }
            while ($pos < $total && ($expanded[$pos][0] === '*' || $expanded[$pos][0] === '/')) {
                $op = $expanded[$pos][0];
                $pos++;
                $right = $parseFactor();
                if ($right === null) {
                    return null;
                }
                if ($op === '*') {
                    $left *= $right;
                } else {
                    if (abs($right) < 1e-15) {
                        return null;
                    }
                    $left /= $right;
                }
            }
            return $left;
        };

        $parseExpr = function() use (&$expanded, &$pos, $total, &$parseTerm): ?float {
            $left = $parseTerm();
            if ($left === null) {
                return null;
            }
            while ($pos < $total && ($expanded[$pos][0] === '+' || $expanded[$pos][0] === '-')) {
                $op = $expanded[$pos][0];
                $pos++;
                $right = $parseTerm();
                if ($right === null) {
                    return null;
                }
                $left = ($op === '+') ? ($left + $right) : ($left - $right);
            }
            return $left;
        };

        $result = $parseExpr();
        if ($result === null || $pos !== $total || !is_finite($result)) {
            return null;
        }
        return $result;
    }

    /**
     * Normalize an angle string into a canonical rounded string representation.
     */
    public static function normalize_angle(string $angle): string {
        $val = self::evaluate_angle($angle);
        if ($val !== null) {
            if (abs($val) < 1e-9) {
                return '0';
            }
            // Round to 6 decimal places so symbolic pi/2 and 1.570796 match consistently.
            $rounded = round($val, 6);
            if (abs($rounded) < 1e-9) {
                return '0';
            }
            return rtrim(rtrim(sprintf('%.6F', $rounded), '0'), '.');
        }
        return strtolower(preg_replace('/\s+/', '', trim($angle)));
    }

    /**
     * Extract parameter list from array or associative object (e.g. {theta: "pi/2"}).
     *
     * @param mixed $rawparams
     * @return array<int, string>
     */
    private static function extract_params($rawparams): array {
        if (!is_array($rawparams)) {
            return [];
        }
        if (array_is_list($rawparams)) {
            return array_values(array_map(fn($p) => (string)$p, $rawparams));
        }
        $ordered = [];
        foreach (['theta', 'phi', 'lambda'] as $key) {
            if (array_key_exists($key, $rawparams)) {
                $ordered[] = (string)$rawparams[$key];
            }
        }
        if (!empty($ordered)) {
            return $ordered;
        }
        return array_values(array_map(fn($p) => (string)$p, $rawparams));
    }

    /**
     * Parse a saved circuit (JSON string, decoded array, or raw OpenQASM 2.0 text) into
     * ['qubits' => int, 'operations' => array, 'qasm' => string] or null if invalid.
     *
     * @param mixed $input
     * @return array{qubits: int, operations: array, qasm: string}|null
     */
    public static function parse_circuit($input): ?array {
        if (is_string($input)) {
            $trimmed = trim($input);
            if ($trimmed === '') {
                return null;
            }
            if (stripos($trimmed, 'OPENQASM') === 0) {
                return self::parse_qasm($trimmed);
            }
            $decoded = json_decode($trimmed, true);
            if (!is_array($decoded)) {
                return null;
            }
            $input = $decoded;
        }
        if (!is_array($input)) {
            return null;
        }

        $qasm = '';
        foreach (['qasm', 'code', 'circuit'] as $key) {
            if (isset($input[$key]) && is_string($input[$key]) && trim($input[$key]) !== '') {
                $qasm = trim($input[$key]);
                break;
            }
        }

        if (isset($input['operations']) && is_array($input['operations'])) {
            $qubits = isset($input['qubits']) ? (int)$input['qubits'] : 0;
            if ($qubits < 1 && $qasm !== '') {
                $parsedqasm = self::parse_qasm($qasm);
                if ($parsedqasm !== null) {
                    $qubits = $parsedqasm['qubits'];
                }
            }
            if ($qubits < 1 || $qubits > self::MAX_QUBITS) {
                return null;
            }
            $ops = [];
            foreach ($input['operations'] as $index => $op) {
                if (!is_array($op)) {
                    continue;
                }
                $rawgate = (string)($op['gate'] ?? $op['type'] ?? '');
                $gate = self::normalize_gate_name($rawgate);
                if ($gate === '') {
                    continue;
                }
                $targets = isset($op['qubits']) && is_array($op['qubits'])
                    ? array_values(array_map('intval', $op['qubits']))
                    : [];
                if (empty($targets)) {
                    continue;
                }
                $col = isset($op['col'])
                    ? (int)$op['col']
                    : (isset($op['time']) ? (int)$op['time'] : (int)$index);
                $params = self::extract_params($op['params'] ?? []);
                $ops[] = [
                    'gate' => $gate,
                    'qubits' => $targets,
                    'col' => $col,
                    'params' => $params,
                    'order' => (int)$index,
                ];
            }
            return [
                'qubits' => $qubits,
                'operations' => $ops,
                'qasm' => $qasm !== '' ? $qasm : self::operations_to_qasm($qubits, $ops),
            ];
        }

        if ($qasm !== '' && stripos($qasm, 'OPENQASM') === 0) {
            return self::parse_qasm($qasm);
        }

        return null;
    }

    /**
     * Parse an OpenQASM 2.0 string into ['qubits' => int, 'operations' => array, 'qasm' => string].
     */
    public static function parse_qasm(string $qasm): ?array {
        $lines = preg_split('/\r\n|\r|\n/', $qasm);
        if ($lines === false) {
            return null;
        }
        $qregsizes = [];
        $qregoffsets = [];
        $totalqubits = 0;
        $ops = [];
        $col = 0;

        foreach ($lines as $rawline) {
            // Strip line comments.
            $line = preg_replace('#//.*$#', '', $rawline);
            $line = trim((string)$line);
            if ($line === '') {
                continue;
            }
            $statements = explode(';', $line);
            foreach ($statements as $stmt) {
                $stmt = trim($stmt);
                if ($stmt === '') {
                    continue;
                }
                $lower = strtolower($stmt);
                if (strpos($lower, 'openqasm') === 0 || strpos($lower, 'include') === 0 ||
                    strpos($lower, 'creg') === 0 || strpos($lower, 'barrier') === 0) {
                    continue;
                }
                if (preg_match('/^qreg\s+([a-zA-Z_][a-zA-Z0-9_]*)\s*\[\s*(\d+)\s*\]$/i', $stmt, $m)) {
                    $reg = $m[1];
                    $size = (int)$m[2];
                    $qregoffsets[$reg] = $totalqubits;
                    $qregsizes[$reg] = $size;
                    $totalqubits += $size;
                    continue;
                }
                if (preg_match('/^measure\s+([a-zA-Z_][a-zA-Z0-9_]*)\s*\[\s*(\d+)\s*\]\s*->/i', $stmt, $m)) {
                    $reg = $m[1];
                    $idx = (int)$m[2];
                    $q = ($qregoffsets[$reg] ?? 0) + $idx;
                    $ops[] = [
                        'gate' => 'MEASURE',
                        'qubits' => [$q],
                        'col' => $col++,
                        'params' => [],
                        'order' => count($ops),
                    ];
                    continue;
                }
                // Parse gate instruction: name[(params)] q[0], q[1], ...
                if (preg_match('/^([a-zA-Z_][a-zA-Z0-9_]*)\s*(?:\(([^)]*)\))?\s+(.+)$/', $stmt, $m)) {
                    $gate = self::normalize_gate_name($m[1]);
                    $paramstr = trim((string)($m[2] ?? ''));
                    $argsstr = trim($m[3]);
                    $params = [];
                    if ($paramstr !== '') {
                        foreach (explode(',', $paramstr) as $p) {
                            $params[] = trim($p);
                        }
                    }
                    $targets = [];
                    foreach (explode(',', $argsstr) as $arg) {
                        $arg = trim($arg);
                        if (preg_match('/^([a-zA-Z_][a-zA-Z0-9_]*)\s*\[\s*(\d+)\s*\]$/', $arg, $am)) {
                            $reg = $am[1];
                            $idx = (int)$am[2];
                            $targets[] = ($qregoffsets[$reg] ?? 0) + $idx;
                        }
                    }
                    if (!empty($targets) && isset(self::GATE_ARITY[$gate])) {
                        $ops[] = [
                            'gate' => $gate,
                            'qubits' => $targets,
                            'col' => $col++,
                            'params' => $params,
                            'order' => count($ops),
                        ];
                    }
                }
            }
        }

        if ($totalqubits < 1 || $totalqubits > self::MAX_QUBITS) {
            return null;
        }
        return [
            'qubits' => $totalqubits,
            'operations' => $ops,
            'qasm' => trim($qasm),
        ];
    }

    /**
     * Convert a qubit count and operations array into OpenQASM 2.0.
     */
    public static function operations_to_qasm(int $qubits, array $operations): string {
        $qubits = max(1, min($qubits, self::MAX_QUBITS));
        $lines = [
            'OPENQASM 2.0;',
            'include "qelib1.inc";',
            'qreg q[' . $qubits . '];',
            'creg c[' . $qubits . '];',
        ];
        usort($operations, function($a, $b) {
            $ac = isset($a['col']) ? (int)$a['col'] : (isset($a['time']) ? (int)$a['time'] : 0);
            $bc = isset($b['col']) ? (int)$b['col'] : (isset($b['time']) ? (int)$b['time'] : 0);
            if ($ac !== $bc) {
                return $ac <=> $bc;
            }
            return ((int)($a['order'] ?? 0)) <=> ((int)($b['order'] ?? 0));
        });
        $hasmeasurement = false;
        foreach ($operations as $operation) {
            $gate = self::normalize_gate_name((string)($operation['gate'] ?? $operation['type'] ?? ''));
            $targets = isset($operation['qubits']) && is_array($operation['qubits'])
                ? array_values(array_map('intval', $operation['qubits']))
                : [];
            if ($gate === 'MEASURE') {
                $hasmeasurement = true;
                if (isset($targets[0]) && $targets[0] >= 0 && $targets[0] < $qubits) {
                    $lines[] = 'measure q[' . $targets[0] . '] -> c[' . $targets[0] . '];';
                }
                continue;
            }
            if ($gate === '' || !isset(self::QASM_COMMANDS[$gate]) || empty($targets)) {
                continue;
            }
            $args = [];
            foreach ($targets as $target) {
                $args[] = 'q[' . max(0, min($qubits - 1, $target)) . ']';
            }
            $params = self::extract_params($operation['params'] ?? []);
            $parametertext = !empty($params) ? '(' . implode(',', $params) . ')' : '';
            $lines[] = self::QASM_COMMANDS[$gate] . $parametertext . ' ' . implode(',', $args) . ';';
        }
        if (!$hasmeasurement) {
            for ($q = 0; $q < $qubits; $q++) {
                $lines[] = 'measure q[' . $q . '] -> c[' . $q . '];';
            }
        }
        return implode("\n", $lines);
    }

    /**
     * Canonicalize symmetric gate qubit ordering (e.g. CZ[1,0] == CZ[0,1], SWAP[1,0] == SWAP[0,1]).
     *
     * @param string $gate Canonical uppercase gate name.
     * @param array<int, int> $targets
     * @return array<int, int>
     */
    private static function canonicalize_targets(string $gate, array $targets): array {
        if (($gate === 'CZ' || $gate === 'SWAP' || $gate === 'CP') && count($targets) === 2) {
            sort($targets, SORT_NUMERIC);
        } else if ($gate === 'CCX' && count($targets) === 3) {
            $controls = [$targets[0], $targets[1]];
            sort($controls, SORT_NUMERIC);
            $targets = [$controls[0], $controls[1], $targets[2]];
        } else if ($gate === 'CSWAP' && count($targets) === 3) {
            $swaps = [$targets[1], $targets[2]];
            sort($swaps, SORT_NUMERIC);
            $targets = [$targets[0], $swaps[0], $swaps[1]];
        }
        return $targets;
    }

    /**
     * Canonicalize circuit operations using ASAP topological layer scheduling,
     * ignoring measurement gates, normalizing gate aliases, symmetric qubits, and angles.
     *
     * @param array{qubits: int, operations: array, qasm: string} $parsed
     * @return array<int, array{col: int, gate: string, qubits: array<int, int>, params: array<int, string>}>
     */
    public static function canonicalize_operations(array $parsed): array {
        $qubits = $parsed['qubits'];
        $ops = $parsed['operations'];
        // Sort first by column, then original insertion order so dependencies on the same wire are preserved.
        usort($ops, function($a, $b) {
            $ac = (int)($a['col'] ?? 0);
            $bc = (int)($b['col'] ?? 0);
            if ($ac !== $bc) {
                return $ac <=> $bc;
            }
            return ((int)($a['order'] ?? 0)) <=> ((int)($b['order'] ?? 0));
        });

        $nextlayer = array_fill(0, $qubits, 0);
        $canonical = [];

        foreach ($ops as $op) {
            $gate = self::normalize_gate_name((string)($op['gate'] ?? ''));
            if ($gate === '' || $gate === 'MEASURE') {
                continue;
            }
            $targets = array_values(array_map('intval', $op['qubits'] ?? []));
            if (empty($targets)) {
                continue;
            }
            if (isset(self::GATE_ARITY[$gate]) && count($targets) !== self::GATE_ARITY[$gate]) {
                continue;
            }
            $valid = true;
            foreach ($targets as $q) {
                if ($q < 0 || $q >= $qubits) {
                    $valid = false;
                    break;
                }
            }
            if (!$valid) {
                continue;
            }
            $targets = self::canonicalize_targets($gate, $targets);

            $layer = 0;
            foreach ($targets as $q) {
                if ($nextlayer[$q] > $layer) {
                    $layer = $nextlayer[$q];
                }
            }
            foreach ($targets as $q) {
                $nextlayer[$q] = $layer + 1;
            }

            $normparams = [];
            foreach (self::extract_params($op['params'] ?? []) as $p) {
                $normparams[] = self::normalize_angle($p);
            }

            $canonical[] = [
                'col' => $layer,
                'gate' => $gate,
                'qubits' => $targets,
                'params' => $normparams,
            ];
        }

        usort($canonical, function($a, $b) {
            if ($a['col'] !== $b['col']) {
                return $a['col'] <=> $b['col'];
            }
            $aq = implode(',', $a['qubits']);
            $bq = implode(',', $b['qubits']);
            if ($aq !== $bq) {
                return strcmp($aq, $bq);
            }
            if ($a['gate'] !== $b['gate']) {
                return strcmp($a['gate'], $b['gate']);
            }
            return strcmp(json_encode($a['params']), json_encode($b['params']));
        });

        return $canonical;
    }

    /**
     * Build a canonical JSON signature for structural comparison.
     * Returns null if the circuit is invalid or has no non-measurement gates.
     */
    public static function signature($input): ?string {
        $parsed = self::parse_circuit($input);
        if ($parsed === null) {
            return null;
        }
        $canonical = self::canonicalize_operations($parsed);
        if (empty($canonical)) {
            return null;
        }
        return json_encode(['qubits' => $parsed['qubits'], 'operations' => $canonical]);
    }

    /**
     * Compute a partial structural similarity score in [0.0, 0.99] when two non-empty circuits differ.
     */
    public static function partial_structural_score(
        array $submittedops,
        array $expectedops,
        int $submittedqubits,
        int $expectedqubits
    ): float {
        $subcount = count($submittedops);
        $expcount = count($expectedops);
        if ($subcount === 0 || $expcount === 0) {
            return 0.0;
        }

        $exactkey = fn(array $op): string =>
            $op['col'] . '|' . $op['gate'] . '|' . implode(',', $op['qubits']) . '|' . implode(',', $op['params']);
        $gateparamkey = fn(array $op): string =>
            $op['gate'] . '|' . implode(',', $op['qubits']) . '|' . implode(',', $op['params']);
        $gatequbitkey = fn(array $op): string =>
            $op['gate'] . '|' . implode(',', $op['qubits']);

        $usedsub = [];
        $usedexp = [];
        $credits = 0.0;

        // 1. Exact layer + gate + qubits + params matches (1.0 each).
        $expbyexact = [];
        foreach ($expectedops as $ei => $eop) {
            $expbyexact[$exactkey($eop)][] = $ei;
        }
        foreach ($submittedops as $si => $sop) {
            $k = $exactkey($sop);
            if (!empty($expbyexact[$k])) {
                $ei = array_shift($expbyexact[$k]);
                $usedsub[$si] = true;
                $usedexp[$ei] = true;
                $credits += 1.0;
            }
        }

        // 2. Order-preserving LCS matches on remaining operations by gate + qubits + params (0.8 each).
        $remsub = [];
        foreach ($submittedops as $si => $sop) {
            if (!isset($usedsub[$si])) {
                $remsub[] = $si;
            }
        }
        $remexp = [];
        foreach ($expectedops as $ei => $eop) {
            if (!isset($usedexp[$ei])) {
                $remexp[] = $ei;
            }
        }
        $m = count($remsub);
        $n = count($remexp);
        if ($m > 0 && $n > 0) {
            $dp = array_fill(0, $m + 1, array_fill(0, $n + 1, 0));
            for ($i = $m - 1; $i >= 0; $i--) {
                $sk = $gateparamkey($submittedops[$remsub[$i]]);
                for ($j = $n - 1; $j >= 0; $j--) {
                    if ($sk === $gateparamkey($expectedops[$remexp[$j]])) {
                        $dp[$i][$j] = 1 + $dp[$i + 1][$j + 1];
                    } else {
                        $dp[$i][$j] = max($dp[$i + 1][$j], $dp[$i][$j + 1]);
                    }
                }
            }
            $i = 0;
            $j = 0;
            while ($i < $m && $j < $n) {
                $sk = $gateparamkey($submittedops[$remsub[$i]]);
                $ek = $gateparamkey($expectedops[$remexp[$j]]);
                if ($sk === $ek) {
                    $usedsub[$remsub[$i]] = true;
                    $usedexp[$remexp[$j]] = true;
                    $credits += 0.8;
                    $i++;
                    $j++;
                } else if ($dp[$i + 1][$j] >= $dp[$i][$j + 1]) {
                    $i++;
                } else {
                    $j++;
                }
            }
        }

        // 3. Remaining matches: same gate+qubits+params out of order (0.4), or same gate+qubits with different params (0.5).
        $expbygp = [];
        $expbygq = [];
        foreach ($expectedops as $ei => $eop) {
            if (isset($usedexp[$ei])) {
                continue;
            }
            $expbygp[$gateparamkey($eop)][] = $ei;
            $expbygq[$gatequbitkey($eop)][] = $ei;
        }
        foreach ($submittedops as $si => $sop) {
            if (isset($usedsub[$si])) {
                continue;
            }
            $gp = $gateparamkey($sop);
            if (!empty($expbygp[$gp])) {
                while (!empty($expbygp[$gp])) {
                    $ei = array_shift($expbygp[$gp]);
                    if (!isset($usedexp[$ei])) {
                        $usedsub[$si] = true;
                        $usedexp[$ei] = true;
                        $credits += 0.4;
                        break;
                    }
                }
            }
        }
        foreach ($submittedops as $si => $sop) {
            if (isset($usedsub[$si])) {
                continue;
            }
            $gq = $gatequbitkey($sop);
            if (!empty($expbygq[$gq])) {
                while (!empty($expbygq[$gq])) {
                    $ei = array_shift($expbygq[$gq]);
                    if (!isset($usedexp[$ei])) {
                        $usedsub[$si] = true;
                        $usedexp[$ei] = true;
                        $credits += 0.5;
                        break;
                    }
                }
            }
        }

        $score = $credits / (float)max($expcount, $subcount);
        if ($submittedqubits !== $expectedqubits && $submittedqubits > 0 && $expectedqubits > 0) {
            $score *= (float)min($submittedqubits, $expectedqubits) / (float)max($submittedqubits, $expectedqubits);
        }
        return max(0.0, min(0.99, $score));
    }

    /**
     * Compare two circuits structurally using canonicalized signatures and generate human-readable diffs.
     *
     * @return array{matched: bool, score: float, differences: array<int, string>}
     */
    public static function compare_exact($submittedinput, $expectedinput): array {
        $expected = self::parse_circuit($expectedinput);
        if ($expected === null) {
            return ['matched' => false, 'score' => 0.0, 'differences' => ['The teacher has not saved an answer circuit.']];
        }
        $expectedops = self::canonicalize_operations($expected);
        if (empty($expectedops)) {
            return ['matched' => false, 'score' => 0.0, 'differences' => ['The teacher has not saved an answer circuit.']];
        }

        $submitted = self::parse_circuit($submittedinput);
        if ($submitted === null) {
            return ['matched' => false, 'score' => 0.0, 'differences' => ['The submitted circuit is empty or invalid.']];
        }
        $submittedops = self::canonicalize_operations($submitted);
        if (empty($submittedops)) {
            return ['matched' => false, 'score' => 0.0, 'differences' => ['No quantum gates were placed in the submitted circuit.']];
        }

        $sigsub = json_encode(['qubits' => $submitted['qubits'], 'operations' => $submittedops]);
        $sigexp = json_encode(['qubits' => $expected['qubits'], 'operations' => $expectedops]);
        $matched = ($sigsub === $sigexp);
        if ($matched) {
            return ['matched' => true, 'score' => 1.0, 'differences' => []];
        }

        $score = self::partial_structural_score(
            $submittedops,
            $expectedops,
            $submitted['qubits'],
            $expected['qubits']
        );

        $differences = [];
        if ($submitted['qubits'] !== $expected['qubits']) {
            $differences[] = "Qubit count differs: submitted {$submitted['qubits']}, expected {$expected['qubits']}.";
        }

        $studentcounts = [];
        $expectedcounts = [];
        foreach ($submittedops as $op) {
            $key = $op['gate'] . ':' . implode(',', $op['qubits']);
            $studentcounts[$key] = ($studentcounts[$key] ?? 0) + 1;
        }
        foreach ($expectedops as $op) {
            $key = $op['gate'] . ':' . implode(',', $op['qubits']);
            $expectedcounts[$key] = ($expectedcounts[$key] ?? 0) + 1;
        }
        foreach ($expectedcounts as $key => $count) {
            $delta = $count - ($studentcounts[$key] ?? 0);
            if ($delta > 0) {
                $differences[] = "Missing {$delta} {$key}.";
            }
        }
        foreach ($studentcounts as $key => $count) {
            $delta = $count - ($expectedcounts[$key] ?? 0);
            if ($delta > 0) {
                $differences[] = "Extra {$delta} {$key}.";
            }
        }
        if (count($submittedops) !== count($expectedops)) {
            $differences[] = "Gate count differs: submitted " . count($submittedops) .
                ", expected " . count($expectedops) . ".";
        }

        $max = max(count($submittedops), count($expectedops));
        for ($i = 0; $i < $max; $i++) {
            $student = $submittedops[$i] ?? null;
            $teacher = $expectedops[$i] ?? null;
            if (!$student || !$teacher) {
                continue;
            }
            if ($student['gate'] !== $teacher['gate']) {
                $differences[] = "Gate order/type differs at step " . ($i + 1) .
                    ": submitted {$student['gate']}, expected {$teacher['gate']}.";
            } else if ($student['qubits'] !== $teacher['qubits']) {
                $differences[] = "Qubit selection differs for {$teacher['gate']} at step " . ($i + 1) .
                    ': submitted [' . implode(',', $student['qubits']) .
                    '], expected [' . implode(',', $teacher['qubits']) . '].';
            } else if ($student['params'] !== $teacher['params']) {
                $differences[] = "Parameters differ for {$teacher['gate']} at step " . ($i + 1) .
                    ': submitted (' . implode(', ', $student['params']) .
                    '), expected (' . implode(', ', $teacher['params']) . ').';
            } else if ($student['col'] !== $teacher['col']) {
                $differences[] = "Operation layer differs for {$teacher['gate']} at step " . ($i + 1) . ".";
            }
        }

        if (empty($differences)) {
            $differences[] = 'The circuits differ in operation order or structure.';
        }

        return [
            'matched' => false,
            'score' => $score,
            'differences' => $differences,
        ];
    }

    /**
     * Prepare a sorted list of non-measurement unitary operations with numeric parameters
     * for exact quantum simulation.
     *
     * @return array<int, array{gate: string, qubits: array<int, int>, params: array<int, float>}>|null
     */
    private static function prepare_simulation_ops(array $parsed): ?array {
        $qubits = $parsed['qubits'];
        $ops = $parsed['operations'];
        usort($ops, function($a, $b) {
            $ac = (int)($a['col'] ?? 0);
            $bc = (int)($b['col'] ?? 0);
            if ($ac !== $bc) {
                return $ac <=> $bc;
            }
            return ((int)($a['order'] ?? 0)) <=> ((int)($b['order'] ?? 0));
        });

        $simops = [];
        foreach ($ops as $op) {
            $gate = self::normalize_gate_name((string)($op['gate'] ?? ''));
            if ($gate === '' || $gate === 'MEASURE') {
                continue;
            }
            if (!isset(self::GATE_ARITY[$gate])) {
                return null;
            }
            $targets = array_values(array_map('intval', $op['qubits'] ?? []));
            if (count($targets) !== self::GATE_ARITY[$gate]) {
                return null;
            }
            foreach ($targets as $q) {
                if ($q < 0 || $q >= $qubits) {
                    return null;
                }
            }
            if (count(array_unique($targets)) !== count($targets)) {
                return null;
            }
            $numparams = [];
            foreach (self::extract_params($op['params'] ?? []) as $p) {
                $val = self::evaluate_angle($p);
                if ($val === null) {
                    return null;
                }
                $numparams[] = $val;
            }
            $simops[] = [
                'gate' => $gate,
                'qubits' => $targets,
                'params' => $numparams,
            ];
        }
        return $simops;
    }

    /**
     * Return the 2x2 matrix [a00r,a00i, a01r,a01i, a10r,a10i, a11r,a11i] for a single-qubit gate.
     *
     * @return array<int, float>
     */
    private static function single_qubit_matrix(string $gate, array $params): array {
        $s2 = M_SQRT1_2;
        switch ($gate) {
            case 'I':
                return [1.0, 0.0, 0.0, 0.0, 0.0, 0.0, 1.0, 0.0];
            case 'H':
                return [$s2, 0.0, $s2, 0.0, $s2, 0.0, -$s2, 0.0];
            case 'X':
                return [0.0, 0.0, 1.0, 0.0, 1.0, 0.0, 0.0, 0.0];
            case 'Y':
                return [0.0, 0.0, 0.0, -1.0, 0.0, 1.0, 0.0, 0.0];
            case 'Z':
                return [1.0, 0.0, 0.0, 0.0, 0.0, 0.0, -1.0, 0.0];
            case 'S':
                return [1.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 1.0];
            case 'SDG':
                return [1.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, -1.0];
            case 'T':
                return [1.0, 0.0, 0.0, 0.0, 0.0, 0.0, $s2, $s2];
            case 'TDG':
                return [1.0, 0.0, 0.0, 0.0, 0.0, 0.0, $s2, -$s2];
            case 'SX':
                return [0.5, 0.5, 0.5, -0.5, 0.5, -0.5, 0.5, 0.5];
            case 'SXDG':
                return [0.5, -0.5, 0.5, 0.5, 0.5, 0.5, 0.5, -0.5];
            case 'RX':
                $t = ($params[0] ?? 0.0) * 0.5;
                $c = cos($t);
                $s = sin($t);
                return [$c, 0.0, 0.0, -$s, 0.0, -$s, $c, 0.0];
            case 'RY':
                $t = ($params[0] ?? 0.0) * 0.5;
                $c = cos($t);
                $s = sin($t);
                return [$c, 0.0, -$s, 0.0, $s, 0.0, $c, 0.0];
            case 'RZ':
                $t = ($params[0] ?? 0.0) * 0.5;
                $c = cos($t);
                $s = sin($t);
                return [$c, -$s, 0.0, 0.0, 0.0, 0.0, $c, $s];
            case 'P':
                $phi = $params[0] ?? 0.0;
                return [1.0, 0.0, 0.0, 0.0, 0.0, 0.0, cos($phi), sin($phi)];
            case 'U2':
                $phi = $params[0] ?? 0.0;
                $lam = $params[1] ?? 0.0;
                return [
                    $s2, 0.0,
                    -$s2 * cos($lam), -$s2 * sin($lam),
                    $s2 * cos($phi), $s2 * sin($phi),
                    $s2 * cos($phi + $lam), $s2 * sin($phi + $lam),
                ];
            case 'U':
            default:
                $theta = ($params[0] ?? 0.0) * 0.5;
                $phi = $params[1] ?? 0.0;
                $lam = $params[2] ?? 0.0;
                $c = cos($theta);
                $s = sin($theta);
                return [
                    $c, 0.0,
                    -$s * cos($lam), -$s * sin($lam),
                    $s * cos($phi), $s * sin($phi),
                    $c * cos($phi + $lam), $c * sin($phi + $lam),
                ];
        }
    }

    /**
     * Apply a list of simulation operations onto a basis state |basisindex>
     * and return [$re, $im] statevector arrays of length 2^$qubits.
     *
     * @return array{0: array<int, float>, 1: array<int, float>}
     */
    private static function simulate_basis_state(int $qubits, array $simops, int $basisindex): array {
        $dim = 1 << $qubits;
        $re = array_fill(0, $dim, 0.0);
        $im = array_fill(0, $dim, 0.0);
        $re[$basisindex] = 1.0;

        foreach ($simops as $op) {
            $gate = $op['gate'];
            $targets = $op['qubits'];
            $params = $op['params'];

            if ($gate === 'I') {
                continue;
            }
            if ($gate === 'SWAP') {
                $m0 = 1 << $targets[0];
                $m1 = 1 << $targets[1];
                for ($i = 0; $i < $dim; $i++) {
                    if (($i & $m0) !== 0 && ($i & $m1) === 0) {
                        $j = ($i & ~$m0) | $m1;
                        $tr = $re[$i];
                        $ti = $im[$i];
                        $re[$i] = $re[$j];
                        $im[$i] = $im[$j];
                        $re[$j] = $tr;
                        $im[$j] = $ti;
                    }
                }
                continue;
            }
            if ($gate === 'CSWAP') {
                $mc = 1 << $targets[0];
                $m0 = 1 << $targets[1];
                $m1 = 1 << $targets[2];
                for ($i = 0; $i < $dim; $i++) {
                    if (($i & $mc) !== 0 && ($i & $m0) !== 0 && ($i & $m1) === 0) {
                        $j = ($i & ~$m0) | $m1;
                        $tr = $re[$i];
                        $ti = $im[$i];
                        $re[$i] = $re[$j];
                        $im[$i] = $im[$j];
                        $re[$j] = $tr;
                        $im[$j] = $ti;
                    }
                }
                continue;
            }
            if ($gate === 'CCX') {
                $mc1 = 1 << $targets[0];
                $mc2 = 1 << $targets[1];
                $mt = 1 << $targets[2];
                for ($i = 0; $i < $dim; $i++) {
                    if (($i & $mc1) !== 0 && ($i & $mc2) !== 0 && ($i & $mt) === 0) {
                        $j = $i | $mt;
                        $tr = $re[$i];
                        $ti = $im[$i];
                        $re[$i] = $re[$j];
                        $im[$i] = $im[$j];
                        $re[$j] = $tr;
                        $im[$j] = $ti;
                    }
                }
                continue;
            }

            // Controlled 2-qubit or single-qubit unitary gate.
            $ctrlmask = 0;
            if (count($targets) === 2) {
                $ctrlmask = 1 << $targets[0];
                $tbit = 1 << $targets[1];
                $basegate = substr($gate, 1); // CX->X, CY->Y, CZ->Z, CH->H, CRX->RX, CRY->RY, CRZ->RZ, CP->P.
            } else {
                $tbit = 1 << $targets[0];
                $basegate = $gate;
            }

            [$u00r, $u00i, $u01r, $u01i, $u10r, $u10i, $u11r, $u11i] =
                self::single_qubit_matrix($basegate, $params);

            for ($i = 0; $i < $dim; $i++) {
                if (($i & $tbit) !== 0) {
                    continue;
                }
                if ($ctrlmask !== 0 && ($i & $ctrlmask) === 0) {
                    continue;
                }
                $j = $i | $tbit;
                $a0r = $re[$i];
                $a0i = $im[$i];
                $a1r = $re[$j];
                $a1i = $im[$j];

                $re[$i] = ($u00r * $a0r - $u00i * $a0i) + ($u01r * $a1r - $u01i * $a1i);
                $im[$i] = ($u00r * $a0i + $u00i * $a0r) + ($u01r * $a1i + $u01i * $a1r);
                $re[$j] = ($u10r * $a0r - $u10i * $a0i) + ($u11r * $a1r - $u11i * $a1i);
                $im[$j] = ($u10r * $a0i + $u10i * $a0r) + ($u11r * $a1i + $u11i * $a1r);
            }
        }

        return [$re, $im];
    }

    /**
     * Compute exact unitary equivalence fidelity |Tr(U_expected^dagger * U_submitted)|^2 / D^2
     * between two circuits on the same qubit count.
     *
     * Returns null if either circuit cannot be simulated locally.
     */
    public static function unitary_fidelity($submittedinput, $expectedinput): ?float {
        $submitted = self::parse_circuit($submittedinput);
        $expected = self::parse_circuit($expectedinput);
        if ($submitted === null || $expected === null) {
            return null;
        }
        if ($submitted['qubits'] !== $expected['qubits']) {
            return 0.0;
        }
        $qubits = $submitted['qubits'];
        $subops = self::prepare_simulation_ops($submitted);
        $expops = self::prepare_simulation_ops($expected);
        if ($subops === null || $expops === null) {
            return null;
        }
        if (empty($expops)) {
            return null;
        }
        if (empty($subops)) {
            // Submitted circuit is identity; compute |Tr(U_expected)|^2 / D^2 directly.
            $subops = [];
        }

        $dim = 1 << $qubits;
        $trre = 0.0;
        $trim = 0.0;

        for ($basis = 0; $basis < $dim; $basis++) {
            [$sre, $sim] = self::simulate_basis_state($qubits, $subops, $basis);
            [$ere, $eim] = self::simulate_basis_state($qubits, $expops, $basis);
            // Accumulate <expected | submitted> = sum_k conj(e_k) * s_k.
            for ($k = 0; $k < $dim; $k++) {
                $trre += $ere[$k] * $sre[$k] + $eim[$k] * $sim[$k];
                $trim += $ere[$k] * $sim[$k] - $eim[$k] * $sre[$k];
            }
        }

        $fidelity = ($trre * $trre + $trim * $trim) / (float)($dim * $dim);
        return max(0.0, min(1.0, $fidelity));
    }

    /**
     * Compute exact statevector measurement probabilities from |0...0> for a circuit.
     *
     * @return array<string, float>|null
     */
    public static function state_probabilities($input): ?array {
        $parsed = self::parse_circuit($input);
        if ($parsed === null) {
            return null;
        }
        $simops = self::prepare_simulation_ops($parsed);
        if ($simops === null) {
            return null;
        }
        $qubits = $parsed['qubits'];
        [$re, $im] = self::simulate_basis_state($qubits, $simops, 0);
        $dim = 1 << $qubits;
        $probs = [];
        for ($i = 0; $i < $dim; $i++) {
            $p = $re[$i] * $re[$i] + $im[$i] * $im[$i];
            if ($p > 1e-12) {
                $bitstr = str_pad(decbin($i), $qubits, '0', STR_PAD_LEFT);
                $probs[$bitstr] = $p;
            }
        }
        return $probs;
    }
}
