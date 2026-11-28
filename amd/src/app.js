// Quantum Studio – AMD module.

define(['core/str'], function(Str) {

    // ---------------------------------------------------------------
    // Fullscreen helper
    // ---------------------------------------------------------------
    const initFullscreen = () => {
        const wrapper = document.getElementById('qs-wrapper');
        const btn     = document.getElementById('qs-fullscreen-btn');
        const iconExp = document.getElementById('qs-icon-expand');
        const iconCol = document.getElementById('qs-icon-collapse');

        if (!wrapper || !btn) { return; }

        const strEnter = Str.get_string('fullscreen',     'mod_quantumstudio');
        const strExit  = Str.get_string('exitfullscreen', 'mod_quantumstudio');

        const setExpanded = (on) => {
            Promise.all([strEnter, strExit]).then(([enter, exit]) => {
                const label = on ? exit : enter;
                btn.setAttribute('aria-label', label);
                btn.setAttribute('title', label);
            });
            if (iconExp) { iconExp.style.display = on ? 'none' : ''; }
            if (iconCol) { iconCol.style.display = on ? ''     : 'none'; }
        };

        // CSS fallback – defined first so the native path can reference it.
        const cssExpand = () => {
            wrapper.classList.add('qs-expanded');
            document.body.classList.add('qs-noscroll');
            setExpanded(true);
        };
        const cssCollapse = () => {
            wrapper.classList.remove('qs-expanded');
            document.body.classList.remove('qs-noscroll');
            setExpanded(false);
        };

        // Try native Fullscreen API (Chrome / Edge / Firefox / Safari 16.4+).
        const reqFs  = wrapper.requestFullscreen
                    || wrapper.webkitRequestFullscreen
                    || wrapper.mozRequestFullScreen;
        const exitFs = document.exitFullscreen
                    || document.webkitExitFullscreen
                    || document.mozCancelFullScreen;
        const isFs   = () => !!(
            document.fullscreenElement       ||
            document.webkitFullscreenElement ||
            document.mozFullScreenElement
        );

        if (reqFs) {
            btn.addEventListener('click', () => {
                if (isFs()) {
                    if (exitFs) { exitFs.call(document); }
                } else {
                    reqFs.call(wrapper).catch(() => cssExpand());
                }
            });
            ['fullscreenchange', 'webkitfullscreenchange', 'mozfullscreenchange'].forEach(ev => {
                document.addEventListener(ev, () => setExpanded(isFs()));
            });
        } else {
            // CSS-only path (iOS Safari, etc.)
            btn.addEventListener('click', () =>
                wrapper.classList.contains('qs-expanded') ? cssCollapse() : cssExpand()
            );
        }

        // ESC also collapses the CSS fallback overlay.
        document.addEventListener('keydown', e => {
            if (e.key === 'Escape' && wrapper.classList.contains('qs-expanded')) {
                cssCollapse();
            }
        });
    };

    // ---------------------------------------------------------------
    // init – called by view.php with no arguments (auth is server-side)
    // ---------------------------------------------------------------
    const initAssignmentBuilder = () => {
        const builder = document.getElementById('qs-assignment-builder');
        if (!builder) { return; }

        const form = document.getElementById('qs-assignment-form');
        const grid = document.getElementById('qs-circuit-grid');
        const qubitInput = document.getElementById('qs-qubit-count');
        const hiddenQubits = form?.querySelector('[name="qubits"]');
        const qasmInput = document.getElementById('qs-qasm');
        const operationsInput = document.getElementById('qs-operations');
        const gateButtons = builder.querySelectorAll('[data-gate]');
        let selectedGate = null;
        let selectedQubits = [];
        let qubits = parseInt(qubitInput?.value || '2', 10);
        let operations = [];

        try {
            const initial = JSON.parse(builder.dataset.initial || '{}');
            qubits = parseInt(initial.qubits || qubits, 10);
            operations = Array.isArray(initial.operations) ? initial.operations : [];
            if (qubitInput) { qubitInput.value = qubits; }
        } catch (e) {
            operations = [];
        }

        const getLabel = (gate) => ({
            H:'H', X:'X', Y:'Y', Z:'Z', S:'S', SDG:'S†', T:'T', TDG:'T†',
            RX:'Rx', RY:'Ry', RZ:'Rz', P:'P', CX:'CX', CZ:'CZ', CY:'CY',
            CH:'CH', SWAP:'SWAP', CCX:'CCX', MEASURE:'M'
        }[gate] || gate);

        const generateQasm = () => {
            const lines = ['OPENQASM 2.0;', 'include "qelib1.inc";', `qreg q[${qubits}];`, `creg c[${qubits}];`, ''];
            const sorted = [...operations].sort((a, b) => a.time - b.time);
            sorted.forEach((op) => {
                const qs = op.qubits;
                switch (op.type) {
                    case 'H': case 'X': case 'Y': case 'Z': case 'S': case 'T':
                    case 'SDG': case 'TDG': case 'SX': case 'SXDG':
                        lines.push(`${op.type.toLowerCase()} q[${qs[0]}];`);
                        break;
                    case 'ID': lines.push(`id q[${qs[0]}];`); break;
                    case 'RX': lines.push(`rx(${op.params?.theta || 0}) q[${qs[0]}];`); break;
                    case 'RY': lines.push(`ry(${op.params?.theta || 0}) q[${qs[0]}];`); break;
                    case 'RZ': lines.push(`rz(${op.params?.theta || 0}) q[${qs[0]}];`); break;
                    case 'P': lines.push(`p(${op.params?.lambda || 0}) q[${qs[0]}];`); break;
                    case 'CX': lines.push(`cx q[${qs[0]}],q[${qs[1]}];`); break;
                    case 'CZ': lines.push(`cz q[${qs[0]}],q[${qs[1]}];`); break;
                    case 'CY': lines.push(`cy q[${qs[0]}],q[${qs[1]}];`); break;
                    case 'CH': lines.push(`ch q[${qs[0]}],q[${qs[1]}];`); break;
                    case 'SWAP': lines.push(`swap q[${qs[0]}],q[${qs[1]}];`); break;
                    case 'CCX': lines.push(`ccx q[${qs[0]}],q[${qs[1]}],q[${qs[2]}];`); break;
                    case 'MEASURE': lines.push(`measure q[${qs[0]}] -> c[${qs[0]}];`); break;
                }
            });
            return lines.join('\n');
        };

        const render = () => {
            if (!grid) { return; }
            qubits = Math.max(1, Math.min(8, parseInt(qubitInput.value, 10) || 2));
            const timeCount = Math.max(8, ...operations.map((op) => op.time + 2));
            let html = '<table class="qs-circuit-grid"><thead><tr><th></th>';
            for (let t = 0; t < timeCount; t++) html += `<th>${t}</th>`;
            html += '</tr></thead><tbody>';
            for (let q = 0; q < qubits; q++) {
                html += `<tr><th>q${q}</th>`;
                for (let t = 0; t < timeCount; t++) {
                    const op = operations.find((item) => item.time === t && item.qubits.includes(q));
                    html += `<td data-qubit="${q}" data-time="${t}" class="${op ? 'qs-filled' : 'qs-empty'}" title="${op ? getLabel(op.type) + ' (click to remove)' : 'Place gate'}">${op ? getLabel(op.type) : ''}</td>`;
                }
                html += '</tr>';
            }
            html += '</tbody></table>';
            grid.innerHTML = html;
            qasmInput.value = generateQasm();
            operationsInput.value = JSON.stringify(operations);
        };

        gateButtons.forEach((button) => {
            button.addEventListener('click', () => {
                selectedGate = button.dataset.gate;
                selectedQubits = [];
                gateButtons.forEach((item) => item.classList.remove('active'));
                button.classList.add('active');
            });
        });

        grid?.addEventListener('click', (event) => {
            const cell = event.target.closest('[data-qubit]');
            if (!cell) { return; }
            const q = parseInt(cell.dataset.qubit, 10);
            const t = parseInt(cell.dataset.time, 10);
            const existing = operations.find((item) => item.time === t && item.qubits.includes(q));
            if (existing) {
                operations = operations.filter((item) => item.id !== existing.id);
                render();
                return;
            }
            if (!selectedGate) { return; }
            const counts = {
                CX:2, CZ:2, CY:2, CH:2, SWAP:2, CRX:2, CRY:2, CRZ:2, CP:2, CCX:3, CSWAP:3
            };
            const required = counts[selectedGate] || 1;
            if (operations.some((item) => item.time === t && item.qubits.includes(q))) { return; }
            if (required > 1) {
                if (selectedQubits.length === 0) {
                    selectedQubits = [q];
                } else if (!selectedQubits.includes(q)) {
                    selectedQubits.push(q);
                }
                if (selectedQubits.length === required) {
                    operations.push({id:String(Date.now()), type:selectedGate, qubits:[...selectedQubits], time:t, params:{}});
                    selectedQubits = [];
                }
            } else {
                operations.push({id:String(Date.now()), type:selectedGate, qubits:[q], time:t, params:{}});
            }
            render();
        });

        qubitInput?.addEventListener('change', render);
        form?.addEventListener('submit', () => {
            if (qubitInput) { qubitInput.value = qubits; }
            if (hiddenQubits) { hiddenQubits.value = qubits; }
            qasmInput.value = generateQasm();
            operationsInput.value = JSON.stringify(operations);
        });
        render();
    };

    const init = () => {
        initFullscreen();
        initAssignmentBuilder();
    };

    return {init};
});
