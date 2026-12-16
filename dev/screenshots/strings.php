<?php
// Writes the dashboard and learner strings of the plugin as JSON, the way strings::monitor() and strings::student() do.
define('MOODLE_INTERNAL', 1);
$string = [];
require($argv[1] . '/lang/en/local_examheartbeat.php');
$pick = function (array $prefixes) use ($string) {
    $out = [];
    foreach ($string as $k => $v) {
        foreach ($prefixes as $p) {
            if (strpos($k, $p) === 0) {
                $out[$k] = $v;
                break;
            }
        }
    }
    return $out;
};
echo json_encode([
    'all' => $string,
    'monitor' => $pick(['js_', 'alert_', 'alerthelp_', 'event_', 'status_', 'cat_', 'notestatus_', 'opt_', 'cfg_', 'sev_']),
    'student' => $pick(['stu_']),
]);
