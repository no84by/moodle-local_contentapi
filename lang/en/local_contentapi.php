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
 * English strings for local_contentapi.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['batchtoolarge'] = 'at most {$a->max} items per call, but {$a->count} were sent; split the list into smaller calls';
$string['conflict'] = 'The text changed since you read it (current hash {$a->hash}). Read it again, then retry with the new hash.';
$string['contentapi:purgerevisions'] = 'Purge Content API revisions';
$string['contentapi:read'] = 'Read course content through the Content API';
$string['contentapi:undo'] = 'Undo Content API changes';
$string['contentapi:viewrevisions'] = 'View Content API revisions';
$string['contentapi:write'] = 'Write course content through the Content API';
$string['hashrequired'] = 'This site requires the hash of the text you read. Read the field first and send its hash as the expected hash.';
$string['invalidfield'] = 'There is nothing to read or write called {$a->what}. Check the item type and field name.';
$string['invaliditemtypes'] = 'Unknown item types: {$a->unknown}. Valid item types: {$a->valid}.';
$string['invalidjson'] = 'The value is not valid JSON.';
$string['invalidmaskline'] = 'Line {$a} is not a valid regular expression.';
$string['invalidpattern'] = 'A pattern in the plugin settings (a named redaction or a mask pattern) is not a valid regular expression, so nothing was done. Ask an administrator to fix the setting.';
$string['invalidrequest'] = 'The request is not valid: check "{$a->what}" and send it again.';
$string['invalidvalue'] = 'The value for {$a->field} was refused: {$a->detail} Fix the value and retry.';
$string['itemfailed'] = 'items[{$a->index}]: {$a->reason}';
$string['itemnotfound'] = 'there is no such item for this component and item type (check the id)';
$string['itemunavailable'] = 'there is no item with this id that you may read (check the id and your permissions)';
$string['itemunreadable'] = 'the item cannot be read';
$string['locktimeout'] = 'Another write to this field is in progress. Wait a few seconds, read the field again, then retry.';
$string['maskpatterns'] = 'Mask patterns';
$string['maskpatterns_desc'] = 'One regular expression per line, written without delimiters (each is used as ~pattern~u, case-sensitive unless it starts with (?i)). Matches are masked in API output. A line that is not a valid expression is refused when you save, and if one is ever found invalid at read time every read and search is refused.';
$string['maxbatch'] = 'Maximum batch size';
$string['maxbatch_desc'] = 'Maximum number of items in one get_fields or update_fields call (1 to 200, default 50). A larger call is refused with a message naming the limit.';
$string['maxtextbytes'] = 'Maximum text size (bytes)';
$string['maxtextbytes_desc'] = 'Maximum size of a single text value written through the API.';
$string['mlang_emptyother'] = 'The {mlang other} block at byte {$a->offset} is empty. Repair the field with a whole-field write, or in the editor, then retry.';
$string['mlang_nested'] = 'Nested {mlang} block at byte {$a->offset}. Repair the field with a whole-field write, or in the editor, then retry.';
$string['mlang_nomlangblocks'] = 'This field has no {mlang} blocks. Write the whole field, or ask for the existing text to be kept as the "other" block.';
$string['mlang_unbalanced'] = 'Unclosed {mlang} block at byte {$a->offset}. Repair the field with a whole-field write, or in the editor, then retry.';
$string['mlangemptyother'] = 'The {mlang other} block at byte {$a->offset} is empty. Repair the field with a whole-field write, or in the editor, then retry.';
$string['mlangnested'] = 'Nested {mlang} block at byte {$a->offset}. Repair the field with a whole-field write, or in the editor, then retry.';
$string['mlangunbalanced'] = 'Unclosed or stray {mlang} tag at byte {$a->offset}. Repair the field with a whole-field write, or in the editor, then retry.';
$string['nocapability'] = 'You may not do this. You need the Content API permission in the course and, to change text, the normal edit permission on the item.';
$string['nomlangblocks'] = 'This field has no {mlang} blocks. Write the whole field, or set createother to keep the existing text as the "other" block.';
$string['notattempted'] = 'Not attempted: an earlier item in this call failed.';
$string['nothingtoundo'] = 'Nothing to undo: your newest call was an undo or changed nothing. Name the batch with undo_batch (the batchid from the write result).';
$string['notwritablecourse'] = 'This item is not in a course the API may write to. An administrator lists the writable courses in the plugin settings.';
$string['pluginname'] = 'Content API';
$string['privacy:metadata:local_contentapi_revision'] = 'Revisions of course text changed through the Content API.';
$string['privacy:metadata:local_contentapi_revision:newtext'] = 'The text after the change.';
$string['privacy:metadata:local_contentapi_revision:oldtext'] = 'The text before the change.';
$string['privacy:metadata:local_contentapi_revision:pointers'] = 'References to the changed item, which may include text from it.';
$string['privacy:metadata:local_contentapi_revision:reason'] = 'The reason given for the change.';
$string['privacy:metadata:local_contentapi_revision:timecreated'] = 'When the change was made.';
$string['privacy:metadata:local_contentapi_revision:userid'] = 'The user who made the change.';
$string['privacy:metadata:preference:lastbatch'] = 'The batch id of the user\'s newest Content API call, kept so that undo_last never undoes the wrong batch.';
$string['privacy:path:revisions'] = 'Content API revisions';
$string['privacy:preference:lastbatch'] = 'Batch id of your newest Content API call';
$string['redactions'] = 'Named redactions';
$string['redactions_desc'] = 'JSON object of named redactions.';
$string['requireexpectedhash'] = 'Require expected hash';
$string['requireexpectedhash_desc'] = 'When enabled, every write must carry the hash of the content it replaces.';
$string['retentiondays'] = 'Revision retention (days)';
$string['retentiondays_desc'] = 'Revisions older than this many days are purged.';
$string['taskprunerevisions'] = 'Prune old Content API revisions';
$string['tokenintext'] = 'The text contains something that looks like a web service token at byte {$a->offset}. Remove it and retry.';
$string['toolarge'] = 'The text is {$a->size} {$a->unit} long and the limit is {$a->max} {$a->unit}. Shorten it and retry.';
$string['undoalreadydone'] = 'This revision was already undone, so nothing was changed.';
$string['undoredacted'] = 'This change was a redaction or came before one on the same field, and the text is not stored any more, so it cannot be undone.';
$string['unitbytes'] = 'bytes';
$string['unitchars'] = 'characters';
$string['unknownredaction'] = 'There is no redaction with that name. Check the names in the plugin settings.';
$string['writablecourses'] = 'Writable courses';
$string['writablecourses_desc'] = 'Comma-separated course ids that the API may write to. Empty means no course is writable.';
$string['writedryrun'] = 'Dry run: the write is valid and nothing was changed.';
$string['writefailed'] = 'The write failed and was rolled back. Nothing was changed.';
$string['writeok'] = 'The text was written.';
$string['writeskipped'] = 'Nothing matched, so nothing was changed.';
$string['writewarnaftercommit'] = 'The text was saved, but the cache or event refresh failed: {$a}. Purge the caches.';
