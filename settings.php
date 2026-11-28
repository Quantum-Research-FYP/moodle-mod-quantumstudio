<?php
// Site administration settings: Site admin > Plugins > Activity modules > Quantum Studio.
defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    $settings->add(new admin_setting_configtext('mod_quantumstudio/studiourl',
        get_string('studiourl', 'mod_quantumstudio'),
        get_string('studiourl_desc', 'mod_quantumstudio'),
        'https://quantumstudio.space/', PARAM_URL));

    $settings->add(new admin_setting_configtext('mod_quantumstudio/apiurl',
        get_string('apiurl', 'mod_quantumstudio'),
        get_string('apiurl_desc', 'mod_quantumstudio'),
        'https://quantum-studio-2.onrender.com', PARAM_URL));

    $settings->add(new admin_setting_configpasswordunmask('mod_quantumstudio/apikey',
        get_string('apikey', 'mod_quantumstudio'),
        get_string('apikey_desc', 'mod_quantumstudio'),
        ''));
    $settings->add(new admin_setting_configpasswordunmask('mod_quantumstudio/ssosecret',
        get_string('ssosecret', 'mod_quantumstudio'),
        get_string('ssosecret_desc', 'mod_quantumstudio'),
        ''));
}
