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

/**
 * Upgrade steps for local_contentapi.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade the plugin.
 *
 * @param int $oldversion The version we are upgrading from.
 * @return bool
 */
function xmldb_local_contentapi_upgrade($oldversion) {
    // Upgrade steps follow, oldest first.

    if ($oldversion < 2026102701) {
        // Sites installed before the install step existed get their per-site hash key now.
        $key = get_config('local_contentapi', 'hashkey');
        if (!is_string($key) || $key === '') {
            set_config('hashkey', random_string(64), 'local_contentapi');
        }
        upgrade_plugin_savepoint(true, 2026102701, 'local', 'contentapi');
    }

    if ($oldversion < 2026102702) {
        // No schema change. The version bump makes Moodle re-read db/services.php (file flags, descriptions).
        upgrade_plugin_savepoint(true, 2026102702, 'local', 'contentapi');
    }

    return true;
}
