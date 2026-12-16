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

namespace local_contentapi\local;

/**
 * Pins the shipped service declaration.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class services_test extends \advanced_testcase {
    public function test_shipped_service_has_file_transfer_off(): void {
        global $CFG;
        $functions = [];
        $services = [];
        require($CFG->dirroot . '/local/contentapi/db/services.php');
        $service = $services['Content API'];
        $this->assertSame(0, $service['downloadfiles']);
        $this->assertSame(0, $service['uploadfiles']);
        $this->assertSame(1, $service['restrictedusers']);
        $this->assertSame(0, $service['enabled']);
    }
}
