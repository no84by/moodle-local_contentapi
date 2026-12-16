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
 * Regular-expression lines admin setting for local_contentapi.
 *
 * @package    local_contentapi
 * @copyright  2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_contentapi\admin;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/adminlib.php');

/**
 * Textarea setting with one regular expression per line; a line that does not compile refuses the save.
 *
 * @package    local_contentapi
 * @copyright  2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setting_regexlines extends \admin_setting_configtextarea {
    /**
     * Validate that every line compiles. The message names the line number, never the pattern.
     *
     * @param string $data
     * @return true|string True or an error message.
     */
    public function validate($data) {
        $result = parent::validate($data);
        if ($result !== true) {
            return $result;
        }
        $bad = \local_contentapi\local\mask::first_invalid_line((string) $data);
        return $bad === null ? true : get_string('invalidmaskline', 'local_contentapi', $bad);
    }
}
