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

require_once(__DIR__ . '/resolver_testbase.php');

/**
 * Tests shared by every course module resolver.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class cm_resolver_testbase extends resolver_testbase {
    /** @var array Fixed table of module/field to the file area the spec names. */
    private const AREAS = [
        'page/intro' => 'intro', 'page/content' => 'content',
        'label/intro' => 'intro', 'url/intro' => 'intro', 'quiz/intro' => 'intro', 'lesson/intro' => 'intro',
        'assign/intro' => 'intro', 'assign/activity' => 'activityattachment',
    ];

    /** @var \stdClass Created module record (has cmid and id). */
    protected $mod;

    /**
     * Set up the fixtures.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->mod = $this->getDataGenerator()->create_module($this->modname(), ['course' => $this->course->id]);
    }

    /**
     * Module name, for example page.
     *
     * @return string
     */
    abstract protected function modname(): string;

    /**
     * Field => [column, format column or null] for every writable field of the module.
     *
     * @return array
     */
    protected function columns(): array {
        return ['name' => ['name', null], 'intro' => ['intro', 'introformat']];
    }

    /**
     * A new value for a field.
     *
     * @param string $field Field.
     * @return string
     */
    protected function newvalue(string $field): string {
        return $field === 'name' ? 'Renamed item' : '<p>New body</p>';
    }

    /**
     * Whether writing this field raises the module revision column.
     *
     * @param string $field Field.
     * @return bool
     */
    protected function bumps_revision(string $field): bool {
        return false;
    }

    /**
     * Current database row of the module instance.
     *
     * @return \stdClass
     */
    protected function modrow(): \stdClass {
        global $DB;
        return $DB->get_record($this->modname(), ['id' => $this->mod->id], '*', MUST_EXIST);
    }

    /**
     * The resolver under test.
     *
     * @return resolver
     */
    protected function resolver(): resolver {
        return registry::get('mod_' . $this->modname(), 'cm');
    }

    /**
     * Door call for a field of the module.
     *
     * @param string $field Field.
     * @param string $text Text.
     * @param int|null $draftid Draft area.
     * @return \local_contentapi\local\write_result
     */
    protected function put(string $field, string $text, ?int $draftid = null) {
        return $this->door('mod_' . $this->modname(), 'cm', (int) $this->mod->cmid, $field, $text, $draftid);
    }

    /**
     * Read returns text format and viewurl.
     */
    public function test_read_returns_text_format_and_viewurl(): void {
        $resolver = $this->resolver();
        $this->assertSame(array_keys($this->columns()), array_keys($resolver->fields()));
        $item = $resolver->load((int) $this->mod->cmid);
        $row = $this->modrow();
        $this->assertEquals($this->course->id, $item->courseid);
        $this->assertEquals($this->mod->cmid, $item->cmid);
        $this->assertSame(\context_module::instance($this->mod->cmid)->id, $item->context->id);
        $this->assertStringContainsString('/mod/' . $this->modname() . '/view.php?id=' . $this->mod->cmid, $item->viewurl);
        $this->assertStringNotContainsString('token', $item->viewurl);
        foreach ($this->columns() as $field => [$col, $fmtcol]) {
            $value = $resolver->read($item, $field);
            $this->assertSame((string) $row->$col, $value->text, $field);
            $this->assertSame($fmtcol === null ? 0 : (int) $row->$fmtcol, $value->format, $field);
            $this->assertSame($fmtcol !== null, $resolver->fields()[$field]['hasformat'], $field);
            $this->assertSame('moodle/course:manageactivities', $resolver->native_capability($field));
        }
    }

    /**
     * Write changes only declared column.
     */
    public function test_write_changes_only_declared_column(): void {
        global $DB;
        $ctx = \context_module::instance($this->mod->cmid);
        $tables = function () use ($DB, $ctx) {
            return [
                'mod' => $this->rows($this->modname(), ['id' => $this->mod->id]),
                'cm' => $this->rows('course_modules', ['id' => $this->mod->cmid]),
                'grade' => $this->rows('grade_items', ['courseid' => $this->course->id, 'iteminstance' => $this->mod->id,
                    'itemtype' => 'mod', 'itemmodule' => $this->modname()]),
                'tags' => $this->rows('tag_instance', ['contextid' => $ctx->id]),
            ];
        };
        foreach ($this->columns() as $field => [$col, $fmtcol]) {
            $before = $tables();
            $current = $this->resolver()->read($this->resolver()->load((int) $this->mod->cmid), $field);
            $res = $this->put($field, $current->text);
            $this->assertSame('ok', $res->status, $field . ': ' . $res->message);
            $after = $tables();
            foreach ($before as $key => $rows) {
                $this->assert_rows_same($rows, $after[$key]);
            }
        }
    }

    /**
     * Write new text bumps timemodified.
     */
    public function test_write_new_text_bumps_timemodified(): void {
        global $DB;
        foreach ($this->columns() as $field => [$col, $fmtcol]) {
            $DB->set_field($this->modname(), 'timemodified', 1, ['id' => $this->mod->id]);
            $before = $this->modrow();
            $value = $this->newvalue($field);
            $res = $this->put($field, $value);
            $this->assertSame('ok', $res->status, $field . ': ' . $res->message);
            $after = $this->modrow();
            $this->assertSame($value, (string) $after->$col, $field);
            $this->assertGreaterThan(1, (int) $after->timemodified, $field);
            if ($this->bumps_revision($field)) {
                $this->assertEquals($before->revision + 1, $after->revision, $field);
            }
            foreach ((array) $before as $c => $v) {
                if (!in_array($c, [$col, 'timemodified', 'revision'], true)) {
                    $this->assertEquals($v, $after->$c, "$field changed $c");
                }
            }
        }
    }

    /**
     * Draft files saved into area.
     */
    public function test_draft_files_saved_into_area(): void {
        $ctx = \context_module::instance($this->mod->cmid);
        $tested = 0;
        foreach ($this->resolver()->fields() as $field => $def) {
            if ($def['filearea'] === null) {
                continue;
            }
            [$draftid, $text] = $this->draft_with_file($field . '.txt');
            $res = $this->put($field, $text, $draftid);
            $this->assertSame('ok', $res->status, $field . ': ' . $res->message);
            $stored = (string) $this->modrow()->{$this->columns()[$field][0]};
            $expected = self::AREAS[$this->modname() . '/' . $field] ?? null;
            $this->assertSame($expected, $def['filearea'], $field);
            $this->assert_file_saved($ctx->id, 'mod_' . $this->modname(), $expected, 0, $field . '.txt', $stored);
            $tested++;
        }
        $this->assertGreaterThan(0, $tested);
    }

    /**
     * Draft write keeps existing files.
     */
    public function test_draft_write_keeps_existing_files(): void {
        $ctx = \context_module::instance($this->mod->cmid);
        foreach ($this->resolver()->fields() as $field => $def) {
            if ($def['filearea'] === null) {
                continue;
            }
            $this->seed_file($ctx->id, 'mod_' . $this->modname(), $def['filearea'], 0, 'old-' . $field . '.txt');
            [$draftid, $text] = $this->draft_with_file('new-' . $field . '.txt');
            $res = $this->put($field, $text, $draftid);
            $this->assertSame('ok', $res->status, $field . ': ' . $res->message);
            $names = ['old-' . $field . '.txt', 'new-' . $field . '.txt'];
            $this->assert_area_files($names, $ctx->id, 'mod_' . $this->modname(), $def['filearea'], 0);
            $stored = (string) $this->modrow()->{$this->columns()[$field][0]};
            $this->assertStringContainsString('@@PLUGINFILE@@/new-' . $field . '.txt', $stored);
        }
    }

    /**
     * Name with markup is refused.
     */
    public function test_name_with_markup_is_refused(): void {
        $before = $this->modrow();
        $res = $this->put('name', '<b>Bold</b> name');
        $this->assertSame('refused', $res->status);
        $this->assertSame('invalidvalue', $res->code);
        $this->assertEquals($before, $this->modrow());
    }

    /**
     * After commit fires event and purges cache.
     */
    public function test_after_commit_fires_event_and_purges_cache(): void {
        $resolver = $this->resolver();
        $item = $resolver->load((int) $this->mod->cmid);
        $sink = $this->redirectEvents();
        $resolver->after_commit($item, 'intro');
        $events = array_filter($sink->get_events(), fn($e) => $e instanceof \core\event\course_module_updated);
        $sink->close();
        $this->assertCount(1, $events);
        $this->assertEquals($this->mod->cmid, reset($events)->objectid);

        $sink = $this->redirectEvents();
        $res = $this->put('name', 'Name after commit');
        $this->assertSame('ok', $res->status, $res->message);
        $events = array_filter($sink->get_events(), fn($e) => $e instanceof \core\event\course_module_updated);
        $sink->close();
        $this->assertCount(1, $events, 'a name write fires core\'s event only');
        $this->assertSame('Name after commit', get_fast_modinfo($this->course->id)->get_cm($this->mod->cmid)->name);
    }

    /**
     * Student cannot write.
     */
    public function test_student_cannot_write(): void {
        global $DB;
        $this->login_student();
        foreach (array_keys($this->columns()) as $field) {
            $before = $this->modrow();
            $res = $this->put($field, $this->newvalue($field));
            $this->assertSame('refused', $res->status, $field);
            $this->assertSame('nocapability', $res->code, $field);
            $this->assertEquals($before, $this->modrow());
        }
    }
}
