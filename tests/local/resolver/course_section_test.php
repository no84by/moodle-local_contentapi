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

require_once(__DIR__ . '/../../fixtures/resolver_testbase.php');

/**
 * Tests for the course section resolver.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\local_contentapi\local\resolver\course_section::class)]
final class course_section_test extends resolver_testbase {
    /** @var \stdClass Section row. */
    private $section;

    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->section = $DB->get_record('course_sections', ['course' => $this->course->id, 'section' => 1], '*', MUST_EXIST);
        $DB->update_record('course_sections', (object) [
            'id' => $this->section->id,
            'name' => 'Named section',
            'summary' => '<p>Section summary</p>',
            'summaryformat' => FORMAT_HTML,
        ]);
    }

    /**
     * Sectionrows.
     *
     * @return array
     */
    private function sectionrows(): array {
        return $this->rows('course_sections', ['course' => $this->course->id]);
    }

    /**
     * Put.
     *
     * @param string $field Field name.
     * @param string $text Text.
     * @param ?int $draftid Value.
     */
    private function put(string $field, string $text, ?int $draftid = null) {
        return $this->door('core_course', 'section', (int) $this->section->id, $field, $text, $draftid);
    }

    public function test_read_returns_text_format_and_viewurl(): void {
        $resolver = registry::get('core_course', 'section');
        $this->assertSame(['name', 'summary'], array_keys($resolver->fields()));
        $item = $resolver->load((int) $this->section->id);
        $this->assertEquals($this->course->id, $item->courseid);
        $this->assertEquals($this->section->id, $item->sectionid);
        $this->assertNull($item->cmid);
        $this->assertSame(\context_course::instance($this->course->id)->id, $item->context->id);
        $this->assertStringContainsString((string) $this->section->id, $item->viewurl);
        $v = $resolver->read($item, 'name');
        $this->assertSame(['Named section', 0], [$v->text, $v->format]);
        $v = $resolver->read($item, 'summary');
        $this->assertSame(['<p>Section summary</p>', (int) FORMAT_HTML], [$v->text, $v->format]);
        $this->assertSame('moodle/course:update', $resolver->native_capability('summary'));
        $this->assertFalse($resolver->fields()['name']['hasformat']);
    }

    public function test_section_name_null_reads_as_empty_string(): void {
        global $DB;
        $DB->set_field('course_sections', 'name', null, ['id' => $this->section->id]);
        $resolver = registry::get('core_course', 'section');
        $v = $resolver->read($resolver->load((int) $this->section->id), 'name');
        $this->assertSame('', $v->text);
        $this->assertSame(0, $v->format);
    }

    public function test_write_changes_only_declared_column(): void {
        $resolver = registry::get('core_course', 'section');
        foreach (['name', 'summary'] as $field) {
            $before = $this->sectionrows();
            $current = $resolver->read($resolver->load((int) $this->section->id), $field);
            $res = $this->put($field, $current->text);
            $this->assertSame('ok', $res->status, $field . ': ' . $res->message);
            $this->assert_rows_same($before, $this->sectionrows());
        }
    }

    public function test_empty_section_name_is_stored_as_null(): void {
        global $DB;
        $res = $this->put('name', '');
        $this->assertSame('ok', $res->status, $res->message);
        $this->assertNull($DB->get_field('course_sections', 'name', ['id' => $this->section->id]));
    }

    public function test_name_refuses_markup(): void {
        $before = $this->sectionrows();
        $res = $this->put('name', 'Week <i>1</i>');
        $this->assertSame('refused', $res->status);
        $this->assertSame('invalidvalue', $res->code);
        $this->assertSame($before, $this->sectionrows());
    }

    public function test_write_new_text_bumps_timemodified(): void {
        global $DB;
        $DB->set_field('course_sections', 'timemodified', 1, ['id' => $this->section->id]);
        $before = $this->sectionrows();
        $res = $this->put('name', 'Renamed section');
        $this->assertSame('ok', $res->status, $res->message);
        $res = $this->put('summary', '<p>New summary</p>');
        $this->assertSame('ok', $res->status, $res->message);
        $after = $this->sectionrows();
        $row = $after[$this->section->id];
        $this->assertSame('Renamed section', $row['name']);
        $this->assertSame('<p>New summary</p>', $row['summary']);
        $this->assertEquals(FORMAT_HTML, $row['summaryformat']);
        $this->assertGreaterThan(1, (int) $row['timemodified']);
        foreach ($before as $id => $old) {
            if ($id != $this->section->id) {
                $this->assertEquals($old, $after[$id]);
            }
        }
    }

    public function test_draft_files_saved_into_area(): void {
        [$draftid, $text] = $this->draft_with_file('section.txt');
        $res = $this->put('summary', $text, $draftid);
        $this->assertSame('ok', $res->status, $res->message);
        $stored = $this->sectionrows()[$this->section->id]['summary'];
        $this->assert_file_saved(
            \context_course::instance($this->course->id)->id,
            'course',
            'section',
            (int) $this->section->id,
            'section.txt',
            $stored
        );
    }

    public function test_draft_write_keeps_existing_files(): void {
        $ctxid = \context_course::instance($this->course->id)->id;
        $this->seed_file($ctxid, 'course', 'section', (int) $this->section->id, 'old.txt');
        [$draftid, $text] = $this->draft_with_file('new.txt');
        $res = $this->put('summary', $text, $draftid);
        $this->assertSame('ok', $res->status, $res->message);
        $this->assert_area_files(['new.txt', 'old.txt'], $ctxid, 'course', 'section', (int) $this->section->id);
    }

    public function test_after_commit_fires_event_and_purges_cache(): void {
        $resolver = registry::get('core_course', 'section');
        $item = $resolver->load((int) $this->section->id);
        $sink = $this->redirectEvents();
        $resolver->after_commit($item, 'name');
        $this->assertCount(0, $sink->get_events());
        $res = $this->put('name', 'After commit name');
        $this->assertSame('ok', $res->status, $res->message);
        $events = array_filter($sink->get_events(), fn($e) => $e instanceof \core\event\course_section_updated);
        $sink->close();
        $this->assertCount(1, $events);
        $info = get_fast_modinfo($this->course->id)->get_section_info_by_id($this->section->id);
        $this->assertSame('After commit name', $info->name);
    }

    public function test_student_cannot_write(): void {
        $this->login_student();
        $before = $this->sectionrows();
        $res = $this->put('name', 'No');
        $this->assertSame('refused', $res->status);
        $this->assertSame('nocapability', $res->code);
        $this->assertSame($before, $this->sectionrows());
    }
}
