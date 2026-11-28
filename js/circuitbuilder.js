/**
 * Quantum Studio - assignment circuit designer.
 * Plain browser script used directly by view.php.
 */
(function () {
    'use strict';

    var MAXQ = 8;
    var MINCOLS = 12;
    var CW = 56;
    var RH = 50;
    var LP = 54;
    var TP = 26;
    var NS = 'http://www.w3.org/2000/svg';

    var DEF = {
        H: {n: 1, q: 'h'}, X: {n: 1, q: 'x'}, Y: {n: 1, q: 'y'},
        Z: {n: 1, q: 'z'}, I: {n: 1, q: 'id'},
        S: {n: 1, q: 's'}, Sdg: {n: 1, q: 'sdg', l: 'S†'},
        T: {n: 1, q: 't'}, Tdg: {n: 1, q: 'tdg', l: 'T†'},
        SX: {n: 1, q: 'sx', l: '√X'}, SXdg: {n: 1, q: 'sxdg', l: '√X†'},
        Rx: {n: 1, q: 'rx', p: ['θ']}, Ry: {n: 1, q: 'ry', p: ['θ']},
        Rz: {n: 1, q: 'rz', p: ['θ']}, P: {n: 1, q: 'p', p: ['φ']},
        U: {n: 1, q: 'u3', p: ['θ', 'φ', 'λ']},
        CX: {n: 2, q: 'cx', base: 'X'}, CZ: {n: 2, q: 'cz', dot: true},
        CY: {n: 2, q: 'cy', base: 'Y'}, CH: {n: 2, q: 'ch', base: 'H'},
        SWAP: {n: 2, q: 'swap', swap: true},
        CRx: {n: 2, q: 'crx', base: 'Rx', p: ['θ']},
        CRy: {n: 2, q: 'cry', base: 'Ry', p: ['θ']},
        CRz: {n: 2, q: 'crz', base: 'Rz', p: ['θ']},
        CP: {n: 2, q: 'cp', dot: true, p: ['φ']},
        CCX: {n: 3, q: 'ccx', base: 'X'},
        CSWAP: {n: 3, q: 'cswap', swap: true},
        M: {n: 1, q: 'measure', l: 'M'}
    };

    var DEF_BY_UPPER = {};
    Object.keys(DEF).forEach(function (key) {
        DEF_BY_UPPER[key.toUpperCase()] = key;
    });
    DEF_BY_UPPER.ID = 'I';
    DEF_BY_UPPER.IDENTITY = 'I';
    DEF_BY_UPPER.CNOT = 'CX';
    DEF_BY_UPPER['CONTROLED-X'] = 'CX';
    DEF_BY_UPPER['CONTROLLED-X'] = 'CX';
    DEF_BY_UPPER.U3 = 'U';
    DEF_BY_UPPER.U1 = 'P';
    DEF_BY_UPPER.CU1 = 'CP';
    DEF_BY_UPPER.MEASURE = 'M';

    function resolveGateName(raw) {
        if (!raw) {
            return null;
        }
        var key = String(raw).trim();
        if (DEF[key]) {
            return key;
        }
        return DEF_BY_UPPER[key.toUpperCase()] || null;
    }

    function normalizeParams(params) {
        if (Array.isArray(params)) {
            return params.map(function (p) { return String(p); });
        }
        if (params && typeof params === 'object') {
            var out = [];
            ['theta', 'phi', 'lambda'].forEach(function (k) {
                if (Object.prototype.hasOwnProperty.call(params, k)) {
                    out.push(String(params[k]));
                }
            });
            if (out.length) {
                return out;
            }
            return Object.keys(params).map(function (k) { return String(params[k]); });
        }
        return [];
    }

    function el(tag, attrs, parent) {
        var e = document.createElementNS(NS, tag);
        Object.keys(attrs || {}).forEach(function (key) {
            e.setAttribute(key, attrs[key]);
        });
        if (parent) {
            parent.appendChild(e);
        }
        return e;
    }

    function init(root) {
        var $ = function (sel) { return root.querySelector(sel); };
        var form = root.querySelector('form') || root.closest('form');
        var scope = form || root;
        var canvas = $('[data-role="canvas"]');
        var qlabel = $('[data-role="qubits"]');
        var status = $('[data-role="status"]');
        var preview = $('[data-role="preview"]');
        var fQubits = $('[data-role="f-qubits"]') || scope.querySelector('[name="qubits"]');
        var fQasm = $('[data-role="f-qasm"]') || scope.querySelector('[name="qasm"]');
        var fOps = $('[data-role="f-ops"]') || scope.querySelector('[name="operations"]');
        var fTeacherAnswer = $('[data-role="f-teacheranswer"]') || scope.querySelector('[name="teacheranswer"]');
        var fAutoExpired = $('[data-role="f-autoexpired"]');
        var readonly = root.getAttribute('data-readonly') === '1';
        var timerBar = $('[data-role="timer-bar"]');
        var timerBox = $('[data-role="timer-box"]');
        var timerToggle = $('[data-role="timer-toggle"]');
        var timerDisplay = $('[data-role="timer-display"]');
        var remainingAttr = root.getAttribute('data-remaining');
        var autosaveCmid = parseInt(root.getAttribute('data-cmid') || '0', 10);
        var autosaveSesskey = root.getAttribute('data-sesskey') || '';
        var autosaveWwwroot = (root.getAttribute('data-wwwroot') || '').replace(/\/+$/, '');
        var autosaveTimer = null;
        var hasSubmitted = false;
        if (!canvas) {
            return;
        }
        var btn = {
            minus: $('[data-act="minus"]'),
            plus: $('[data-act="plus"]'),
            undo: $('[data-act="undo"]'),
            redo: $('[data-act="redo"]'),
            clear: $('[data-act="clear"]')
        };
        var gateBtns = root.querySelectorAll('[data-qsgate]');
        var simulateBtn = root.querySelector('[data-act="simulate"]');
        var results = $('[data-role="results"]');
        var nq = 2;
        var ops = [];
        var hist = [];
        var hi = -1;
        var selected = null;
        var pending = null;

        try {
            var initial = JSON.parse(root.getAttribute('data-initial') || '{}');
            nq = Math.max(1, Math.min(MAXQ, parseInt(initial.qubits, 10) || 2));
            (initial.operations || []).forEach(function (operation, index) {
                var gate = operation && resolveGateName(operation.gate || operation.type);
                if (!operation || !DEF[gate] || !Array.isArray(operation.qubits)) {
                    return;
                }
                var valid = operation.qubits.length === DEF[gate].n &&
                    operation.qubits.every(function (q) {
                        return Number.isInteger(q) && q >= 0 && q < nq;
                    });
                if (valid) {
                    ops.push({
                        gate: gate,
                        col: Number.isInteger(operation.col)
                            ? operation.col
                            : (Number.isInteger(operation.time) ? operation.time : index),
                        qubits: operation.qubits.slice(),
                        params: normalizeParams(operation.params)
                    });
                }
            });
        } catch (e) {
            ops = [];
        }

        function cols() {
            var maximum = 0;
            ops.forEach(function (operation) {
                maximum = Math.max(maximum, operation.col + 1);
            });
            return Math.max(MINCOLS, maximum + 2);
        }

        function qy(q) { return TP + q * RH + RH / 2; }
        function cx(col) { return LP + col * CW + CW / 2; }
        function say(text, type) {
            if (!status) { return; }
            status.textContent = text || '';
            // Map type → Moodle alert class (info is default).
            var cls = { error: 'danger', warning: 'warning', success: 'success' };
            status.className = 'qs-d-status alert alert-' + (cls[type] || 'info') + (text ? '' : ' d-none');
            if (!text) { status.className += ' d-none'; }
        }

        // ── Moodle-style inline modal for rotation gate parameters ──────────
        // Build a Bootstrap modal that Moodle already styles, without any
        // browser native prompt(). Returns a Promise<string[]|null>.
        function askParamsModal(paramDefs) {
            return new Promise(function (resolve) {
                var existingModal = document.getElementById('qs-param-modal');
                if (existingModal) { existingModal.remove(); }

                var fieldHtml = paramDefs.map(function (name, idx) {
                    return '<div class="form-group mb-3">' +
                        '<label for="qs-param-' + idx + '" class="col-form-label font-weight-bold">' +
                        name + ' <small class="text-muted">(radians, e.g. pi/2)</small></label>' +
                        '<input type="text" id="qs-param-' + idx + '" class="form-control qs-param-input"' +
                        ' value="pi/2" autocomplete="off" spellcheck="false">' +
                        '</div>';
                }).join('');

                var html =
                    '<div class="modal fade" id="qs-param-modal" tabindex="-1" role="dialog"' +
                    '     aria-labelledby="qs-param-modal-label" aria-modal="true">' +
                    '  <div class="modal-dialog modal-dialog-centered" role="document">' +
                    '    <div class="modal-content">' +
                    '      <div class="modal-header">' +
                    '        <h5 class="modal-title" id="qs-param-modal-label">Gate parameters</h5>' +
                    '        <button type="button" class="close" data-dismiss="modal" aria-label="Close">' +
                    '          <span aria-hidden="true">&times;</span></button>' +
                    '      </div>' +
                    '      <div class="modal-body">' + fieldHtml + '</div>' +
                    '      <div class="modal-footer">' +
                    '        <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>' +
                    '        <button type="button" class="btn btn-primary" id="qs-param-ok">Apply</button>' +
                    '      </div>' +
                    '    </div>' +
                    '  </div>' +
                    '</div>';

                var wrapper = document.createElement('div');
                wrapper.innerHTML = html;
                var modal = wrapper.firstElementChild;
                document.body.appendChild(modal);

                function getValues() {
                    var values = [];
                    var valid = true;
                    modal.querySelectorAll('.qs-param-input').forEach(function (input) {
                        var v = input.value.trim().toLowerCase();
                        var ok = /^[0-9pi.+\-*\/() ]+$/.test(v);
                        if (ok) {
                            try { ok = isFinite(Function('"use strict";var pi=Math.PI;return (' + v + ');')()); }
                            catch (e) { ok = false; }
                        }
                        if (!ok) {
                            input.classList.add('is-invalid');
                            valid = false;
                        } else {
                            input.classList.remove('is-invalid');
                            values.push(v);
                        }
                    });
                    return valid ? values : null;
                }

                function cleanup(result) {
                    // Hide via Bootstrap if available, otherwise just remove.
                    if (window.jQuery && window.jQuery.fn && window.jQuery.fn.modal) {
                        window.jQuery(modal).modal('hide');
                        window.jQuery(modal).on('hidden.bs.modal', function () { modal.remove(); });
                    } else {
                        modal.remove();
                        var backdrop = document.querySelector('.modal-backdrop');
                        if (backdrop) { backdrop.remove(); }
                        document.body.classList.remove('modal-open');
                        document.body.style.overflow = '';
                        document.body.style.paddingRight = '';
                    }
                    resolve(result);
                }

                modal.querySelector('#qs-param-ok').addEventListener('click', function () {
                    var vals = getValues();
                    if (vals) { cleanup(vals); }
                });
                modal.querySelectorAll('[data-dismiss="modal"]').forEach(function (btn) {
                    btn.addEventListener('click', function () { cleanup(null); });
                });
                modal.addEventListener('keydown', function (e) {
                    if (e.key === 'Enter') {
                        var vals = getValues();
                        if (vals) { cleanup(vals); }
                    }
                    if (e.key === 'Escape') { cleanup(null); }
                });

                // Open via Bootstrap jQuery plugin if present, else manually.
                if (window.jQuery && window.jQuery.fn && window.jQuery.fn.modal) {
                    window.jQuery(modal).modal('show');
                } else {
                    modal.classList.add('show');
                    modal.style.display = 'block';
                    document.body.classList.add('modal-open');
                    var backdrop = document.createElement('div');
                    backdrop.className = 'modal-backdrop fade show';
                    document.body.appendChild(backdrop);
                }
                // Focus first input.
                setTimeout(function () {
                    var first = modal.querySelector('.qs-param-input');
                    if (first) { first.focus(); first.select(); }
                }, 50);
            });
        }
        function occupied(col, q) {
            return ops.some(function (operation) {
                return operation.col === col && operation.qubits.indexOf(q) > -1;
            });
        }

        function generateQasm() {
            var lines = [
                'OPENQASM 2.0;',
                'include "qelib1.inc";',
                'qreg q[' + nq + '];',
                'creg c[' + nq + '];'
            ];
            var hasMeasurement = false;
            ops.slice().sort(function (a, b) { return a.col - b.col; }).forEach(function (operation) {
                var definition = DEF[operation.gate];
                if (operation.gate === 'M') {
                    hasMeasurement = true;
                    lines.push('measure q[' + operation.qubits[0] + '] -> c[' +
                        operation.qubits[0] + '];');
                    return;
                }
                var args = operation.qubits.map(function (q) { return 'q[' + q + ']'; }).join(',');
                var params = operation.params && operation.params.length
                    ? '(' + operation.params.join(',') + ')'
                    : '';
                lines.push(definition.q + params + ' ' + args + ';');
            });
            if (!hasMeasurement) {
                for (var qubit = 0; qubit < nq; qubit++) {
                    lines.push('measure q[' + qubit + '] -> c[' + qubit + '];');
                }
            }
            return lines.join('\n');
        }

        function box(g, x, y, label) {
            el('rect', {x: x - 18, y: y - 16, width: 36, height: 32, rx: 5,
                'class': 'qs-gate-box'}, g);
            el('text', {x: x, y: y + 5, 'text-anchor': 'middle',
                'class': 'qs-gate-text'}, g).textContent = label;
        }

        function dot(g, x, y) {
            el('circle', {cx: x, cy: y, r: 5, 'class': 'qs-gate-dot'}, g);
        }

        function plus(g, x, y) {
            el('circle', {cx: x, cy: y, r: 13, 'class': 'qs-gate-target'}, g);
            el('line', {x1: x - 13, y1: y, x2: x + 13, y2: y,
                'class': 'qs-gate-stroke'}, g);
            el('line', {x1: x, y1: y - 13, x2: x, y2: y + 13,
                'class': 'qs-gate-stroke'}, g);
        }

        function cross(g, x, y) {
            el('line', {x1: x - 8, y1: y - 8, x2: x + 8, y2: y + 8,
                'class': 'qs-gate-stroke'}, g);
            el('line', {x1: x - 8, y1: y + 8, x2: x + 8, y2: y - 8,
                'class': 'qs-gate-stroke'}, g);
        }

        function drawOp(svg, operation) {
            var definition = DEF[operation.gate];
            var x = cx(operation.col);
            var ys = operation.qubits.map(qy);
            var g = el('g', {'class': 'qs-op'}, svg);
            el('title', {}, g).textContent = operation.gate +
                (operation.params && operation.params.length
                    ? '(' + operation.params.join(', ') + ')' : '') +
                ' - click to remove';

            if (operation.qubits.length > 1) {
                el('line', {
                    x1: x,
                    y1: Math.min.apply(null, ys),
                    x2: x,
                    y2: Math.max.apply(null, ys),
                    'class': 'qs-gate-stroke'
                }, g);
            }

            if (operation.qubits.length === 1) {
                box(g, x, ys[0], definition.l || operation.gate);
            } else {
                var controlCount = definition.swap
                    ? operation.qubits.length - 2
                    : (definition.dot ? operation.qubits.length : operation.qubits.length - 1);
                operation.qubits.forEach(function (q, index) {
                    var y = ys[index];
                    if (index < controlCount) {
                        dot(g, x, y);
                    } else if (definition.swap) {
                        cross(g, x, y);
                    } else if (definition.dot) {
                        dot(g, x, y);
                    } else if (definition.base === 'X') {
                        plus(g, x, y);
                    } else {
                        box(g, x, y, definition.base);
                    }
                });
            }

            g.addEventListener('click', function (event) {
                event.stopPropagation();
                ops.splice(ops.indexOf(operation), 1);
                pending = null;
                commit();
            });
        }

        function render() {
            var nc = cols();
            var width = LP + nc * CW + 20;
            var height = TP + nq * RH + 6;
            canvas.innerHTML = '';
            var svg = el('svg', {
                width: width,
                height: height,
                viewBox: '0 0 ' + width + ' ' + height,
                'class': 'qs-svg'
            }, canvas);

            for (var col = 0; col < nc; col++) {
                el('text', {
                    x: cx(col), y: 16, 'text-anchor': 'middle', 'class': 'qs-col-label'
                }, svg).textContent = col;
                el('line', {
                    x1: LP + col * CW,
                    y1: TP,
                    x2: LP + col * CW,
                    y2: height - 6,
                    'class': 'qs-gridline'
                }, svg);
            }
            for (var q = 0; q < nq; q++) {
                el('line', {
                    x1: LP - 8, y1: qy(q), x2: width - 12, y2: qy(q), 'class': 'qs-wire'
                }, svg);
                el('text', {
                    x: 12, y: qy(q) + 4, 'class': 'qs-wire-label'
                }, svg).textContent = 'q' + q;
            }
            for (var c = 0; c < nc; c++) {
                for (var qq = 0; qq < nq; qq++) {
                    (function (column, qubit) {
                        var isPending = pending && pending.col === column &&
                            pending.qubits.indexOf(qubit) > -1;
                        var rect = el('rect', {
                            x: LP + column * CW,
                            y: TP + qubit * RH,
                            width: CW,
                            height: RH,
                            'class': 'qs-cell' + (isPending ? ' qs-cell-pending' : '')
                        }, svg);
                        rect.addEventListener('click', function () { onCell(column, qubit); });
                        rect.addEventListener('dragover', function (event) { event.preventDefault(); });
                        rect.addEventListener('drop', function (event) {
                            event.preventDefault();
                            var gate = event.dataTransfer.getData('text/plain');
                            if (DEF[gate]) {
                                setSelected(gate);
                                onCell(column, qubit);
                            }
                        });
                    })(c, qq);
                }
            }
            ops.forEach(function (operation) { drawOp(svg, operation); });
        }

        function snapshot() {
            return JSON.stringify({q: nq, o: ops});
        }

        function sync() {
            if (qlabel) {
                qlabel.textContent = nq;
            }
            if (fQubits) {
                fQubits.value = nq;
            }
            var code = generateQasm();
            if (fQasm) {
                fQasm.value = code;
            }
            if (preview) {
                preview.textContent = code;
            }
            var operations = ops.map(function (operation) {
                return {
                    gate: operation.gate,
                    qubits: operation.qubits,
                    col: operation.col,
                    params: operation.params
                };
            });
            if (fOps) {
                fOps.value = JSON.stringify(operations);
            }
            if (fTeacherAnswer) {
                fTeacherAnswer.value = operations.length ? JSON.stringify({
                    qasm: code,
                    qubits: nq,
                    operations: operations
                }) : '';
            }
            btn.minus.disabled = nq <= 1;
            btn.plus.disabled = nq >= MAXQ;
            btn.undo.disabled = hi <= 0;
            btn.redo.disabled = hi >= hist.length - 1;
        }

        function scheduleAutosave() {
            if (readonly || !autosaveCmid || !autosaveSesskey || !autosaveWwwroot) {
                return;
            }
            if (autosaveTimer) {
                clearTimeout(autosaveTimer);
            }
            autosaveTimer = setTimeout(function () {
                var payload = JSON.stringify({
                    qasm: generateQasm(),
                    qubits: nq,
                    operations: ops.map(function (operation) {
                        return {
                            gate: operation.gate,
                            qubits: operation.qubits,
                            col: operation.col,
                            params: operation.params
                        };
                    })
                });
                var url = autosaveWwwroot + '/lib/ajax/service.php?sesskey=' +
                    encodeURIComponent(autosaveSesskey) + '&info=mod_quantumstudio_save_circuit';
                fetch(url, {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify([{
                        index: 0,
                        methodname: 'mod_quantumstudio_save_circuit',
                        args: {
                            cmid: autosaveCmid,
                            name: '__assignment_draft__',
                            circuit: payload
                        }
                    }])
                }).catch(function () {});
            }, 800);
        }

        function changed() {
            render();
            sync();
        }

        function commit() {
            if (readonly) {
                return;
            }
            hist = hist.slice(0, hi + 1);
            hist.push(snapshot());
            hi = hist.length - 1;
            changed();
            scheduleAutosave();
        }

        function restore(snapshotText) {
            var restored = JSON.parse(snapshotText);
            nq = restored.q;
            ops = restored.o;
            pending = null;
            changed();
        }

        function setSelected(gate) {
            selected = gate;
            pending = null;
            gateBtns.forEach(function (button) {
                button.classList.toggle('active',
                    button.getAttribute('data-qsgate') === gate);
            });
            say(gate
                ? 'Selected ' + gate + (DEF[gate].n > 1
                    ? ' - click ' + DEF[gate].n + ' qubits in one column.'
                    : ' - click a slot on the circuit.')
                : '', 'info');
            render();
        }

        // askParams is now async (returns a Promise) via askParamsModal.
        function askParams(names) {
            return askParamsModal(names);
        }

        function onCell(col, q) {
            if (readonly) {
                return;
            }
            if (!selected) {
                say('Select a gate from the palette first.', 'info');
                return;
            }
            var definition = DEF[selected];
            if (occupied(col, q)) {
                say('That slot is already used.', 'warning');
                return;
            }
            if (!pending || pending.col !== col || pending.gate !== selected) {
                pending = {gate: selected, col: col, qubits: []};
            }
            if (pending.qubits.indexOf(q) > -1) {
                return;
            }
            pending.qubits.push(q);
            if (pending.qubits.length < definition.n) {
                say(selected + ': pick qubit ' + (pending.qubits.length + 1) +
                    ' of ' + definition.n + ' in column ' + col +
                    (definition.n > 1 ? ' (target last).' : '.'), 'info');
                render();
                return;
            }
            var params = [];
            if (definition.p) {
                // askParams is async (modal-based). Handle with Promise chain.
                askParams(definition.p).then(function (resolvedParams) {
                    if (!resolvedParams) {
                        pending = null;
                        render();
                        return;
                    }
                    ops.push({
                        gate: selected,
                        col: col,
                        qubits: pending.qubits.slice(),
                        params: resolvedParams
                    });
                    pending = null;
                    say('');
                    commit();
                });
                return; // onCell returns immediately; commit happens in .then()
            }
            ops.push({
                gate: selected,
                col: col,
                qubits: pending.qubits.slice(),
                params: params
            });
            pending = null;
            say('');
            commit();
        }

        gateBtns.forEach(function (button) {
            var gate = button.getAttribute('data-qsgate');
            button.setAttribute('draggable', 'true');
            button.addEventListener('click', function () {
                setSelected(selected === gate ? null : gate);
            });
            button.addEventListener('dragstart', function (event) {
                event.dataTransfer.setData('text/plain', gate);
            });
        });

        btn.plus.addEventListener('click', function () {
            if (nq < MAXQ) {
                nq++;
                pending = null;
                commit();
            }
        });
        btn.minus.addEventListener('click', function () {
            if (nq > 1) {
                nq--;
                ops = ops.filter(function (operation) {
                    return operation.qubits.every(function (q) { return q < nq; });
                });
                pending = null;
                commit();
            }
        });
        btn.undo.addEventListener('click', function () {
            if (hi > 0) {
                hi--;
                restore(hist[hi]);
            }
        });
        btn.redo.addEventListener('click', function () {
            if (hi < hist.length - 1) {
                hi++;
                restore(hist[hi]);
            }
        });
        btn.clear.addEventListener('click', function () {
            if (ops.length) {
                ops = [];
                pending = null;
                commit();
            }
        });
        if (simulateBtn) {
            simulateBtn.addEventListener('click', function () {
                sync();
                var base = (root.getAttribute('data-apiurl') || 'https://quantum-studio-2.onrender.com').replace(/\/+$/, '');
                var endpoint = base + '/simulate';
                var qasm = generateQasm();
                if (ops.length === 0) {
                    say('Add at least one gate before running the simulation.', 'warning');
                    return;
                }
                // Show Moodle-style spinner while waiting for the backend.
                simulateBtn.disabled = true;
                simulateBtn.innerHTML =
                    '<span class="spinner-border spinner-border-sm mr-1" role="status" aria-hidden="true"></span>' +
                    'Simulating&hellip;';
                say('');
                if (results) { results.innerHTML = ''; }
                fetch(endpoint, {
                    method: 'POST',
                    mode: 'cors',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({ qasm: qasm, shots: 4096, mode: 'qasm' })
                }).then(function (response) {
                    if (!response.ok) { throw new Error('Simulation request failed'); }
                    return response.json();
                }).then(function (data) {
                    simulateBtn.disabled = false;
                    simulateBtn.textContent = 'Run simulation';
                    say('Simulation complete.', 'success');
                    if (!results) { return; }
                    var counts = data.counts || {};
                    var total = Object.keys(counts).reduce(function (sum, state) {
                        return sum + Number(counts[state] || 0);
                    }, 0);
                    var rows = Object.keys(counts).sort().map(function (state) {
                        var probability = total ? (Number(counts[state]) / total) * 100 : 0;
                        return '<tr><td><code>' + state + '</code></td><td>' +
                            probability.toFixed(2) + '%</td><td>' +
                            Number(counts[state]) + '</td></tr>';
                    }).join('');
                    results.innerHTML =
                        '<h6 class="mt-2">Measurement probabilities</h6>' +
                        '<table class="table table-sm table-bordered table-striped generaltable">' +
                        '<thead class="thead-light"><tr>' +
                        '<th>State</th><th>Probability</th><th>Counts (shots: 4096)</th>' +
                        '</tr></thead><tbody>' + rows + '</tbody></table>';
                }).catch(function () {
                    simulateBtn.disabled = false;
                    simulateBtn.textContent = 'Run simulation';
                    say('Simulation failed. Check the backend URL and try again.', 'error');
                });
            });
        }
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                setSelected(null);
            }
        });

        if (form) {
            form.addEventListener('submit', function () {
                hasSubmitted = true;
                sync();
            });
        }

        function formatDuration(totalSeconds) {
            var s = Math.max(0, Math.floor(totalSeconds));
            var h = Math.floor(s / 3600);
            var m = Math.floor((s % 3600) / 60);
            var sec = s % 60;
            var pad = function (n) { return n < 10 ? '0' + n : String(n); };
            return h + ':' + pad(m) + ':' + pad(sec);
        }

        if (timerToggle && timerBox) {
            var hideLabel = timerToggle.getAttribute('data-hide') || 'Hide';
            var showLabel = timerToggle.getAttribute('data-show') || 'Show';
            timerToggle.addEventListener('click', function () {
                var hidden = timerBox.style.display === 'none';
                timerBox.style.display = hidden ? '' : 'none';
                timerToggle.textContent = hidden ? hideLabel : showLabel;
            });
        }

        if (remainingAttr !== null && timerDisplay) {
            var initialRem = Math.max(0, parseInt(remainingAttr, 10) || 0);
            var endAt = Date.now() + initialRem * 1000;
            var tickTimer = function () {
                var rem = Math.max(0, Math.ceil((endAt - Date.now()) / 1000));
                timerDisplay.textContent = formatDuration(rem);
                if (timerBar) {
                    timerBar.classList.toggle('qs-timer-danger', rem <= 60);
                }
                if (rem <= 60 && timerBox && timerBox.style.display === 'none' && timerToggle) {
                    timerBox.style.display = '';
                    timerToggle.textContent = timerToggle.getAttribute('data-hide') || 'Hide';
                }
                if (rem <= 0) {
                    clearInterval(timerHandle);
                    if (!hasSubmitted && form) {
                        hasSubmitted = true;
                        if (fAutoExpired) {
                            fAutoExpired.value = '1';
                        }
                        sync();
                        form.submit();
                    }
                }
            };
            var timerHandle = setInterval(tickTimer, 1000);
            tickTimer();
        }

        hist = [snapshot()];
        hi = 0;
        changed();
    }

    function syncFormModeVisibility() {
        var modeSelect = document.querySelector('select[name="mode"]');
        if (!modeSelect) {
            return;
        }
        var toggle = function () {
            var isAssignment = modeSelect.value === 'assignment';
            var assignmentHeader = document.getElementById('id_assignmentsettings');
            var gradeHeader = document.getElementById('id_modstandardgrade');
            var designerRow = document.getElementById('fitem_id_teacheranswerdesigner');
            var studioUrlRow = document.getElementById('fitem_id_studiourl');
            var heightRow = document.getElementById('fitem_id_height');
            if (assignmentHeader) {
                assignmentHeader.style.display = isAssignment ? '' : 'none';
            }
            if (gradeHeader) {
                gradeHeader.style.display = isAssignment ? '' : 'none';
            }
            if (designerRow) {
                designerRow.style.display = isAssignment ? '' : 'none';
            }
            if (studioUrlRow) {
                studioUrlRow.style.display = isAssignment ? 'none' : '';
            }
            if (heightRow) {
                heightRow.style.display = isAssignment ? 'none' : '';
            }
        };
        modeSelect.addEventListener('change', toggle);
        toggle();
    }

    function boot() {
        syncFormModeVisibility();
        document.querySelectorAll('[data-qs-designer]').forEach(init);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
