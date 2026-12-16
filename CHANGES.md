# Changes

## 0.1.0 (unreleased)

Targets Moodle 5.3 (PHP 8.3+).

Functions (web service `local_contentapi_service`, disabled and restricted by default):

- Read: `get_course_map`, `get_fields`, `search_text`, `get_lesson`, `get_revisions`, `get_revision`, `mlang_inspect`.
- Write: `update_fields`, `undo_batch`, `undo_last`, `rollback`, `purge_revisions`, `purge_course_cache`.

Safety controls: writable-course scope, capabilities per function, per-field lock,
keyed content hashes with an expected-hash check, a revision for every change with
undo and rollback, retention, batch and text-size limits, masked text, redaction by
name, no tokens in responses, returned text flagged as content rather than instructions.

Behaviour worth knowing:

- `mlang_inspect` returns no block hashes, refuses text over `maxtextbytes` and, when an item is named, needs
  the read capability there. A dry run returns no new hash.
- A redaction also strips the text of every earlier revision of the same field (hashes stay); those revisions
  cannot be rolled back.
- After a write with files, `newhash`/`newtext` and the revision carry what Moodle stored (file links rewritten).
- `undo_last` never undoes an undo or a batch already undone, and does nothing when the caller's newest call
  changed nothing; it reports `sourcebatchid`. Prefer `undo_batch` with the `batchid` of the write.
- `maxbatch` (default 50, at most 200) caps `get_fields` and `update_fields` alike; the error names the limit
  and the count sent, and a bad item in a read is named (`items[n]`).
- `maskpatterns` is validated on save and fails closed (`invalidpattern`) if an invalid line is ever found.
- `search_text` refuses unknown `itemtypes`; `format` and `draftitemid` are validated; the lesson page title is
  checked like other names; "not <language>" availability is no longer reported as a language restriction.
- The capabilities `audit` and `writesettings` were removed (nothing used them).

Known limitations:

- File transfer (`files[]` download, `draftitemid` uploads) needs `downloadfiles` and `uploadfiles` ON on the
  external service. The plugin ships them OFF: turning them on gives the token's user raw file access to every
  course they can see, outside the plugin's course scope and masking. Enable only on a service whose user is
  scoped accordingly; a scoped file door inside the plugin is planned for v0.2.
- Not fixed in 0.1.0, to do in 0.1.x: a dry run of a redaction is not covered by a test; an undo of a revision
  whose format is the legacy wiki format is refused (format allow-list); an unknown field in `get_fields` is
  reported without the `items[n]` index; on writes a missing id (`invalidrequest`) and an existing item in
  another course (`notwritablecourse`) can still be told apart.
