<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_examheartbeat\local;

/**
 * Language strings handed to the browser, so the AMD code needs no extra requests.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class strings {
    /**
     * Strings used on the learner's quiz page.
     *
     * @return string[]
     */
    public static function student(): array {
        return self::by_prefix('stu_');
    }

    /**
     * Strings used by the proctor dashboard.
     *
     * @return string[]
     */
    public static function monitor(): array {
        return self::by_prefix('js_', 'alert_', 'alerthelp_', 'event_', 'status_', 'cat_', 'notestatus_', 'opt_', 'cfg_', 'sev_');
    }

    /**
     * Collects the strings of this plugin whose key starts with one of the prefixes.
     *
     * @param string ...$prefixes Key prefixes.
     * @return string[] Text keyed by the key.
     */
    private static function by_prefix(string ...$prefixes): array {
        $all = get_string_manager()->load_component_strings('local_examheartbeat', current_language());
        $out = [];
        foreach ($all as $key => $text) {
            foreach ($prefixes as $prefix) {
                if (strpos($key, $prefix) === 0) {
                    $out[$key] = $text;
                    break;
                }
            }
        }
        return $out;
    }
}
