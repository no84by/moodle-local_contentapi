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
 * Map of component:itemtype to resolver.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class registry {
    /** @var array|null Resolver instances or class names, keyed by component:itemtype. Null until first use. */
    private static ?array $map = null;

    /**
     * The shipped resolvers.
     *
     * @return array
     */
    private static function defaults(): array {
        $ns = __NAMESPACE__ . '\\';
        return [
            'mod_page:cm' => $ns . 'mod_page',
            'mod_label:cm' => $ns . 'mod_label',
            'mod_url:cm' => $ns . 'mod_url',
            'mod_assign:cm' => $ns . 'mod_assign',
            'mod_quiz:cm' => $ns . 'mod_quiz',
            'mod_lesson:cm' => $ns . 'mod_lesson',
            'mod_lesson:page' => $ns . 'lesson_page',
            'mod_lesson:answer' => $ns . 'lesson_answer',
            'core_course:section' => $ns . 'course_section',
            'core_course:course' => $ns . 'course',
        ];
    }

    /**
     * Register a resolver.
     *
     * @param string $component Component.
     * @param string $itemtype Item type.
     * @param resolver|string $resolver Instance or class name.
     */
    public static function register(string $component, string $itemtype, $resolver): void {
        self::$map ??= self::defaults();
        self::$map[$component . ':' . $itemtype] = $resolver;
    }

    /**
     * Back to the shipped resolvers (test isolation).
     */
    public static function reset(): void {
        self::$map = self::defaults();
    }

    /**
     * Get the resolver for a component and item type.
     *
     * @param string $component Component.
     * @param string $itemtype Item type.
     * @return resolver
     * @throws content_exception With code invalidfield when none is registered.
     */
    public static function get(string $component, string $itemtype): resolver {
        self::$map ??= self::defaults();
        $key = $component . ':' . $itemtype;
        if (!isset(self::$map[$key])) {
            throw new content_exception('invalidfield', ['what' => $key]);
        }
        if (is_string(self::$map[$key])) {
            self::$map[$key] = new (self::$map[$key])();
        }
        return self::$map[$key];
    }

    /**
     * All resolvers, keyed by component:itemtype.
     *
     * @return resolver[]
     */
    public static function all(): array {
        self::$map ??= self::defaults();
        $out = [];
        foreach (array_keys(self::$map) as $key) {
            [$component, $itemtype] = explode(':', $key, 2);
            $out[$key] = self::get($component, $itemtype);
        }
        return $out;
    }
}
