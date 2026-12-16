<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Admin settings for local_contentapi.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $settings = new admin_settingpage('local_contentapi', get_string('pluginname', 'local_contentapi'));
    $ADMIN->add('localplugins', $settings);

    if ($ADMIN->fulltree) {
        $name = 'local_contentapi/writablecourses';
        $title = get_string('writablecourses', 'local_contentapi');
        $description = get_string('writablecourses_desc', 'local_contentapi');
        $settings->add(new admin_setting_configtext($name, $title, $description, '', PARAM_RAW));
        $name = 'local_contentapi/retentiondays';
        $title = get_string('retentiondays', 'local_contentapi');
        $description = get_string('retentiondays_desc', 'local_contentapi');
        $settings->add(new admin_setting_configtext($name, $title, $description, 90, PARAM_INT));
        $name = 'local_contentapi/maxbatch';
        $title = get_string('maxbatch', 'local_contentapi');
        $description = get_string('maxbatch_desc', 'local_contentapi');
        $settings->add(new admin_setting_configtext($name, $title, $description, 50, PARAM_INT));
        $name = 'local_contentapi/maxtextbytes';
        $title = get_string('maxtextbytes', 'local_contentapi');
        $description = get_string('maxtextbytes_desc', 'local_contentapi');
        $settings->add(new admin_setting_configtext($name, $title, $description, 1048576, PARAM_INT));
        $name = 'local_contentapi/requireexpectedhash';
        $title = get_string('requireexpectedhash', 'local_contentapi');
        $description = get_string('requireexpectedhash_desc', 'local_contentapi');
        $settings->add(new admin_setting_configcheckbox($name, $title, $description, 1));
        $name = 'local_contentapi/maskpatterns';
        $title = get_string('maskpatterns', 'local_contentapi');
        $description = get_string('maskpatterns_desc', 'local_contentapi');
        $settings->add(new \local_contentapi\admin\setting_regexlines($name, $title, $description, ''));
        $name = 'local_contentapi/redactions';
        $title = get_string('redactions', 'local_contentapi');
        $description = get_string('redactions_desc', 'local_contentapi');
        $settings->add(new \local_contentapi\admin\setting_json($name, $title, $description, '{}'));
    }
}
