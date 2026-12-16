<?php
// Minimal Moodle stand-ins to run the new rendering code outside Moodle.
namespace {
define('MOODLE_INTERNAL', 1);
define('DAYSECS', 86400);
$string = [];
require($argv[1] . '/lang/en/local_examheartbeat.php');
$GLOBALS['S'] = $string;
function get_string($k, $c = '', $a = null) {
    $quiz = ['statefinished' => 'Finished', 'stateinprogress' => 'In progress', 'stateoverdue' => 'Overdue', 'stateabandoned' => 'Never submitted'];
    $s = $c === 'quiz' ? ($quiz[$k] ?? $k) : ($GLOBALS['S'][$k] ?? ($c === 'core_langconfig' ? '%Y-%m-%d %H:%M:%S' : "[[{$k}]]"));
    if (is_object($a)) {
        foreach ((array) $a as $n => $v) {
            $s = str_replace('{$a->' . $n . '}', (string) $v, $s);
        }
    } else if ($a !== null) {
        $s = str_replace('{$a}', (string) $a, $s);
    }
    return $s;
}
class sm { public function string_exists($k, $c) { return $c === 'quiz' ? true : isset($GLOBALS['S'][$k]); } }
function get_string_manager() { return new sm(); }
function s($t) { return htmlspecialchars((string) $t); }
function userdate($t, $f = '', $tz = 99, $fix = true) { $d = new DateTime('@' . $t); $d->setTimezone(new DateTimeZone('Europe/Zurich'));
    return $f === '%H:%M:%S' ? $d->format('H:i:s') : $d->format('j F Y, H:i:s'); }
function format_time($s) { return $s >= 60 ? floor($s / 60) . ' mins' . ($s % 60 ? ' ' . ($s % 60) . ' secs' : '') : $s . ' secs'; }
function format_float($f, $d) { return number_format($f, $d); }
function get_config($p, $k) { return '90'; }
class html_writer {
    public static function tag($t, $c, $a = []) { return '<' . $t . self::attrs($a) . '>' . $c . '</' . $t . '>'; }
    public static function empty_tag($t, $a = []) { return '<' . $t . self::attrs($a) . '>'; }
    public static function div($c, $cl = '', $a = []) { return self::tag('div', $c, $a + ['class' => $cl]); }
    public static function link($u, $t, $a = []) { return self::tag('a', $t, $a + ['href' => (string) $u]); }
    public static function span($c, $cl = '') { return self::tag('span', $c, ['class' => $cl]); }
    private static function attrs($a) { $o = ''; foreach ($a as $k => $v) { $o .= ' ' . $k . '="' . s($v) . '"'; } return $o; }
}
}
namespace local_examheartbeat\local {
}
