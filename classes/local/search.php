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

use local_contentapi\local\resolver\registry;

/**
 * Text search inside one course: an SQL prefilter per resolver table, then an exact match in PHP.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class search {
    /** @var int Most hits collected. */
    public const MAXTOTAL = 500;
    /** @var int Hits per page. */
    public const PERPAGE = 50;
    /** @var int Bytes in an excerpt. */
    private const EXCERPT = 80;
    /** @var int Longest regular expression a caller may send, in bytes. */
    private const MAXPATTERN = 200;
    /** @var array[] Searchable text columns by registry key. Keys not listed here are never searched. */
    private const MAP = [
        'mod_page:cm' => ['name', 'intro', 'content'],
        'mod_label:cm' => ['name', 'intro'],
        'mod_url:cm' => ['name', 'intro', 'externalurl'],
        'mod_assign:cm' => ['name', 'intro', 'activity'],
        'mod_quiz:cm' => ['name', 'intro'],
        'mod_lesson:cm' => ['name', 'intro'],
        'mod_lesson:page' => ['title', 'contents'],
        'mod_lesson:answer' => ['answer', 'response'],
        'core_course:section' => ['name', 'summary'],
        'core_course:course' => ['fullname', 'shortname', 'summary'],
    ];

    /**
     * Run a search.
     *
     * @param int $courseid Course.
     * @param string $needle Text, or a regular expression body when $regex.
     * @param bool $regex Whether the needle is a regular expression.
     * @param string|null $prefilter Plain substring for the SQL prefilter (required with $regex).
     * @param string|null $lang Only match inside blocks of this language.
     * @param string[] $itemtypes Restrict to these item types (empty means all).
     * @param int $page Zero-based page of 50 hits.
     * @return array total, hits
     * @throws content_exception With code invalidrequest.
     */
    public static function run(
        int $courseid,
        string $needle,
        bool $regex,
        ?string $prefilter,
        ?string $lang,
        array $itemtypes,
        int $page
    ): array {
        if ($needle === '') {
            throw new content_exception('invalidrequest', ['what' => 'needle']);
        }
        $like = $needle;
        if ($regex) {
            if ($prefilter === null || $prefilter === '') {
                throw new content_exception('invalidrequest', ['what' => 'prefilter (required with regex)']);
            }
            $like = $prefilter;
            if (strlen($needle) > self::MAXPATTERN) {
                throw new content_exception('invalidrequest', ['what' => 'needle (longer than ' . self::MAXPATTERN . ' bytes)']);
            }
            $pattern = '~' . str_replace('~', '\~', $needle) . '~u';
            if (@preg_match($pattern, '') === false) {
                throw new content_exception('invalidrequest', ['what' => 'needle (not a valid regular expression)']);
            }
        }
        $lang = $lang === null || $lang === '' ? null : strtolower($lang);

        if ($itemtypes) {
            $valid = [];
            foreach (registry::all() as $key => $resolver) {
                if (isset(self::MAP[$key])) {
                    $valid[] = $resolver->itemtype();
                }
            }
            $valid = array_values(array_unique($valid));
            sort($valid);
            $unknown = array_values(array_diff($itemtypes, $valid));
            if ($unknown) {
                $a = (object) ['unknown' => implode(', ', $unknown), 'valid' => implode(', ', $valid)];
                throw new content_exception('invalidrequest', ['what' => get_string('invaliditemtypes', 'local_contentapi', $a)]);
            }
        }
        $candidates = [];
        foreach (registry::all() as $key => $resolver) {
            if (!isset(self::MAP[$key]) || ($itemtypes && !in_array($resolver->itemtype(), $itemtypes, true))) {
                continue;
            }
            $candidates = array_merge($candidates, self::candidates($key, $courseid, self::MAP[$key], $like));
        }
        usort($candidates, fn($a, $b) => [$a['sort'], $a['field']] <=> [$b['sort'], $b['field']]);

        $hits = [];
        $allowed = [];
        foreach ($candidates as $c) {
            if ($c['cmid']) {
                $allowed[$c['cmid']] ??= has_capability('local/contentapi:read', \context_module::instance($c['cmid']));
                if (!$allowed[$c['cmid']]) {
                    continue;
                }
            }
            $masked = mask::apply($c['text']);
            if ($regex && !self::contains($masked, $prefilter, $lang)) {
                continue;
            }
            foreach (self::matches($masked, $regex ? $pattern : null, $needle, $lang) as [$offset, $length]) {
                $hits[] = [
                    'component' => $c['component'],
                    'itemtype' => $c['itemtype'],
                    'itemid' => $c['itemid'],
                    'field' => $c['field'],
                    'offset' => $offset,
                    'excerpt' => self::excerpt($masked, $offset, $length),
                    'viewurl' => $c['viewurl'],
                ];
                if (count($hits) >= self::MAXTOTAL) {
                    break 2;
                }
            }
        }
        return ['total' => count($hits), 'hits' => array_slice($hits, $page * self::PERPAGE, self::PERPAGE)];
    }

    /**
     * Rows of one resolver's table in a course whose text columns hold the substring.
     *
     * @param string $key component:itemtype
     * @param int $courseid Course.
     * @param string[] $fields Searchable fields (equal to column names).
     * @param string $like Substring.
     * @return array Candidates: component, itemtype, itemid, field, text, viewurl, sort.
     */
    private static function candidates(string $key, int $courseid, array $fields, string $like): array {
        global $DB;
        [$component, $itemtype] = explode(':', $key, 2);
        $params = ['courseid' => $courseid];
        $conds = [];
        $select = '';
        $alias = ['page' => 'p', 'answer' => 'a'][$itemtype] ?? 't';
        $pattern = '%' . $DB->sql_like_escape($like) . '%';
        foreach ($fields as $i => $field) {
            $params['like' . $i] = $pattern;
            $conds[] = $DB->sql_like("$alias.$field", ':like' . $i, false);
            $select .= ", $alias.$field AS f_$field";
        }
        if (!$conds) {
            return [];
        }
        $where = '(' . implode(' OR ', $conds) . ')';
        $cmjoin = "JOIN {course_modules} cm ON cm.instance = %s AND cm.deletioninprogress = 0
                   JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                   JOIN {course_sections} cs ON cs.id = cm.section";
        $out = [];
        if ($component === 'core_course') {
            if ($itemtype === 'course') {
                $rows = $DB->get_records_sql("SELECT t.id $select FROM {course} t WHERE t.id = :courseid AND $where", $params);
                $meta = fn($r) => [-1, 0, (new \moodle_url('/course/view.php', ['id' => $r->id]))->out(false)];
            } else {
                $rows = $DB->get_records_sql("SELECT t.id, t.section AS secnum $select FROM {course_sections} t
                                              WHERE t.course = :courseid AND $where", $params);
                $meta = fn($r) => [(int) $r->secnum, -1, (new \moodle_url('/course/section.php', ['id' => $r->id]))->out(false)];
            }
            foreach ($rows as $r) {
                [$sec, $pos, $url] = $meta($r);
                $sort = [$sec, $pos, 0, (int) $r->id];
                $out = array_merge($out, self::emit($component, $itemtype, (int) $r->id, $fields, $r, $url, $sort));
            }
            return $out;
        }
        $modname = substr($component, 4);
        $params['modname'] = $modname;
        if ($itemtype === 'cm') {
            $sql = "SELECT cm.id AS cmid, cs.section AS secnum, cs.sequence $select FROM {" . $modname . "} t "
                . sprintf($cmjoin, 't.id') . " WHERE cm.course = :courseid AND $where";
        } else {
            $parent = $itemtype === 'page' ? '' : 'JOIN {lesson_pages} p ON p.id = a.pageid';
            $table = $itemtype === 'page' ? '{lesson_pages} p' : '{lesson_answers} a';
            $sql = "SELECT $alias.id AS rowid, cm.id AS cmid, cs.section AS secnum, cs.sequence $select
                      FROM $table $parent JOIN {lesson} t ON t.id = p.lessonid "
                . sprintf($cmjoin, 't.id') . " WHERE cm.course = :courseid AND $where";
        }
        foreach ($DB->get_recordset_sql($sql, $params) as $r) {
            $position = array_search((string) $r->cmid, explode(',', (string) $r->sequence), true);
            $position = $position === false ? 0 : (int) $position;
            $id = $itemtype === 'cm' ? (int) $r->cmid : (int) $r->rowid;
            $url = $itemtype === 'page'
                ? (new \moodle_url('/mod/lesson/view.php', ['id' => $r->cmid, 'pageid' => $id]))->out(false)
                : (new \moodle_url('/mod/' . $modname . '/view.php', ['id' => $r->cmid]))->out(false);
            $out = array_merge($out, self::emit(
                $component,
                $itemtype,
                $id,
                $fields,
                $r,
                $url,
                [(int) $r->secnum, $position, 0, $id],
                (int) $r->cmid
            ));
        }
        return $out;
    }

    /**
     * One candidate per selected non-empty field.
     *
     * @param string $component Component.
     * @param string $itemtype Item type.
     * @param int $itemid Item id.
     * @param string[] $fields Fields.
     * @param \stdClass $row Row with f_ columns.
     * @param string $url View URL.
     * @param array $sort Sort key.
     * @param int $cmid Course module that owns the item, 0 when none.
     * @return array
     */
    private static function emit(
        string $component,
        string $itemtype,
        int $itemid,
        array $fields,
        \stdClass $row,
        string $url,
        array $sort,
        int $cmid = 0
    ): array {
        $out = [];
        foreach ($fields as $field) {
            $col = 'f_' . $field;
            if (isset($row->$col) && (string) $row->$col !== '') {
                $out[] = ['component' => $component, 'itemtype' => $itemtype, 'itemid' => $itemid, 'field' => $field,
                    'text' => (string) $row->$col, 'viewurl' => $url, 'sort' => $sort, 'cmid' => $cmid];
            }
        }
        return $out;
    }

    /**
     * The parts of a text that may match: all of it, or the blocks of one language.
     *
     * @param string $text Masked field text.
     * @param string|null $lang Language.
     * @return array[] List of [byte offset of the part, part text].
     */
    private static function ranges(string $text, ?string $lang): array {
        if ($lang === null) {
            return [[0, $text]];
        }
        $ranges = [];
        foreach (mlang::parse($text)->spans as $span) {
            if ($span->kind === 'block' && in_array($lang, $span->langs, true)) {
                $ranges[] = [$span->start + strlen($span->opener), $span->text];
            }
        }
        return $ranges;
    }

    /**
     * Whether the masked text holds the prefilter (inside the language blocks when a language is set).
     *
     * @param string $masked Masked field text.
     * @param string $prefilter Plain substring.
     * @param string|null $lang Language.
     * @return bool
     */
    private static function contains(string $masked, string $prefilter, ?string $lang): bool {
        foreach (self::ranges($masked, $lang) as [, $part]) {
            if (mb_stripos($part, $prefilter) !== false) {
                return true;
            }
        }
        return false;
    }

    /**
     * Matches in a text, as [byte offset in the whole text, byte length].
     *
     * @param string $text Field text.
     * @param string|null $pattern Regex with delimiters, or null for a plain needle.
     * @param string $needle Plain needle.
     * @param string|null $lang Only inside blocks of this language.
     * @return array[]
     */
    private static function matches(string $text, ?string $pattern, string $needle, ?string $lang): array {
        $ranges = self::ranges($text, $lang);
        $found = [];
        foreach ($ranges as [$base, $part]) {
            if ($pattern !== null) {
                $ok = preg_match_all($pattern, $part, $m, PREG_OFFSET_CAPTURE);
                if ($ok === false || preg_last_error() !== PREG_NO_ERROR) {
                    throw new content_exception('invalidrequest', ['what' => 'needle (pattern too complex)']);
                }
                if ($m[0]) {
                    foreach ($m[0] as [$match, $offset]) {
                        if ($match !== '') {
                            $found[] = [$base + $offset, strlen($match)];
                        }
                    }
                }
                continue;
            }
            $pos = 0;
            $length = mb_strlen($part);
            $nlen = mb_strlen($needle);
            while ($pos <= $length - $nlen && ($at = mb_stripos($part, $needle, $pos)) !== false) {
                $found[] = [$base + strlen(mb_substr($part, 0, $at)), strlen(mb_substr($part, $at, $nlen))];
                $pos = $at + max(1, $nlen);
            }
        }
        return $found;
    }

    /**
     * About 80 bytes around a match of the masked text, on UTF-8 boundaries.
     *
     * @param string $text Masked field text.
     * @param int $offset Match offset.
     * @param int $length Match length.
     * @return string
     */
    private static function excerpt(string $text, int $offset, int $length): string {
        $len = strlen($text);
        $start = max(0, $offset - intdiv(max(0, self::EXCERPT - $length), 2));
        $end = min($len, max($start + self::EXCERPT, $offset + $length));
        while ($start > 0 && (ord($text[$start]) & 0xC0) === 0x80) {
            $start--;
        }
        while ($end < $len && (ord($text[$end]) & 0xC0) === 0x80) {
            $end++;
        }
        return substr($text, $start, $end - $start);
    }
}
