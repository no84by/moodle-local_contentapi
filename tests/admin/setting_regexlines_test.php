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

namespace local_contentapi\admin;

/**
 * Tests for the mask patterns setting.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\local_contentapi\admin\setting_regexlines::class)]
final class setting_regexlines_test extends \advanced_testcase {
    /**
     * Build the setting.
     *
     * @return setting_regexlines
     */
    private function setting(): setting_regexlines {
        return new setting_regexlines('local_contentapi/maskpatterns', 'Mask', 'Desc', '');
    }

    public function test_valid_lines_and_blank_lines_are_accepted(): void {
        $this->resetAfterTest();
        $this->assertTrue($this->setting()->validate("secret\\d+\n\n(?i)pin[0-9]{4}\na~b"));
        $this->assertTrue($this->setting()->validate(''));
    }

    public function test_an_invalid_line_is_refused_by_number_without_echoing_the_pattern(): void {
        $this->resetAfterTest();
        $result = $this->setting()->validate("ok\\d+\n(broken-marker");
        $this->assertIsString($result);
        $this->assertStringContainsString('2', $result);
        $this->assertStringNotContainsString('broken-marker', $result);
    }
}
