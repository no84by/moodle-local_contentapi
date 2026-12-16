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

use local_contentapi\local\content_exception;

/**
 * Resolver for one answer of a lesson page: the answer and response texts, the jump and the score.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class lesson_answer implements resolver {
    use lesson_support;

    /** @var array field => [column, format column, file area]. */
    private const COLUMNS = [
        'answer' => ['answer', 'answerformat', 'page_answers'],
        'response' => ['response', 'responseformat', 'page_responses'],
        'jumpto' => ['jumpto', null, null],
        'score' => ['score', null, null],
    ];

    /**
     * Component name.
     *
     * @return string
     */
    public function component(): string {
        return 'mod_lesson';
    }

    /**
     * Item type name.
     *
     * @return string
     */
    public function itemtype(): string {
        return 'answer';
    }

    /**
     * Writable fields of the item type.
     *
     * @return array
     */
    public function fields(): array {
        $out = [];
        foreach (self::COLUMNS as $field => [$col, $fmtcol, $area]) {
            $out[$field] = ['hasformat' => $fmtcol !== null, 'filearea' => $area, 'maxlength' => null];
        }
        return $out;
    }

    /**
     * Load an item.
     *
     * @param int $itemid Item id.
     * @return item
     */
    public function load(int $itemid): item {
        global $DB;
        $answer = $DB->get_record('lesson_answers', ['id' => $itemid], '*', MUST_EXIST);
        return $this->build_item($answer, (int) $answer->pageid, strip_tags((string) $answer->answer));
    }

    /**
     * Read the current value of a field.
     *
     * @param item $item The item.
     * @param string $field Field name.
     * @return fieldvalue
     */
    public function read(item $item, string $field): fieldvalue {
        global $DB;
        [$col, $fmtcol] = self::COLUMNS[$field];
        $answer = $DB->get_record('lesson_answers', ['id' => $item->itemid], '*', MUST_EXIST);
        return new fieldvalue((string) $answer->$col, $fmtcol === null ? 0 : (int) $answer->$fmtcol);
    }

    /**
     * Write a field value.
     *
     * @param item $item The item.
     * @param string $field Field name.
     * @param fieldvalue $new New value.
     * @param ?int $draftitemid Draft area item id, if any.
     */
    public function write(item $item, string $field, fieldvalue $new, ?int $draftitemid): void {
        global $DB;
        [$col, $fmtcol, $area] = self::COLUMNS[$field];
        $update = (object) ['id' => $item->itemid, 'timemodified' => time()];
        if ($fmtcol === null) {
            $update->$col = $field === 'jumpto' ? $this->check_jumpto($item, $new->text) : $this->check_int($field, $new->text);
        } else {
            $update->$col = $this->save_files($item, $area, $new->text, $draftitemid);
            $update->$fmtcol = $new->format;
        }
        $DB->update_record('lesson_answers', $update);
    }

    /**
     * Whole number from text.
     *
     * @param string $field Field.
     * @param string $text Text.
     * @return int
     * @throws content_exception
     */
    private function check_int(string $field, string $text): int {
        if (!preg_match('/^-?\d+$/', trim($text))) {
            throw new content_exception('invalidvalue', ['field' => $field, 'detail' => 'This must be a whole number.']);
        }
        return (int) trim($text);
    }

    /**
     * A jump target: this page, a lesson jump code, or a page of the same lesson.
     *
     * @param item $item Answer item.
     * @param string $text Text.
     * @return int
     * @throws content_exception
     */
    private function check_jumpto(item $item, string $text): int {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/lesson/locallib.php');
        $jump = $this->check_int('jumpto', $text);
        $codes = [LESSON_THISPAGE, LESSON_NEXTPAGE, LESSON_PREVIOUSPAGE, LESSON_EOL, LESSON_UNSEENBRANCHPAGE, LESSON_RANDOMPAGE,
            LESSON_RANDOMBRANCH, LESSON_CLUSTERJUMP];
        if (in_array($jump, $codes, true)) {
            return $jump;
        }
        $lessonid = $DB->get_field('lesson_answers', 'lessonid', ['id' => $item->itemid], MUST_EXIST);
        if ($jump > 0 && $DB->record_exists('lesson_pages', ['id' => $jump, 'lessonid' => $lessonid])) {
            return $jump;
        }
        throw new content_exception('invalidvalue', ['field' => 'jumpto',
            'detail' => 'This is not a page of this lesson or a lesson jump code.']);
    }

    /**
     * Native capability needed to write a field.
     *
     * @param string $field Field name.
     * @return string
     */
    public function native_capability(string $field): string {
        return 'mod/lesson:edit';
    }

    /**
     * Hook run once after the write committed.
     *
     * @param item $item The item.
     * @param string $field Field name.
     */
    public function after_commit(item $item, string $field): void {
        global $DB;
        $this->announce_page_update($item, (int) $DB->get_field('lesson_answers', 'pageid', ['id' => $item->itemid], MUST_EXIST));
    }
}
