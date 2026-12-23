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
 * Library callbacks of Exam Heartbeat.
 *
 * @package    local_examheartbeat
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Adds the dashboard to the settings of a quiz.
 *
 * @param settings_navigation $settingsnav The navigation.
 * @param context $context Page context.
 */
function local_examheartbeat_extend_settings_navigation(settings_navigation $settingsnav, context $context): void {
    global $PAGE;
    if (!$PAGE->cm || $PAGE->cm->modname !== 'quiz' || !has_capability('local/examheartbeat:view', $context)) {
        return;
    }
    $node = $settingsnav->find('modulesettings', navigation_node::TYPE_SETTING);
    $parent = $node ?: $settingsnav;
    $parent->add(
        get_string('openmonitor', 'local_examheartbeat'),
        new moodle_url('/local/examheartbeat/monitor.php', ['cmid' => $PAGE->cm->id]),
        navigation_node::TYPE_SETTING,
        null,
        'local_examheartbeat_monitor',
        new pix_icon('i/report', '')
    );
    // A tab of its own rather than an entry hidden in the more menu, where Moodle allows it.
    $item = $parent->find('local_examheartbeat_monitor', navigation_node::TYPE_SETTING);
    if ($item) {
        $item->set_force_into_more_menu(false);
        $item->set_show_in_secondary_navigation(true);
    }
}

/**
 * Adds the operations center to the course menu.
 *
 * @param navigation_node $parentnode The course navigation.
 * @param stdClass $course The course.
 * @param context_course $context The course context.
 */
function local_examheartbeat_extend_navigation_course(
    navigation_node $parentnode,
    stdClass $course,
    context_course $context
): void {
    if (!has_capability('local/examheartbeat:view', $context)) {
        return;
    }
    $node = $parentnode->add(
        get_string('opscenter', 'local_examheartbeat'),
        new moodle_url('/local/examheartbeat/index.php'),
        navigation_node::TYPE_SETTING,
        null,
        'local_examheartbeat_ops',
        new pix_icon('i/report', '')
    );
    $node->set_force_into_more_menu(true);
}

/**
 * Serves screenshots.
 *
 * @param stdClass $course Course.
 * @param stdClass $cm Course module.
 * @param context $context Context.
 * @param string $filearea File area.
 * @param array $args Remaining path.
 * @param bool $forcedownload Whether to force a download.
 * @param array $options Options.
 * @return bool False when the file cannot be served.
 */
function local_examheartbeat_pluginfile(
    $course,
    $cm,
    $context,
    string $filearea,
    array $args,
    bool $forcedownload,
    array $options = []
): bool {
    global $DB;
    if ($context->contextlevel !== CONTEXT_MODULE || $filearea !== 'screenshot') {
        return false;
    }
    require_login($course, false, $cm);
    require_capability('local/examheartbeat:viewscreens', $context);
    $itemid = (int) array_shift($args);
    $filename = array_pop($args);
    $shot = $DB->get_record('local_examheartbeat_shot', ['id' => $itemid, 'cmid' => $cm->id]);
    if (!$shot) {
        return false;
    }
    $allowed = \local_examheartbeat\local\access::allowed_userids($cm, $context);
    if ($allowed !== null && !in_array((int) $shot->userid, $allowed, true)) {
        return false;
    }
    $file = get_file_storage()->get_file($context->id, 'local_examheartbeat', 'screenshot', $itemid, '/', $filename);
    if (!$file) {
        return false;
    }
    send_stored_file($file, 0, 0, $forcedownload, ['cacheability' => 'private'] + $options);
    return true;
}

/**
 * Adds the teacher's Exam Heartbeat options to the quiz settings form.
 *
 * Monitoring is on by default. How often browsers report, the screenshot interval and the alert thresholds stay with the
 * site administrator, because they cost server time.
 *
 * @param moodleform_mod $formwrapper The form wrapper.
 * @param MoodleQuickForm $mform The form.
 */
function local_examheartbeat_coursemodule_standard_elements($formwrapper, $mform): void {
    $current = $formwrapper->get_current();
    if (
        empty($current->modulename) || $current->modulename !== 'quiz'
            || !has_capability('local/examheartbeat:configure', $formwrapper->get_context())
    ) {
        return;
    }
    $cfg = !empty($current->instance)
        ? \local_examheartbeat\local\config_manager::get((int) $current->instance)
        : \local_examheartbeat\local\config_manager::site_defaults();
    $choices = [
        'screenmode' => ['off', 'optional', 'required', 'enforced'],
        'cameramode' => ['off', 'optional', 'required'],
        'ipmode' => ['off', 'anychange', 'subnetchange'],
    ];
    $mform->addElement('header', 'ehb_header', get_string('qs_header', 'local_examheartbeat'));
    foreach (\local_examheartbeat\local\config_manager::TEACHER as $key) {
        $name = 'ehb_' . $key;
        $label = get_string('cfg_' . $key, 'local_examheartbeat');
        if (isset($choices[$key])) {
            $options = [];
            foreach ($choices[$key] as $value => $word) {
                $options[$value] = get_string('opt_' . $word, 'local_examheartbeat');
            }
            $mform->addElement('select', $name, $label, $options);
        } else {
            $mform->addElement('advcheckbox', $name, $label);
        }
        $mform->setType($name, PARAM_INT);
        $mform->setDefault($name, (int) $cfg[$key]);
        $mform->addHelpButton($name, 'cfg_' . $key, 'local_examheartbeat');
        if ($key !== 'enabled') {
            $mform->hideIf($name, 'ehb_enabled', 'notchecked');
        }
    }
    $mform->addElement('static', 'ehb_admin', '', get_string('qs_admin', 'local_examheartbeat'));
}

/**
 * Saves the teacher's Exam Heartbeat options from the quiz settings form.
 *
 * @param stdClass $data Form data.
 * @param stdClass $course Course.
 * @return stdClass
 */
function local_examheartbeat_coursemodule_edit_post_actions($data, $course) {
    if (empty($data->modulename) || $data->modulename !== 'quiz' || empty($data->instance) || !isset($data->ehb_enabled)) {
        return $data;
    }
    $values = [];
    foreach (\local_examheartbeat\local\config_manager::TEACHER as $key) {
        if (isset($data->{'ehb_' . $key})) {
            $values[$key] = (int) $data->{'ehb_' . $key};
        }
    }
    \local_examheartbeat\local\config_manager::save((int) $data->instance, $values);
    return $data;
}
