<?php
namespace mod_quantumstudio\privacy;

use core_privacy\local\metadata\collection;

/**
 * Privacy provider (starter).
 * TODO before production: also implement the request\plugin\provider interface
 * (export and delete user data) so GDPR export/delete requests cover saved circuits.
 */
class provider implements \core_privacy\local\metadata\provider {
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('quantumstudio_circuits', [
            'userid' => 'privacy:metadata:circuits:userid',
            'name' => 'privacy:metadata:circuits:name',
            'circuitjson' => 'privacy:metadata:circuits:circuitjson',
            'timemodified' => 'privacy:metadata:circuits:timemodified',
        ], 'privacy:metadata:circuits');
        $collection->add_database_table('quantumstudio_submissions', [
            'userid' => 'privacy:metadata:submissions:userid',
            'circuitjson' => 'privacy:metadata:submissions:circuitjson',
            'timestart' => 'privacy:metadata:submissions:timemodified',
            'timefinish' => 'privacy:metadata:submissions:timemodified',
            'rawgrade' => 'privacy:metadata:submissions:rawgrade',
            'feedback' => 'privacy:metadata:submissions:feedback',
            'timemodified' => 'privacy:metadata:submissions:timemodified',
        ], 'privacy:metadata:submissions');
        return $collection;
    }
}
