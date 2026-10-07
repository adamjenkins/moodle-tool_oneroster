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

namespace tool_oneroster\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Upload form for a OneRoster package (step 1: check).
 *
 * @package    tool_oneroster
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class upload_form extends \moodleform {
    /**
     * Form definition.
     *
     * @return void
     */
    protected function definition() {
        $mform = $this->_form;

        $mform->addElement('static', 'uploadintro', '', get_string('uploadintro', 'tool_oneroster'));

        $mform->addElement('filepicker', 'package', get_string('package', 'tool_oneroster'), null, [
            'accepted_types' => ['.zip'],
            'maxbytes' => 0,
        ]);
        $mform->addRule('package', null, 'required');
        $mform->addHelpButton('package', 'package', 'tool_oneroster');

        $options = [];
        foreach (\tool_oneroster\local\rollover::DEPARTACTIONS as $action) {
            $options[$action] = get_string('departaction_' . $action, 'tool_oneroster');
        }
        $mform->addElement('select', 'departaction', get_string('departaction', 'tool_oneroster'), $options);
        $mform->setDefault('departaction', get_config('tool_oneroster', 'departaction') ?: 'suspend');
        $mform->addHelpButton('departaction', 'departaction', 'tool_oneroster');

        $this->add_action_buttons(false, get_string('checkpackage', 'tool_oneroster'));
    }
}
