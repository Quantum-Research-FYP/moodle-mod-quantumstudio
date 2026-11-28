# Adding Moodle support to your Quantum Studio web app

The plugin embeds your studio in an iframe (`?embedded=1&source=moodle`) and
exchanges messages with it. Add this small helper to YOUR studio's front-end.
It only activates when the app runs inside Moodle.

```js
// moodle-bridge.js  (add to your studio app)
const MOODLE_ORIGIN = 'https://YOUR-MOODLE-SITE.com';   // <-- set this!
const inMoodle = new URLSearchParams(location.search).get('source') === 'moodle';
const pending = new Map();
let counter = 0;

window.addEventListener('message', (e) => {
  if (e.origin !== MOODLE_ORIGIN || !e.data || e.data.source !== 'moodle') return;
  const p = pending.get(e.data.requestId);
  if (!p) return;
  pending.delete(e.data.requestId);
  e.data.ok ? p.resolve(e.data.data) : p.reject(new Error(e.data.error));
});

function moodleRequest(type, payload = {}) {
  return new Promise((resolve, reject) => {
    const requestId = ++counter;
    pending.set(requestId, { resolve, reject });
    window.parent.postMessage({ source: 'quantumstudio', type, requestId, ...payload }, MOODLE_ORIGIN);
  });
}

export const moodle = {
  enabled: inMoodle,
  ready:    ()                => moodleRequest('ready'),                    // -> {cmid, user}
  save:     (name, circuit)   => moodleRequest('save', { name, circuit }),  // -> {id}
  load:     (name = '')       => moodleRequest('load', { name }),           // -> {name, circuit} | null
  simulate: (circuit, shots)  => moodleRequest('simulate', { circuit, shots }), // -> your backend's JSON
};
```

Usage:

```js
if (moodle.enabled) {
  const { user } = await moodle.ready();
  const saved = await moodle.load();          // restore last circuit
  if (saved) loadCircuit(saved.circuit);
  saveButton.onclick = () => moodle.save('My circuit', getCircuit());
}
```

## Required on your studio server
Allow Moodle to embed the page. Send this HTTP header on the studio pages:

    Content-Security-Policy: frame-ancestors 'self' https://YOUR-MOODLE-SITE.com

and remove any `X-Frame-Options: DENY/SAMEORIGIN` header.
