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

/**
 * Tests for the keyed content hashes.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\local_contentapi\local\hash::class)]
final class hash_test extends \advanced_testcase {
    public function test_same_input_same_hash_and_shape(): void {
        $this->resetAfterTest();
        $a = hash::field('text', FORMAT_HTML);
        $this->assertSame($a, hash::field('text', FORMAT_HTML));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{40}$/', $a);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{40}$/', hash::block('x'));
        $this->assertNotSame($a, hash::field('text', FORMAT_PLAIN));
        $this->assertNotSame($a, sha1(FORMAT_HTML . "\0text"));
        $this->assertNotSame(hash::block('x'), sha1('x'));
    }

    public function test_key_is_generated_once_and_changes_the_hash(): void {
        $this->resetAfterTest();
        unset_config('hashkey', 'local_contentapi');
        $first = hash::field('text', FORMAT_HTML);
        $key = get_config('local_contentapi', 'hashkey');
        $this->assertSame(64, strlen((string) $key));
        $this->assertSame($first, hash::field('text', FORMAT_HTML));
        $this->assertSame($key, get_config('local_contentapi', 'hashkey'));
        set_config('hashkey', str_repeat('k', 64), 'local_contentapi');
        $this->assertNotSame($first, hash::field('text', FORMAT_HTML));
        $this->assertNotSame(hash::block('x'), hash_hmac('sha1', 'x', 'other'));
    }
}
