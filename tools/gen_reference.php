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
 * Prints the function reference table from db/services.php.
 *
 * Usage: php tools/gen_reference.php          print the table
 *        php tools/gen_reference.php --check  exit 1 when the README block is stale
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('MOODLE_INTERNAL', true);
defined('MOODLE_INTERNAL') || die();

$tick = chr(96);

$root = dirname(__DIR__);
require($root . '/db/services.php');

$lines = ['| function | type | capability | description |', '| --- | --- | --- | --- |'];
foreach ($functions as $name => $def) {
    $cap = $def['capabilities'] === '' ? 'none' : $tick . $def['capabilities'] . $tick;
    $desc = str_replace('|', '\\|', $def['description']);
    $lines[] = '| ' . $tick . $name . $tick . ' | ' . $def['type'] . ' | ' . $cap . ' | ' . $desc . ' |';
}
$table = implode("\n", $lines);

if (!in_array('--check', $argv ?? [])) {
    echo $table . "\n";
    exit(0);
}

$readme = file_get_contents($root . '/README.md');
$ok = preg_match('/<!-- reference:start -->\n(.*?)\n<!-- reference:end -->/s', $readme, $m) && $m[1] === $table;
if (!$ok) {
    fwrite(STDERR, "README.md function reference is stale; run tools/gen_reference.php\n");
    exit(1);
}
echo "README.md function reference is current\n";
exit(0);
