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
 * Backup of the monitoring settings of a quiz.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Adds the settings of a quiz to its backup.
 *
 * What was recorded in attempts stays out: it names learners and belongs to the exam that took place.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_local_examheartbeat_plugin extends backup_local_plugin {
    /**
     * Activity: the settings, if it is a quiz.
     *
     * @return backup_plugin_element
     */
    protected function define_module_plugin_structure() {
        $plugin = $this->get_plugin_element();
        // The table is found by the id of the quiz, which another kind of activity can have as well.
        if ($this->task->get_modulename() !== 'quiz') {
            return $plugin;
        }
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $settings = new backup_nested_element('settings', ['id'], ['config']);
        $plugin->add_child($wrapper);
        $wrapper->add_child($settings);
        $settings->set_source_sql(
            'SELECT id, config FROM {local_examheartbeat_config} WHERE quizid = ? AND config IS NOT NULL',
            [backup::VAR_ACTIVITYID]
        );
        return $plugin;
    }
}
