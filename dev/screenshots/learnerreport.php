<?php
namespace local_examheartbeat\local {
require_once(__DIR__ . '/stub.php');
require($GLOBALS['argv'][1] . '/classes/local/learner_report_format.php');
class screenshots { public static function file($c, $i) { return null; } }
$d = [
    'generated' => 1796700000,
    'quiz' => ['id' => 1, 'name' => 'Anatomy final', 'timelimit' => 3600],
    'learner' => ['userid' => 5, 'name' => 'Ana Muster'],
    'attempt' => ['id' => 9, 'number' => 1, 'state' => 'finished', 'started' => 1796690000, 'finished' => 1796693000,
        'used' => 3000, 'grade' => '7.50 / 10.00', 'answered' => 18, 'total' => 20, 'lastbeat' => 1796693000, 'beats' => 200],
    'integrity' => ['risk' => 12, 'tabswitches' => 2, 'focuslosses' => 3, 'hiddensecs' => 40, 'copies' => 1, 'pastes' => 0,
        'fsexits' => 0, 'reloads' => 1, 'offlines' => 0, 'ipchanges' => 0, 'helpcount' => 0],
    'device' => ['browser' => 'Chrome 140', 'useragent' => 'Mozilla/5.0', 'platform' => 'Windows', 'form' => 'desktop', 'seb' => false,
        'sebver' => '', 'byod' => 1, 'firstip' => '10.0.0.1', 'lastip' => '10.0.0.1', 'battery' => 80, 'minbattery' => 60,
        'nettype' => '4g', 'latency' => 120, 'peaklatency' => 900, 'stalls' => 0, 'restarts' => 0, 'screen' => 2, 'camera' => 0],
    'alerts' => [['type' => 'tabswitch', 'severity' => 2, 'status' => 2, 'count' => 2, 'note' => 'ok', 'by' => 'Prof', 'created' => 1796691000]],
    'incidents' => [['occurred' => 1796691500, 'category' => 'technical', 'severity' => 1, 'status' => 3, 'showstopper' => false,
        'summary' => 'Wifi', 'detail' => 'dropped', 'resolution' => 'moved seat', 'author' => 'Prof']],
    'interventions' => [['time' => 1796691600, 'type' => 'message_sent', 'detail' => 'Stay', 'actor' => 'Prof']],
    'events' => [['time' => 1796690000, 'type' => 'started', 'severity' => 1, 'detail' => '', 'actor' => ''],
        ['time' => 1796690100, 'type' => 'unknown_thing', 'severity' => 3, 'detail' => '<b>x</b>', 'actor' => '']],
    'shots' => [['id' => 1, 'time' => 1796690200, 'reason' => 'periodic', 'url' => 'http://x/1.jpg']],
    'shotcount' => 1,
];
$d['shots'] = [];
for ($i = 1; $i <= 8; $i++) {
    $d['shots'][] = ['id' => $i, 'time' => 1796699000 + $i * 30, 'reason' => $i == 5 ? 'requested' : 'periodic', 'url' => "http://x/$i.jpg"];
}
$d['shotcount'] = 84;
$d['generated'] = 1796643000;
$d['learner']['name'] = 'Daniel Kim';
$delta = 1796632560 - $d['attempt']['started'];
$shift = function (&$a) use (&$shift, $delta) {
    foreach ($a as $k => &$v) {
        if (is_array($v)) { $shift($v); } else if (in_array($k, ['time', 'created', 'occurred', 'started', 'finished', 'lastbeat'], true) && $v) { $v += $delta; }
    }
};
$shift($d);
$d['generated'] = 1796643000;
echo learner_report_format::html($d, ['canscreens' => true, 'galleryurl' => '#']);
}
