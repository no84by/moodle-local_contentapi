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
 * Tests for the lesson page resolver.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\local_contentapi\local\resolver\lesson_page::class)]
final class lesson_page_test extends resolver_testbase {
    /** @var \stdClass Lesson. */
    private $lesson;
    /** @var \stdClass Question page. */
    private $page;

    protected function setUp(): void {
        parent::setUp();
        $this->lesson = $this->getDataGenerator()->create_module('lesson', ['course' => $this->course->id]);
        $gen = $this->getDataGenerator()->get_plugin_generator('mod_lesson');
        $this->page = $gen->create_question_truefalse($this->lesson);
    }

    /**
     * Pagerow.
     *
     * @return array
     */
    private function pagerow(): array {
        return $this->rows('lesson_pages', ['lessonid' => $this->lesson->id]);
    }

    /**
     * Put.
     *
     * @param string $field Field name.
     * @param string $text Text.
     * @param ?int $draftid Value.
     */
    private function put(string $field, string $text, ?int $draftid = null) {
        return $this->door('mod_lesson', 'page', (int) $this->page->id, $field, $text, $draftid);
    }

    public function test_read_returns_text_format_and_viewurl(): void {
        $resolver = registry::get('mod_lesson', 'page');
        $this->assertSame(['title', 'contents'], array_keys($resolver->fields()));
        $item = $resolver->load((int) $this->page->id);
        $this->assertEquals($this->course->id, $item->courseid);
        $this->assertEquals($this->lesson->cmid, $item->cmid);
        $this->assertSame(\context_module::instance($this->lesson->cmid)->id, $item->context->id);
        $this->assertStringContainsString(
            '/mod/lesson/view.php?id=' . $this->lesson->cmid . '&pageid=' . $this->page->id,
            str_replace('&amp;', '&', $item->viewurl)
        );
        $title = $resolver->read($item, 'title');
        $this->assertSame($this->page->title, $title->text);
        $this->assertSame(0, $title->format);
        $contents = $resolver->read($item, 'contents');
        $this->assertSame($this->page->contents, $contents->text);
        $this->assertSame((int) $this->page->contentsformat, $contents->format);
        $this->assertSame('mod/lesson:edit', $resolver->native_capability('contents'));
    }

    public function test_write_changes_only_declared_column(): void {
        foreach (['title', 'contents'] as $field) {
            $before = $this->pagerow();
            $answers = $this->rows('lesson_answers', ['lessonid' => $this->lesson->id]);
            $resolver = registry::get('mod_lesson', 'page');
            $current = $resolver->read($resolver->load((int) $this->page->id), $field);
            $res = $this->put($field, $current->text);
            $this->assertSame('ok', $res->status, $res->message);
            $this->assert_rows_same($before, $this->pagerow());
            $this->assert_rows_same($answers, $this->rows('lesson_answers', ['lessonid' => $this->lesson->id]), []);
        }
    }

    public function test_write_new_text_bumps_timemodified(): void {
        global $DB;
        $DB->set_field('lesson_pages', 'timemodified', 1, ['id' => $this->page->id]);
        $before = $this->pagerow();
        $res = $this->put('contents', '<p>Fresh contents</p>');
        $this->assertSame('ok', $res->status, $res->message);
        $after = $this->pagerow();
        $this->assertSame('<p>Fresh contents</p>', $after[$this->page->id]['contents']);
        $this->assertGreaterThan(1, (int) $after[$this->page->id]['timemodified']);
        $this->assertSame($before[$this->page->id]['title'], $after[$this->page->id]['title']);
        $res = $this->put('title', 'Fresh title');
        $this->assertSame('ok', $res->status, $res->message);
        $this->assertSame('Fresh title', $this->pagerow()[$this->page->id]['title']);
    }

    public function test_lesson_page_write_keeps_all_answers(): void {
        $gen = $this->getDataGenerator()->get_plugin_generator('mod_lesson');
        $gen->create_question_truefalse($this->lesson);
        $answers = $this->rows('lesson_answers', ['lessonid' => $this->lesson->id]);
        $this->assertGreaterThanOrEqual(4, count($answers));
        $pages = $this->pagerow();
        $res = $this->put('contents', '<p>Only the page changes</p>');
        $this->assertSame('ok', $res->status, $res->message);
        $this->assertSame($answers, $this->rows('lesson_answers', ['lessonid' => $this->lesson->id]));
        $after = $this->pagerow();
        foreach ($pages as $id => $row) {
            foreach ($row as $col => $val) {
                if ($id == $this->page->id && in_array($col, ['contents', 'timemodified'], true)) {
                    continue;
                }
                $this->assertEquals($val, $after[$id][$col], "page $id column $col");
            }
        }
    }

    public function test_draft_files_saved_into_area(): void {
        [$draftid, $text] = $this->draft_with_file('page.txt');
        $res = $this->put('contents', $text, $draftid);
        $this->assertSame('ok', $res->status, $res->message);
        $stored = $this->pagerow()[$this->page->id]['contents'];
        $this->assert_file_saved(
            \context_module::instance($this->lesson->cmid)->id,
            'mod_lesson',
            'page_contents',
            (int) $this->page->id,
            'page.txt',
            $stored
        );
    }

    public function test_draft_write_keeps_existing_files(): void {
        $ctxid = \context_module::instance($this->lesson->cmid)->id;
        $this->seed_file($ctxid, 'mod_lesson', 'page_contents', (int) $this->page->id, 'old.txt');
        [$draftid, $text] = $this->draft_with_file('new.txt');
        $res = $this->put('contents', $text, $draftid);
        $this->assertSame('ok', $res->status, $res->message);
        $this->assert_area_files(['new.txt', 'old.txt'], $ctxid, 'mod_lesson', 'page_contents', (int) $this->page->id);
        $this->assertStringContainsString('@@PLUGINFILE@@/new.txt', $this->pagerow()[$this->page->id]['contents']);
    }

    public function test_after_commit_fires_event_and_purges_cache(): void {
        $resolver = registry::get('mod_lesson', 'page');
        $item = $resolver->load((int) $this->page->id);
        $sink = $this->redirectEvents();
        $resolver->after_commit($item, 'contents');
        $events = array_filter($sink->get_events(), fn($e) => $e instanceof \mod_lesson\event\page_updated);
        $sink->close();
        $this->assertCount(1, $events);
        $this->assertEquals($this->page->id, reset($events)->objectid);
    }

    public function test_student_cannot_write(): void {
        $this->login_student();
        $before = $this->pagerow();
        $res = $this->put('contents', '<p>No</p>');
        $this->assertSame('refused', $res->status);
        $this->assertSame('nocapability', $res->code);
        $this->assertSame($before, $this->pagerow());
    }
}
