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

use local_contentapi\local\resolver\fieldvalue;
use local_contentapi\local\resolver\item;
use local_contentapi\local\resolver\registry;
use local_contentapi\local\resolver\resolver;

/**
 * The one write door: scope, capability, lock, read and hash, validate, revision, write, commit.
 *
 * @package    local_contentapi
 * @copyright 2026 no84by
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class writer {
    /** @var int Seconds to wait for the per-field lock. */
    public static int $locktimeout = 10;

    /** @var string Splits text into plain segments (even indexes) and tags or file tokens (odd indexes). */
    private const SPLIT = '/(<[^>]*>|@@PLUGINFILE@@[^\s"\'<>]*)/';

    /**
     * Constructor.
     *
     * @param string $batchid Batch id shared by the writes of one call.
     * @param bool $dryrun Validate and report, change nothing.
     */
    public function __construct(
        /** @var string Batch id. */
        private string $batchid,
        /** @var bool Dry run. */
        private bool $dryrun
    ) {
    }

    /**
     * New batch id (UUID v4).
     *
     * @return string
     */
    public static function new_batchid(): string {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }

    /**
     * Perform one write. Refusals come back as a result, never as an exception.
     *
     * @param write_request $r The request.
     * @return write_result
     */
    public function write(write_request $r): write_result {
        $result = new write_result();
        try {
            $this->run($r, $result);
        } catch (content_exception $e) {
            $result->status = in_array($e->errorcode, ['conflict', 'locktimeout'], true) ? 'conflict' : 'refused';
            $result->code = $e->errorcode;
            $result->message = $e->getMessage();
            $result->revisionid = null;
            $result->newhash = null;
            $result->newtext = null;
            if ($e->errorcode === 'conflict') {
                $result->currenthash = $e->a->hash ?? null;
            }
        } catch (\Throwable $e) {
            debugging('local_contentapi write failed: ' . $e->getMessage() . ' ' . $e->getTraceAsString(), DEBUG_DEVELOPER);
            $result->status = 'error';
            $result->code = 'writefailed';
            $result->message = get_string('writefailed', 'local_contentapi');
            $result->revisionid = null;
            $result->newhash = null;
            $result->newtext = null;
        }
        return $result;
    }

    /**
     * The steps of the door.
     *
     * @param write_request $r Request.
     * @param write_result $result Result to fill.
     */
    private function run(write_request $r, write_result $result): void {
        // A broken mask pattern setting refuses the write before anything changes (the result is masked on the way out).
        mask::assert_valid();
        $resolver = registry::get($r->component, $r->itemtype);
        $fields = $resolver->fields();
        if (!isset($fields[$r->field])) {
            throw new content_exception('invalidfield', ['what' => $r->field]);
        }
        $this->check_request($r, $fields[$r->field]);
        try {
            $item = $resolver->load($r->itemid);
        } catch (\dml_missing_record_exception $e) {
            throw new content_exception('invalidrequest', ['what' => get_string('itemnotfound', 'local_contentapi')]);
        }

        // 1. Scope: from the item, never from the caller.
        $writable = array_filter(array_map('intval', explode(',', (string) get_config('local_contentapi', 'writablecourses'))));
        if ($item->courseid <= 0 || !in_array((int) $item->courseid, $writable, true)) {
            throw new content_exception('notwritablecourse');
        }

        // 2. Capability: the API one in the course and the native one on the item.
        try {
            \core_external\external_api::validate_context($item->context);
        } catch (\required_capability_exception | \require_login_exception | \core_external\restricted_context_exception $e) {
            throw new content_exception('nocapability');
        }
        if (!has_capability('local/contentapi:write', $item->context)) {
            throw new content_exception('nocapability');
        }
        foreach ((array) $resolver->native_capability($r->field) as $cap) {
            if (!has_capability($cap, $item->context)) {
                throw new content_exception('nocapability');
            }
        }

        // Item metadata is only reported once scope and capabilities have passed.
        $result->viewurl = $item->viewurl;
        $result->courseid = (int) $item->courseid;
        $result->displayname = $item->displayname;
        $result->coursename = format_string(get_course($item->courseid)->fullname, true, ['context' => $item->context]);

        // 3. Lock.
        $key = "local_contentapi:{$r->component}:{$r->itemtype}:{$r->itemid}:{$r->field}";
        $lock = \core\lock\lock_config::get_lock_factory('local_contentapi')->get_lock($key, self::$locktimeout);
        if (!$lock) {
            throw new content_exception('locktimeout');
        }
        try {
            $this->locked($r, $result, $resolver, $item, $fields[$r->field]);
        } finally {
            $lock->release();
        }
        if ($result->status === 'ok' && !$this->dryrun) {
            try {
                $resolver->after_commit($item, $r->field);
            } catch (\Throwable $e) {
                // The write has committed; report the follow-up failure as a warning only.
                debugging('local_contentapi after_commit failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
                $result->warnings[] = get_string('writewarnaftercommit', 'local_contentapi', $e->getMessage());
            }
        }
    }

    /**
     * Everything that happens while the lock is held.
     *
     * @param write_request $r Request.
     * @param write_result $result Result.
     * @param resolver $resolver Resolver.
     * @param item $item Item.
     * @param array $fielddef Field definition.
     */
    private function locked(write_request $r, write_result $result, resolver $resolver, item $item, array $fielddef): void {
        global $DB, $USER;

        // 4. Read and hash.
        $current = $resolver->read($item, $r->field);
        $curhash = $current->hash();
        $pointers = null;
        $matches = 0;
        $parse = null;

        if ($r->mode === 'lang') {
            $parse = mlang::parse($current->text);
            if ($parse->problems) {
                // Force never lets a language write through broken current text.
                $this->throw_mlang($parse->problems[0]['code'], $parse->problems[0]['offset']);
            }
            // A missing block means the caller must prove it saw the whole field.
            $comparehash = $parse->block_hash($r->lang) ?? $curhash;
        } else {
            $comparehash = $curhash;
        }
        if ($r->expectedhash === null) {
            if (get_config('local_contentapi', 'requireexpectedhash')) {
                throw new content_exception('hashrequired');
            }
        } else if (!hash_equals($comparehash, strtolower($r->expectedhash))) {
            throw new content_exception('conflict', ['hash' => $comparehash]);
        }

        // 5. Validate and build the new value.
        $format = $r->format ?? $current->format;
        if ($r->mode === 'redact') {
            [$newtext, $matches, $pointers] = $this->redact($current->text, $r->redaction);
            if ($matches === 0) {
                $result->status = 'skipped';
                $result->message = get_string('writeskipped', 'local_contentapi');
                return;
            }
            $format = $current->format;
        } else {
            $this->check_token($r->text);
            if ($r->mode === 'replace') {
                $newtext = $r->text;
            } else {
                try {
                    $newtext = $parse->with_block($r->lang, $r->text, $r->createother);
                } catch (mlang_exception $e) {
                    $this->throw_mlang($e->errorcode, (int) $e->a->offset);
                }
                $format = $current->format;
            }
        }
        // Validate the result, whatever the mode.
        $this->check_size($newtext, $fielddef);
        if ($r->mode !== 'redact' || count(mlang::parse($current->text)->problems) === 0) {
            $resultproblems = mlang::parse($newtext)->problems;
            if ($resultproblems && !($r->mode === 'replace' && $r->force)) {
                $this->throw_mlang($resultproblems[0]['code'], $resultproblems[0]['offset']);
            }
        }
        $new = new fieldvalue($newtext, $format);
        $result->newtext = $r->mode === 'redact' ? null : $newtext;
        $result->matches = $matches;

        if ($this->dryrun) {
            // No hash on a dry run: a hash of caller-chosen text would be a free guess-testing oracle.
            $result->newhash = null;
            $result->message = get_string('writedryrun', 'local_contentapi');
            return;
        }

        // 6 and 7. Revision row and the resolver write in one transaction.
        $redacted = $r->mode === 'redact';
        $transaction = $DB->start_delegated_transaction();
        try {
            $result->revisionid = revision::record((object) [
                'batchid' => $this->batchid,
                'component' => $r->component,
                'itemtype' => $r->itemtype,
                'itemid' => $r->itemid,
                'courseid' => $item->courseid,
                'field' => $r->field,
                'mode' => $r->mode,
                'lang' => $r->mode === 'lang' ? strtolower($r->lang) : null,
                'oldtext' => $redacted ? null : $current->text,
                'oldformat' => $current->format,
                'newtext' => $redacted ? null : $newtext,
                'newformat' => $format,
                'oldhash' => $curhash,
                'newhash' => $new->hash(),
                'redacted' => $redacted ? 1 : 0,
                'pointers' => $pointers === null ? null : json_encode($pointers),
                'userid' => $USER->id,
                'timecreated' => time(),
                'reason' => \core_text::substr($r->reason, 0, 255),
            ]);
            $resolver->write($item, $r->field, $new, $r->draftitemid);
            // What Moodle stored may differ from what we sent (draft file URLs become @@PLUGINFILE@@ tokens):
            // the revision and the result carry the stored value, so the hash we return is the one a read gives.
            $stored = $resolver->read($item, $r->field);
            $storedhash = $stored->hash();
            if ($storedhash !== $new->hash()) {
                revision::set_new($result->revisionid, $redacted ? null : $stored->text, $stored->format, $storedhash);
                $newtext = $stored->text;
            }
            $result->newtext = $redacted ? null : $newtext;
            $result->newhash = $r->mode === 'lang'
                ? (mlang::parse($stored->text)->block_hash($r->lang) ?? hash::block($r->text))
                : $storedhash;
            if ($redacted) {
                // The secret must not survive in the text of earlier revisions of this field.
                revision::redact_earlier($result->revisionid);
            }
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            try {
                $transaction->rollback($e);
            } catch (\Throwable $rethrown) {
                $result->revisionid = null;
                throw $rethrown;
            }
        }
        $result->message = get_string('writeok', 'local_contentapi');
    }

    /**
     * Refuse a malformed request.
     *
     * @param write_request $r Request.
     * @param array $fielddef Field definition.
     * @throws content_exception With code invalidrequest.
     */
    private function check_request(write_request $r, array $fielddef): void {
        $formats = [(int) FORMAT_MOODLE, (int) FORMAT_HTML, (int) FORMAT_PLAIN, (int) FORMAT_MARKDOWN];
        if ($r->format !== null && !in_array((int) $r->format, $formats, true)) {
            throw new content_exception('invalidrequest', ['what' => 'format']);
        }
        if ($r->draftitemid !== null && empty($fielddef['filearea'])) {
            throw new content_exception('invalidrequest', ['what' => 'draftitemid (this field has no file area)']);
        }
        if ($r->reason === '' || strlen($r->reason) > 255) {
            throw new content_exception('invalidrequest', ['what' => 'reason (1 to 255 bytes)']);
        }
        if (!in_array($r->mode, ['replace', 'lang', 'redact'], true)) {
            throw new content_exception('invalidrequest', ['what' => 'mode']);
        }
        if ($r->mode !== 'redact' && $r->text === null) {
            throw new content_exception('invalidrequest', ['what' => 'text']);
        }
        if ($r->mode === 'redact' && ($r->redaction === null || $r->redaction === '')) {
            throw new content_exception('invalidrequest', ['what' => 'redaction']);
        }
        if ($r->mode === 'lang') {
            $r->lang = strtolower((string) $r->lang);
            if ($r->lang !== 'other' && !preg_match('/^[a-z]{2,8}(_[a-z0-9]{1,8})*$/', $r->lang)) {
                throw new content_exception('invalidrequest', ['what' => 'lang']);
            }
        }
    }

    /**
     * Refuse a result that is too large.
     *
     * @param string $text Resulting field text.
     * @param array $fielddef Field definition.
     * @throws content_exception
     */
    private function check_size(string $text, array $fielddef): void {
        $max = (int) get_config('local_contentapi', 'maxtextbytes');
        if ($max > 0 && strlen($text) > $max) {
            throw new content_exception('toolarge', [
                'max' => $max,
                'size' => strlen($text),
                'unit' => get_string('unitbytes', 'local_contentapi'),
            ]);
        }
        if (!empty($fielddef['maxlength']) && \core_text::strlen($text) > $fielddef['maxlength']) {
            throw new content_exception('toolarge', [
                'max' => $fielddef['maxlength'],
                'size' => \core_text::strlen($text),
                'unit' => get_string('unitchars', 'local_contentapi'),
            ]);
        }
    }

    /**
     * Refuse new text that carries a web service token.
     *
     * @param string $text New text.
     * @throws content_exception
     */
    private function check_token(string $text): void {
        if (preg_match('~wstoken=|token=|webservice/pluginfile\.php~i', $text, $m, PREG_OFFSET_CAPTURE)) {
            throw new content_exception('tokenintext', ['offset' => $m[0][1]]);
        }
    }

    /**
     * Convert an mlang problem into a content exception.
     *
     * @param string $code Problem code from the mlang parser.
     * @param int $offset Byte offset.
     * @throws content_exception
     */
    private function throw_mlang(string $code, int $offset): void {
        $map = ['nested' => 'mlangnested', 'nomlangblocks' => 'nomlangblocks', 'emptyother' => 'mlangemptyother'];
        throw new content_exception($map[$code] ?? 'mlangunbalanced', ['offset' => $offset]);
    }

    /**
     * Apply a named redaction outside tags and file tokens.
     *
     * @param string $text Current text.
     * @param string|null $name Name in the redactions setting.
     * @return array [new text, match count, list of match byte offsets]
     * @throws content_exception
     */
    private function redact(string $text, ?string $name): array {
        $all = json_decode((string) get_config('local_contentapi', 'redactions'), true);
        if ($name === null || !is_array($all) || !isset($all[$name]) || !is_array($all[$name])) {
            throw new content_exception('unknownredaction');
        }
        $pattern = (string) ($all[$name]['pattern'] ?? '');
        $replacement = (string) ($all[$name]['replacement'] ?? '');
        if ($pattern === '' || @preg_match($pattern, '') === false) {
            throw new content_exception('invalidpattern');
        }
        $out = '';
        $offset = 0;
        $count = 0;
        $pointers = [];
        foreach (preg_split(self::SPLIT, $text, -1, PREG_SPLIT_DELIM_CAPTURE) as $i => $part) {
            $len = strlen($part);
            if ($i % 2 === 0 && $part !== '') {
                $n = @preg_match_all($pattern, $part, $m, PREG_OFFSET_CAPTURE);
                $replaced = $n === false ? null : preg_replace($pattern, $replacement, $part);
                if ($n === false || $replaced === null) {
                    throw new content_exception('invalidpattern');
                }
                foreach ($m[0] as $hit) {
                    $pointers[] = $offset + $hit[1];
                }
                $count += $n;
                $part = $replaced;
            }
            $out .= $part;
            $offset += $len;
        }
        return [$out, $count, $pointers];
    }
}
