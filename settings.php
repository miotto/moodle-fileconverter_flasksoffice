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
 * Settings for plugin 'fileconverter_flasksoffice'
 *
 * @package    fileconverter_flasksoffice
 * @copyright  2020 Mirko Otto
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    // Document server URL.
    $settings->add(new admin_setting_configtext(
        'fileconverter_flasksoffice/flasksofficeurl',
        get_string('settings:flasksofficeurl', 'fileconverter_flasksoffice'),
        get_string('settings:flasksofficeurl_help', 'fileconverter_flasksoffice'),
        '',
        PARAM_URL
    ));

    // Conversion timeout in seconds.
    $settings->add(new admin_setting_configtext(
        'fileconverter_flasksoffice/timeout',
        get_string('settings:timeout', 'fileconverter_flasksoffice'),
        get_string('settings:timeout_help', 'fileconverter_flasksoffice'),
        60,
        PARAM_INT
    ));

    // Optional Bearer API key for authentication against the Flask server.
    $settings->add(new admin_setting_configpasswordunmask(
        'fileconverter_flasksoffice/apikey',
        get_string('settings:apikey', 'fileconverter_flasksoffice'),
        get_string('settings:apikey_help', 'fileconverter_flasksoffice'),
        ''
    ));

    // Link to test conversion page.
    $url = new moodle_url('/files/converter/flasksoffice/test.php');
    $link = html_writer::link($url, get_string('test_converter', 'fileconverter_flasksoffice'));
    $settings->add(new admin_setting_heading(
        'fileconverter_flasksoffice/test_converter',
        '',
        $link
    ));
}
