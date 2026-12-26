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

/**
 * Restore of the monitoring settings of a quiz.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_examheartbeat\local\config_manager;

/**
 * Gives a restored or duplicated quiz the settings of the original.
 *
 * Backup files can be edited, so the values go through the same checks as the settings form: numbers stay in their range,
 * settings for administrators are only taken over when an administrator restores, and nothing without the right to configure.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_local_examheartbeat_plugin extends restore_local_plugin {
    /** @var array Settings in the backup, kept until the new quiz exists. */
    private array $settings = [];

    /**
     * Paths of the activity data.
     *
     * @return restore_path_element[]
     */
    protected function define_module_plugin_structure() {
        return [new restore_path_element('examheartbeat_settings', $this->get_pathfor('/settings'))];
    }

    /**
     * Reads the settings.
     *
     * @param array|stdClass $data Settings from the backup.
     */
    public function process_examheartbeat_settings($data) {
        $settings = json_decode((string) (((array) $data)['config'] ?? ''), true);
        $this->settings = is_array($settings) ? array_filter($settings, 'is_numeric') : [];
    }

    /**
     * Saves the settings. The quiz itself is restored after the data of plugins.
     */
    public function after_restore_module() {
        if (!$this->settings || $this->task->get_modulename() !== 'quiz') {
            return;
        }
        $userid = (int) $this->task->get_userid();
        $context = context::instance_by_id((int) $this->task->get_contextid());
        // Without this right, a restored quiz has the defaults of the site.
        if (has_capability('local/examheartbeat:configure', $context, $userid)) {
            $all = has_capability('moodle/site:config', context_system::instance(), $userid);
            config_manager::save((int) $this->task->get_activityid(), $this->settings, $all);
        }
    }
}
