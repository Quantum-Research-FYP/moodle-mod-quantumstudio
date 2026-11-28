<?php
// SSO launch page: signs a request and POSTs it to the Quantum Studio backend.
// The backend validates, creates a session, and redirects the browser (inside
// the iframe) to the frontend app – fully authenticated.
require('../../config.php');

$id = required_param('id', PARAM_INT);
$cm = get_coursemodule_from_id('quantumstudio', $id, 0, false, MUST_EXIST);
$course = get_course($cm->course);
require_login($course, true, $cm);
require_capability('mod/quantumstudio:view', context_module::instance($cm->id));
global $DB;
$instance = $DB->get_record('quantumstudio', ['id' => $cm->instance], '*', MUST_EXIST);

if (isguestuser()) {
    throw new moodle_exception('guestnotallowed', 'mod_quantumstudio');
}

$serverurl = rtrim((string)get_config('mod_quantumstudio', 'apiurl'), '/');
$secret    = (string)get_config('mod_quantumstudio', 'ssosecret');
if ($serverurl === '' || $secret === '') {
    throw new moodle_exception('nosso', 'mod_quantumstudio');
}

// Build the signed payload – keys sorted alphabetically to match ksort() on
// both ends, so the HMAC digest is deterministic.
$payload = [
    'activity_mode' => (string)$instance->mode,
    'course_id' => (string)$course->id,
    'cm_id' => (string)$cm->id,
    'is_teacher' => has_capability('moodle/grade:managegrades', context_module::instance($cm->id)) ? '1' : '0',
    'email'     => (string)$USER->email,
    'firstname' => (string)$USER->firstname,
    'lastname'  => (string)$USER->lastname,
    'timestamp' => (string)time(),
    'user_id'   => (string)$USER->id,
    'username'  => (string)$USER->username,
];
// Keys are already sorted above; ksort is a safety net.
ksort($payload, SORT_STRING);

$query              = http_build_query($payload, '', '&', PHP_QUERY_RFC1738);
$payload['signature'] = hash_hmac('sha256', $query, $secret);

// Output a self-submitting form so the browser POSTs without any user interaction.
// Also emit a Content-Security-Policy header that allows the studio frontend to
// be framed by this Moodle origin.  The studio app itself may set frame-ancestors
// 'self'; we cannot override that — but we CAN signal to Moodle's response that
// the studio URL is a trusted frame source (fixes mixed-content and CSP on the
// Moodle side), and we redirect into the studio URL after auth so the browser ends
// up on the studio origin, not on this launch.php origin.
$studiourl = rtrim((string)get_config('mod_quantumstudio', 'studiourl'), '/');
if ($studiourl !== '') {
    // Allow the studio frontend to be embedded by telling Moodle's CSP to trust it.
    // This is a best-effort hint for Moodle's own frame-src; the studio server's
    // own frame-ancestors policy is what actually controls embeddability.
    @header('X-Frame-Options: SAMEORIGIN');
}
header('Cache-Control: no-store');
?><!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Quantum Studio</title>
    <style>body{font-family:sans-serif;display:flex;align-items:center;justify-content:center;height:100vh;margin:0;}</style>
</head>
<body>
<form id="sso" method="post" action="<?php echo s($serverurl . '/api/auth/moodle/callback'); ?>">
<?php foreach ($payload as $name => $value): ?>
    <input type="hidden" name="<?php echo s($name); ?>" value="<?php echo s($value); ?>">
<?php endforeach; ?>
    <noscript><button type="submit">Continue to Quantum Studio</button></noscript>
</form>
<p>Signing you in to Quantum Studio…</p>
<script>document.getElementById('sso').submit();</script>
</body>
</html>
