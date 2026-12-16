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

namespace local_contentapi\external;

use local_contentapi\local\resolver\fake_resolver;
use local_contentapi\local\resolver\fieldvalue;
use local_contentapi\local\resolver\registry;
use local_contentapi\local\writer;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fake_resolver.php');

/**
 * Shared setup for the write external function tests.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class writes_testbase extends \advanced_testcase {
    /** @var \stdClass Course. */
    protected $course;

    /**
     * Set up.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        // The writer rolls back its own delegated transaction on failure; reset by truncation, not by rollback.
        $this->preventResetByRollback();
        $this->setAdminUser();
        fake_resolver::reset();
        registry::reset();
        registry::register('fake', 'thing', new fake_resolver());
        writer::$locktimeout = 10;
        $this->course = $this->getDataGenerator()->create_course();
        set_config('writablecourses', (string) $this->course->id, 'local_contentapi');
        set_config('requireexpectedhash', 1, 'local_contentapi');
        set_config('maxtextbytes', 1048576, 'local_contentapi');
        set_config('maxbatch', 50, 'local_contentapi');
        $redactions = ['num' => ['pattern' => '/\d{3}-\d{2}/', 'replacement' => '[x]']];
        set_config('redactions', json_encode($redactions), 'local_contentapi');
    }

    /**
     * Tear down.
     */
    protected function tearDown(): void {
        registry::reset();
        fake_resolver::reset();
        parent::tearDown();
    }

    /**
     * Create a fake item.
     *
     * @param int $id Item id.
     * @param string $text Text.
     */
    protected function item(int $id, string $text): void {
        fake_resolver::$items[$id] = ['courseid' => $this->course->id, 'text' => $text, 'format' => FORMAT_HTML];
    }

    /**
     * Hash of a text as the API reports it.
     *
     * @param string $t Text.
     * @return string
     */
    protected function hashof(string $t): string {
        return (new fieldvalue($t, FORMAT_HTML))->hash();
    }

    /**
     * One update_fields item.
     *
     * @param int $id Item id.
     * @param string $old Current text (for the hash).
     * @param array $o Overrides.
     * @return array
     */
    protected function entry(int $id, string $old, array $o = []): array {
        return $o + [
            'component' => 'fake', 'itemtype' => 'thing', 'itemid' => $id, 'field' => 'body',
            'text' => 'new ' . $id, 'expectedhash' => $this->hashof($old), 'reason' => 'test',
        ];
    }

    /**
     * Run update_fields and clean the return value.
     *
     * @param array $items Items.
     * @param bool $dry Dry run.
     * @param bool $stop Stop on error.
     * @return array
     */
    protected function update(array $items, bool $dry = false, bool $stop = true): array {
        $r = update_fields::execute($items, $dry, $stop);
        return \core_external\external_api::clean_returnvalue(update_fields::execute_returns(), $r);
    }
}
