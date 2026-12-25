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
 * Site settings: defaults for every quiz, retention and the lab network list.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

// Moodle can read this file a second time into the same tree, for example when an error page is drawn after
// the tree was half built. Adding the same page twice makes the navigation warn, so add each page only once.
if ($hassiteconfig && !$ADMIN->locate('local_examheartbeat')) {
    $settings = new admin_settingpage('local_examheartbeat', get_string('pluginname', 'local_examheartbeat'));
    $ADMIN->add('localplugins', $settings);
    if (!$ADMIN->locate('local_examheartbeat_ops')) {
        $ADMIN->add('localplugins', new admin_externalpage(
            'local_examheartbeat_ops',
            get_string('opscenter', 'local_examheartbeat'),
            new moodle_url('/local/examheartbeat/index.php')
        ));
    }

    if ($ADMIN->fulltree) {
        $settings->add(new admin_setting_heading(
            'local_examheartbeat/general',
            get_string('set_general', 'local_examheartbeat'),
            ''
        ));
        $settings->add(new admin_setting_configtext(
            'local_examheartbeat/labnetworks',
            get_string('set_labnetworks', 'local_examheartbeat'),
            get_string('set_labnetworks_desc', 'local_examheartbeat'),
            '',
            PARAM_RAW
        ));
        $settings->add(new admin_setting_configtext(
            'local_examheartbeat/shotretention',
            get_string('set_shotretention', 'local_examheartbeat'),
            get_string('set_shotretention_desc', 'local_examheartbeat'),
            90,
            PARAM_INT
        ));
        $settings->add(new admin_setting_configtext(
            'local_examheartbeat/dataretention',
            get_string('set_dataretention', 'local_examheartbeat'),
            get_string('set_dataretention_desc', 'local_examheartbeat'),
            365,
            PARAM_INT
        ));
        $settings->add(new admin_setting_configtext(
            'local_examheartbeat/noteretention',
            get_string('set_noteretention', 'local_examheartbeat'),
            get_string('set_noteretention_desc', 'local_examheartbeat'),
            365,
            PARAM_INT
        ));
        $settings->add(new admin_setting_configtextarea(
            'local_examheartbeat/iceservers',
            get_string('set_iceservers', 'local_examheartbeat'),
            get_string('set_iceservers_desc', 'local_examheartbeat'),
            'stun:stun.l.google.com:19302',
            PARAM_RAW
        ));
        $settings->add(new admin_setting_pickroles(
            'local_examheartbeat/overrideroles',
            get_string('set_overrideroles', 'local_examheartbeat'),
            get_string('set_overrideroles_desc', 'local_examheartbeat'),
            []
        ));

        $settings->add(new admin_setting_heading(
            'local_examheartbeat/defaults',
            get_string('set_defaults', 'local_examheartbeat'),
            get_string('set_defaults_desc', 'local_examheartbeat')
        ));
        $choices = [
            'ipmode' => [0 => 'off', 1 => 'anychange', 2 => 'subnetchange'],
            'screenmode' => [0 => 'off', 1 => 'optional', 2 => 'required', 3 => 'enforced'],
            'cameramode' => [0 => 'off', 1 => 'optional', 2 => 'required'],
            'liveview' => [0 => 'off', 1 => 'on'],
            'screenshots' => [0 => 'off', 1 => 'on'],
            'enabled' => [0 => 'off', 1 => 'on'],
            'notifyteachers' => [0 => 'off', 1 => 'on'],
            'sebcheck' => [0 => 'off', 1 => 'on'],
        ];
        foreach (\local_examheartbeat\local\config_manager::DEFAULTS as $key => $default) {
            $name = 'local_examheartbeat/def_' . $key;
            $title = get_string('cfg_' . $key, 'local_examheartbeat');
            $desc = get_string('cfg_' . $key . '_desc', 'local_examheartbeat');
            if (isset($choices[$key])) {
                $options = [];
                foreach ($choices[$key] as $value => $label) {
                    $options[$value] = get_string('opt_' . $label, 'local_examheartbeat');
                }
                $settings->add(new admin_setting_configselect($name, $title, $desc, $default, $options));
            } else {
                $settings->add(new admin_setting_configtext($name, $title, $desc, $default, PARAM_INT));
            }
        }
    }
}
