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

use local_contentapi\local\resolver\item;
use local_contentapi\local\resolver\registry;
use local_contentapi\local\resolver\resolver;

/**
 * Reads fields for the read functions and for the write door (hashes).
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class reader {
    /**
     * Resolver for a component and item type, with a clear error.
     *
     * @param string $component Component.
     * @param string $itemtype Item type.
     * @return resolver
     * @throws content_exception With code invalidfield.
     */
    public static function resolver(string $component, string $itemtype): resolver {
        return registry::get($component, $itemtype);
    }

    /**
     * Refuse a field the resolver does not have, naming the valid ones.
     *
     * @param resolver $resolver Resolver.
     * @param string $field Field.
     * @throws content_exception With code invalidfield.
     */
    public static function assert_field(resolver $resolver, string $field): void {
        $fields = array_keys($resolver->fields());
        if (!in_array($field, $fields, true)) {
            sort($fields);
            throw new content_exception('invalidfield', [
                'what' => $field . ' (valid fields of ' . $resolver->component() . ' ' . $resolver->itemtype() . ': '
                    . implode(', ', $fields) . ')',
            ]);
        }
    }

    /**
     * The get_fields row of one field. No capability check: callers decide who may read.
     * The hash is of the real text; the returned text is masked.
     *
     * @param string $component Component.
     * @param string $itemtype Item type.
     * @param int $itemid Item id.
     * @param string $field Field.
     * @return array
     */
    public static function field(string $component, string $itemtype, int $itemid, string $field): array {
        $resolver = self::resolver($component, $itemtype);
        self::assert_field($resolver, $field);
        return self::row($resolver, $resolver->load($itemid), $field);
    }

    /**
     * The get_fields row for a loaded item.
     *
     * @param resolver $resolver Resolver.
     * @param item $item Item.
     * @param string $field Field (already validated).
     * @return array
     */
    public static function row(resolver $resolver, item $item, string $field): array {
        $value = $resolver->read($item, $field);
        $row = [
            'component' => $resolver->component(),
            'itemtype' => $resolver->itemtype(),
            'itemid' => $item->itemid,
            'field' => $field,
            'text' => $value->text,
            'format' => $value->format,
            'hash' => $value->hash(),
        ] + self::mlang_info($value->text, true) + [
            'files' => self::files($resolver, $item, $field),
            'courseid' => $item->courseid,
        ];
        if ($item->cmid !== null) {
            $row['cmid'] = $item->cmid;
        }
        if ($item->sectionid !== null) {
            $row['sectionid'] = $item->sectionid;
        }
        return mask::apply_keys($row + ['viewurl' => $item->viewurl, 'timemodified' => $item->timemodified,
            'displayname' => $item->displayname]);
    }

    /**
     * Block structure of a text.
     *
     * @param string $text Text.
     * @param bool $withhashes Add the keyed hash of each block. Only for text read from the site: a hash of
     *     caller-supplied text would let a caller test guesses against the hashes of hidden text.
     * @return array blocks, shared, languages, problems
     */
    public static function mlang_info(string $text, bool $withhashes = false): array {
        $parse = mlang::parse($text);
        $blocks = [];
        foreach ($parse->spans as $span) {
            if ($span->kind === 'block') {
                $block = ['langs' => array_values($span->langs)];
                if ($withhashes) {
                    $block['hash'] = hash::block($span->text);
                }
                $blocks[] = $block;
            }
        }
        $problems = [];
        foreach ($parse->problems as $p) {
            $problems[] = ['code' => (string) $p['code'], 'offset' => (int) $p['offset'], 'message' => (string) $p['message']];
        }
        return ['blocks' => $blocks, 'shared' => $parse->has_shared(), 'languages' => $parse->languages(), 'problems' => $problems];
    }

    /**
     * Files in the file area of a field, with what a client needs to build the file path itself (no URL, no token).
     *
     * @param resolver $resolver Resolver.
     * @param item $item Item.
     * @param string $field Field.
     * @return array
     */
    public static function files(resolver $resolver, item $item, string $field): array {
        $area = $resolver->fields()[$field]['filearea'] ?? null;
        if ($area === null) {
            return [];
        }
        $component = $resolver->component() === 'core_course' ? 'course' : $resolver->component();
        $perrow = ($component === 'course' && $resolver->itemtype() === 'section')
            || ($component === 'mod_lesson' && in_array($resolver->itemtype(), ['page', 'answer'], true));
        $areaitemid = $perrow ? $item->itemid : 0;
        $out = [];
        $files = get_file_storage()->get_area_files(
            $item->context->id,
            $component,
            $area,
            $areaitemid,
            'filepath, filename',
            false
        );
        foreach ($files as $file) {
            $out[] = [
                'fileid' => (int) $file->get_id(),
                'filename' => $file->get_filename(),
                'filesize' => (int) $file->get_filesize(),
                'mimetype' => (string) $file->get_mimetype(),
                'filepath' => $file->get_filepath(),
                'contextid' => (int) $file->get_contextid(),
                'component' => $file->get_component(),
                'filearea' => $file->get_filearea(),
                'itemid' => (int) $file->get_itemid(),
            ];
        }
        return $out;
    }

    /**
     * Pages of a lesson in display order (following prevpageid and nextpageid from the first page).
     *
     * @param int $lessonid Lesson instance id.
     * @return \stdClass[] Page rows in order.
     */
    public static function lesson_pages(int $lessonid): array {
        global $DB;
        $pages = $DB->get_records('lesson_pages', ['lessonid' => $lessonid], 'id');
        $ordered = [];
        $next = 0;
        foreach ($pages as $page) {
            if ((int) $page->prevpageid === 0) {
                $next = (int) $page->id;
                break;
            }
        }
        while ($next && isset($pages[$next]) && !isset($ordered[$next])) {
            $ordered[$next] = $pages[$next];
            $next = (int) $pages[$next]->nextpageid;
        }
        return array_values($ordered + $pages);
    }

    /**
     * The language a Moodle availability tree is restricted to: the first language leaf, depth first.
     *
     * @param string|null $json Availability JSON.
     * @return string Language id, or '' when none.
     */
    public static function restriction_lang(?string $json): string {
        if ($json === null || $json === '') {
            return '';
        }
        $tree = json_decode($json);
        return is_object($tree) ? self::find_language($tree) : '';
    }

    /**
     * Depth-first search for the first language leaf.
     *
     * @param \stdClass $node Node.
     * @return string
     */
    private static function find_language(\stdClass $node): string {
        if (($node->type ?? null) === 'language') {
            return (string) ($node->id ?? '');
        }
        // A negated group ("not ro") restricts to every language except the one named: report none.
        if (str_starts_with((string) ($node->op ?? ''), '!')) {
            return '';
        }
        foreach (($node->c ?? []) as $child) {
            if (is_object($child) && ($found = self::find_language($child)) !== '') {
                return $found;
            }
        }
        return '';
    }
}
