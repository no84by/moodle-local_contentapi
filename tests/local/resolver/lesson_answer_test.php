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
 * Tests for the lesson answer resolver.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\local_contentapi\local\resolver\lesson_answer::class)]
final class lesson_answer_test extends resolver_testbase {
    /** @var \stdClass Lesson. */
    private $lesson;
    /** @var \stdClass Question page. */
    private $page;
    /** @var \stdClass The first answer. */
    private $answer;

    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->lesson = $this->getDataGenerator()->create_module('lesson', ['course' => $this->course->id]);
        $this->page = $this->getDataGenerator()->get_plugin_generator('mod_lesson')->create_question_truefalse($this->lesson);
        $answers = $DB->get_records('lesson_answers', ['pageid' => $this->page->id], 'id');
        $this->answer = reset($answers);
        // Give the response some text so every field is meaningful.
        $DB->update_record('lesson_answers', (object) [
            'id' => $this->answer->id,
            'response' => '<p>Well done</p>',
            'responseformat' => FORMAT_HTML,
            'score' => 3,
            'jumpto' => -1,
        ]);
    }

    /**
     * Answerrows.
     *
     * @return array
     */
    private function answerrows(): array {
        return $this->rows('lesson_answers', ['lessonid' => $this->lesson->id]);
    }

    /**
     * Put.
     *
     * @param string $field Field name.
     * @param string $text Text.
     * @param ?int $draftid Value.
     */
    private function put(string $field, string $text, ?int $draftid = null) {
        return $this->door('mod_lesson', 'answer', (int) $this->answer->id, $field, $text, $draftid);
    }

    public function test_read_returns_text_format_and_viewurl(): void {
        global $DB;
        $resolver = registry::get('mod_lesson', 'answer');
        $this->assertSame(['answer', 'response', 'jumpto', 'score'], array_keys($resolver->fields()));
        $item = $resolver->load((int) $this->answer->id);
        $row = $DB->get_record('lesson_answers', ['id' => $this->answer->id]);
        $this->assertEquals($this->course->id, $item->courseid);
        $this->assertEquals($this->lesson->cmid, $item->cmid);
        $this->assertSame(\context_module::instance($this->lesson->cmid)->id, $item->context->id);
        $this->assertStringContainsString(
            '/mod/lesson/view.php?id=' . $this->lesson->cmid . '&pageid=' . $this->page->id,
            str_replace('&amp;', '&', $item->viewurl)
        );
        $v = $resolver->read($item, 'answer');
        $this->assertSame([$row->answer, (int) $row->answerformat], [$v->text, $v->format]);
        $v = $resolver->read($item, 'response');
        $this->assertSame(['<p>Well done</p>', (int) FORMAT_HTML], [$v->text, $v->format]);
        $v = $resolver->read($item, 'jumpto');
        $this->assertSame(['-1', 0], [$v->text, $v->format]);
        $v = $resolver->read($item, 'score');
        $this->assertSame(['3', 0], [$v->text, $v->format]);
        $this->assertSame('mod/lesson:edit', $resolver->native_capability('answer'));
        $this->assertTrue($resolver->fields()['answer']['hasformat']);
        $this->assertFalse($resolver->fields()['score']['hasformat']);
    }

    public function test_write_changes_only_declared_column(): void {
        $resolver = registry::get('mod_lesson', 'answer');
        foreach (array_keys($resolver->fields()) as $field) {
            $before = $this->answerrows();
            $pages = $this->rows('lesson_pages', ['lessonid' => $this->lesson->id]);
            $current = $resolver->read($resolver->load((int) $this->answer->id), $field);
            $res = $this->put($field, $current->text);
            $this->assertSame('ok', $res->status, $field . ': ' . $res->message);
            $this->assert_rows_same($before, $this->answerrows());
            $this->assert_rows_same($pages, $this->rows('lesson_pages', ['lessonid' => $this->lesson->id]), []);
        }
    }

    public function test_write_new_text_bumps_timemodified(): void {
        global $DB;
        $new = ['answer' => '<p>New answer</p>', 'response' => '<p>New response</p>', 'jumpto' => '0', 'score' => '5'];
        foreach ($new as $field => $value) {
            $DB->set_field('lesson_answers', 'timemodified', 1, ['id' => $this->answer->id]);
            $before = $this->answerrows();
            $res = $this->put($field, $value);
            $this->assertSame('ok', $res->status, $field . ': ' . $res->message);
            $after = $this->answerrows();
            $this->assertEquals($value, $after[$this->answer->id][$field]);
            $this->assertGreaterThan(1, (int) $after[$this->answer->id]['timemodified']);
            foreach ($before as $id => $row) {
                foreach ($row as $col => $val) {
                    if ($id == $this->answer->id && in_array($col, [$field, 'timemodified'], true)) {
                        continue;
                    }
                    $this->assertEquals($val, $after[$id][$col], "answer $id column $col after writing $field");
                }
            }
        }
    }

    public function test_non_numeric_jumpto_is_refused(): void {
        $before = $this->answerrows();
        $res = $this->put('jumpto', 'next');
        $this->assertSame('refused', $res->status);
        $this->assertSame('invalidvalue', $res->code);
        $this->assertSame($before, $this->answerrows());
    }

    public function test_jumpto_of_another_lesson_is_refused_and_own_page_accepted(): void {
        $gen = $this->getDataGenerator()->get_plugin_generator('mod_lesson');
        $other = $this->getDataGenerator()->create_module('lesson', ['course' => $this->course->id]);
        $otherpage = $gen->create_content($other);
        $before = $this->answerrows();
        $res = $this->put('jumpto', (string) $otherpage->id);
        $this->assertSame('refused', $res->status);
        $this->assertSame('invalidvalue', $res->code);
        $this->assertSame($before, $this->answerrows());
        $res = $this->put('jumpto', (string) $this->page->id);
        $this->assertSame('ok', $res->status, $res->message);
        $res = $this->put('jumpto', '-9');
        $this->assertSame('ok', $res->status, $res->message);
        $res = $this->put('jumpto', '123456789');
        $this->assertSame('refused', $res->status);
    }

    public function test_draft_write_keeps_existing_files(): void {
        $ctxid = \context_module::instance($this->lesson->cmid)->id;
        $this->seed_file($ctxid, 'mod_lesson', 'page_answers', (int) $this->answer->id, 'old.txt');
        [$draftid, $text] = $this->draft_with_file('new.txt');
        $res = $this->put('answer', $text, $draftid);
        $this->assertSame('ok', $res->status, $res->message);
        $this->assert_area_files(['new.txt', 'old.txt'], $ctxid, 'mod_lesson', 'page_answers', (int) $this->answer->id);
    }

    public function test_draft_files_saved_into_area(): void {
        global $DB;
        $ctxid = \context_module::instance($this->lesson->cmid)->id;
        foreach (['answer' => 'page_answers', 'response' => 'page_responses'] as $field => $area) {
            [$draftid, $text] = $this->draft_with_file($field . '.txt');
            $res = $this->put($field, $text, $draftid);
            $this->assertSame('ok', $res->status, $field . ': ' . $res->message);
            $stored = $DB->get_field('lesson_answers', $field, ['id' => $this->answer->id]);
            $this->assert_file_saved($ctxid, 'mod_lesson', $area, (int) $this->answer->id, $field . '.txt', $stored);
        }
    }

    public function test_after_commit_fires_event_and_purges_cache(): void {
        $resolver = registry::get('mod_lesson', 'answer');
        $item = $resolver->load((int) $this->answer->id);
        $sink = $this->redirectEvents();
        $resolver->after_commit($item, 'answer');
        $events = array_filter($sink->get_events(), fn($e) => $e instanceof \mod_lesson\event\page_updated);
        $sink->close();
        $this->assertCount(1, $events);
        $this->assertEquals($this->page->id, reset($events)->objectid);
    }

    public function test_student_cannot_write(): void {
        $this->login_student();
        $before = $this->answerrows();
        $res = $this->put('answer', '<p>No</p>');
        $this->assertSame('refused', $res->status);
        $this->assertSame('nocapability', $res->code);
        $this->assertSame($before, $this->answerrows());
    }
}
