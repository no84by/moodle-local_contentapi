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

use local_contentapi\local\write_request;
use local_contentapi\local\write_result;
use local_contentapi\local\writer;

/**
 * Shared helpers for the resolver tests.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class resolver_testbase extends \advanced_testcase {
    /** @var \stdClass Course. */
    protected $course;

    /**
     * Set up the fixtures.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        // The writer rolls back its own delegated transaction on failure; reset by truncation, not by rollback.
        $this->preventResetByRollback();
        $this->setAdminUser();
        registry::reset();
        writer::$locktimeout = 10;
        $this->course = $this->getDataGenerator()->create_course(['numsections' => 3]);
        set_config('writablecourses', (string) $this->course->id, 'local_contentapi');
        set_config('requireexpectedhash', 1, 'local_contentapi');
        set_config('maxtextbytes', 1048576, 'local_contentapi');
    }

    /**
     * Reset the fixtures.
     */
    protected function tearDown(): void {
        registry::reset();
        parent::tearDown();
    }

    /**
     * Write one field through the door.
     *
     * @param string $component Component.
     * @param string $itemtype Item type.
     * @param int $itemid Item id.
     * @param string $field Field.
     * @param string $text New text.
     * @param int|null $draftitemid Draft area.
     * @return write_result
     */
    protected function door(
        string $component,
        string $itemtype,
        int $itemid,
        string $field,
        string $text,
        ?int $draftitemid = null
    ): write_result {
        $resolver = registry::get($component, $itemtype);
        $current = $resolver->read($resolver->load($itemid), $field);
        $r = new write_request();
        $r->component = $component;
        $r->itemtype = $itemtype;
        $r->itemid = $itemid;
        $r->field = $field;
        $r->mode = 'replace';
        $r->text = $text;
        $r->reason = 'test';
        $r->draftitemid = $draftitemid;
        $r->expectedhash = $current->hash();
        return (new writer(writer::new_batchid(), false))->write($r);
    }

    /**
     * Create a draft area holding one file and return its id and a text that points at the file.
     *
     * @param string $filename File name.
     * @return array [draftitemid, text]
     */
    protected function draft_with_file(string $filename): array {
        global $CFG, $USER;
        $usercontext = \context_user::instance($USER->id);
        $draftid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => $usercontext->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftid,
            'filepath' => '/',
            'filename' => $filename,
        ], 'file content');
        $url = $CFG->wwwroot . '/draftfile.php/' . $usercontext->id . '/user/draft/' . $draftid . '/' . $filename;
        return [$draftid, '<p><a href="' . $url . '">file</a></p>'];
    }

    /**
     * Assert that a file now lives in an area and the text points at it with the placeholder.
     *
     * @param int $contextid Context id.
     * @param string $component Component.
     * @param string $filearea File area.
     * @param int $itemid Item id.
     * @param string $filename File name.
     * @param string $storedtext Text now stored in the column.
     */
    protected function assert_file_saved(
        int $contextid,
        string $component,
        string $filearea,
        int $itemid,
        string $filename,
        string $storedtext
    ): void {
        $files = get_file_storage()->get_area_files($contextid, $component, $filearea, $itemid, 'id', false);
        $this->assertCount(1, $files);
        $this->assertSame($filename, reset($files)->get_filename());
        $this->assertStringContainsString('@@PLUGINFILE@@/' . $filename, $storedtext);
        $this->assertStringNotContainsString('draftfile.php', $storedtext);
    }

    /**
     * Put a file straight into a file area (as if an earlier edit had saved it).
     *
     * @param int $contextid Context id.
     * @param string $component Component.
     * @param string $filearea File area.
     * @param int $itemid Item id.
     * @param string $filename File name.
     */
    protected function seed_file(int $contextid, string $component, string $filearea, int $itemid, string $filename): void {
        get_file_storage()->create_file_from_string([
            'contextid' => $contextid, 'component' => $component, 'filearea' => $filearea,
            'itemid' => $itemid, 'filepath' => '/', 'filename' => $filename,
        ], 'old file');
    }

    /**
     * Assert the exact set of file names in an area.
     *
     * @param array $names Expected names.
     * @param int $contextid Context id.
     * @param string $component Component.
     * @param string $filearea File area.
     * @param int $itemid Item id.
     */
    protected function assert_area_files(array $names, int $contextid, string $component, string $filearea, int $itemid): void {
        $files = get_file_storage()->get_area_files($contextid, $component, $filearea, $itemid, 'filename', false);
        $got = array_map(fn($f) => $f->get_filename(), array_values($files));
        sort($names);
        $this->assertSame($names, $got);
    }

    /**
     * Make a student in the course and log in as them.
     */
    protected function login_student(): void {
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($student);
    }

    /**
     * Rows of a table as arrays, keyed by id.
     *
     * @param string $table Table.
     * @param array $conditions Conditions.
     * @return array
     */
    protected function rows(string $table, array $conditions): array {
        global $DB;
        return array_map(fn($r) => (array) $r, $DB->get_records($table, $conditions, 'id'));
    }

    /**
     * Assert two row sets are identical apart from the named columns, which may only grow.
     *
     * @param array $before Rows before.
     * @param array $after Rows after.
     * @param array $mayrise Columns allowed to rise.
     */
    protected function assert_rows_same(array $before, array $after, array $mayrise = ['timemodified']): void {
        $this->assertSame(array_keys($before), array_keys($after));
        foreach ($before as $id => $row) {
            foreach ($row as $col => $val) {
                if (in_array($col, $mayrise, true)) {
                    $this->assertGreaterThanOrEqual($val, $after[$id][$col], $col);
                } else {
                    $this->assertEquals($val, $after[$id][$col], "column $col of row $id");
                }
            }
        }
    }
}
