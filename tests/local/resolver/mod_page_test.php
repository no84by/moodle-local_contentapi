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

namespace local_contentapi\local\resolver;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../../fixtures/cm_resolver_testbase.php');

/**
 * Tests for the page resolver.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\local_contentapi\local\resolver\mod_page::class)]
final class mod_page_test extends cm_resolver_testbase {
    /**
     * Module name.
     *
     * @return string
     */
    protected function modname(): string {
        return 'page';
    }

    /**
     * Column map of the module table.
     *
     * @return array
     */
    protected function columns(): array {
        return parent::columns() + ['content' => ['content', 'contentformat']];
    }

    /**
     * Whether writing the field bumps the module revision.
     *
     * @param string $field Field name.
     * @return bool
     */
    protected function bumps_revision(string $field): bool {
        return $field === 'content';
    }

    public function test_identity_write_keeps_revision(): void {
        $before = $this->modrow();
        $res = $this->put('content', $before->content);
        $this->assertSame('ok', $res->status, $res->message);
        $this->assertEquals($before->revision, $this->modrow()->revision);
    }
}
