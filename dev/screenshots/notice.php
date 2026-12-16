<?php
namespace local_examheartbeat\local {
require_once(__DIR__ . '/stub.php');
require($GLOBALS['argv'][1] . '/classes/local/notice.php');
$html = notice::html(['screenmode' => 2, 'shotinterval' => 30, 'liveview' => 1, 'cameramode' => 0], 90);
echo $html . '<script>' . notice::placement_js() . '</script>';
}
