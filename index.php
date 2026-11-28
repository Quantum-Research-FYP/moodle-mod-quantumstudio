<?php
// Lists all Quantum Studio activities in a course.
require('../../config.php');

$id = required_param('id', PARAM_INT); // Course id.
$course = get_course($id);
require_course_login($course);

$PAGE->set_url('/mod/quantumstudio/index.php', ['id' => $id]);
$PAGE->set_title(get_string('modulenameplural', 'mod_quantumstudio'));
$PAGE->set_heading(format_string($course->fullname));

echo $OUTPUT->header();
$instances = get_all_instances_in_course('quantumstudio', $course);
if (!$instances) {
    notice(get_string('thereareno', 'moodle', get_string('modulenameplural', 'mod_quantumstudio')),
        new moodle_url('/course/view.php', ['id' => $course->id]));
} else {
    echo html_writer::start_tag('ul');
    foreach ($instances as $qs) {
        $url = new moodle_url('/mod/quantumstudio/view.php', ['id' => $qs->coursemodule]);
        echo html_writer::tag('li', html_writer::link($url, format_string($qs->name)));
    }
    echo html_writer::end_tag('ul');
}
echo $OUTPUT->footer();
