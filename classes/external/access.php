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

namespace local_contentapi\external;

use core_external\external_api;
use core_external\restricted_context_exception;
use local_contentapi\local\content_exception;

/**
 * Capability checks shared by the read functions.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class access {
    /**
     * Require a capability in a context.
     *
     * @param \context $context Context.
     * @param string $capability Capability.
     * @throws content_exception With code nocapability.
     */
    public static function require(\context $context, string $capability): void {
        if (!has_capability($capability, $context)) {
            throw new content_exception('nocapability');
        }
        external_api::validate_context($context);
    }

    /**
     * Run a read of one named item. Every reason the item cannot be read (missing, wrong type, hidden, no
     * permission) gives the same message, so the answer does not tell which ids exist.
     *
     * @param int $index Position of the item in the call.
     * @param callable $read Does the read and returns its result.
     * @return mixed
     * @throws content_exception With code invalidrequest naming the item; other refusals pass through.
     */
    public static function read_item(int $index, callable $read) {
        try {
            return $read();
        } catch (content_exception $e) {
            if ($e->errorcode !== 'nocapability') {
                // Unknown field and similar refusals already say what is wrong.
                throw $e;
            }
            $reason = get_string('itemunavailable', 'local_contentapi');
        } catch (\dml_missing_record_exception | \required_capability_exception | \require_login_exception $e) {
            $reason = get_string('itemunavailable', 'local_contentapi');
        } catch (restricted_context_exception $e) {
            $reason = get_string('itemunavailable', 'local_contentapi');
        } catch (\moodle_exception $e) {
            $reason = get_string('itemunreadable', 'local_contentapi');
        }
        throw new content_exception('invalidrequest', [
            'what' => get_string('itemfailed', 'local_contentapi', (object) ['index' => $index, 'reason' => $reason]),
        ]);
    }

    /**
     * Require the read capability in a context.
     *
     * @param \context $context Context.
     */
    public static function require_read(\context $context): void {
        self::require($context, 'local/contentapi:read');
    }
}
