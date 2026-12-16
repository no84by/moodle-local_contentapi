# Client setups

Two ways to call the plugin's 13 functions were checked (a third was not installed) against a Moodle 5.3 test site
(plugin 0.1.0, service with the 13 `local_contentapi_*` functions, `requireexpectedhash`
on, a short list of writable courses). Every write below was undone; the fields were back to
their original hashes at the end and `get_revisions` shows each undo.

| client | state | tools |
| --- | --- | --- |
| [`moodle-content-mcp`](https://github.com/no84by/moodle-content-mcp) (MIT) | proven | 16 |
| plain web service REST (what the upstream `ws_raw` tool does) | proven | any function |
| `onbirdev/moodle-webservice_mcp` (server-side plugin) | not installed, not needed | - |

## Licences (checked 27.10.2026)

- `MarcosNahuel/moodle-mcp`, the base of the fork: MIT (GitHub licence API, `spdx_id` MIT). The fork keeps the
  MIT text and both copyright lines.
- `onbirdev/moodle-webservice_mcp`: GitHub reports no licence and the repository has no LICENSE file; the PHP
  file headers say GPL v3 or later. The fork plus plain REST cover everything the plugin needs, so it is neither
  installed nor needed. Nothing was run for it.

## 1. The fork (`moodle-content-mcp`)

Configuration is environment only: `MOODLE_URL` and `MOODLE_WS_TOKEN` (add `MOODLE_ALLOW_INSECURE=true` for a
plain `http://` test site). The token never goes on a command line. Example `.mcp.json` entry that keeps it
off argv, with the values in a `0600` file:

```json
{
  "mcpServers": {
    "moodle-content": {
      "command": "sh",
      "args": ["-c", "set -a; . \"$HOME/.config/moodle-contentapi/site.env\"; set +a; exec node /path/to/moodle-content-mcp/dist/index.js"]
    }
  }
}
```

`site.env` holds `MOODLE_URL=...`, `MOODLE_WS_TOKEN=...` (one per line, mode `0600`).

Proof method: the server was started over stdio exactly as that entry does and driven with JSON-RPC
(`initialize`, `tools/list`, `tools/call`) from a script. This proves the server and the plugin; no interactive UI was driven.

Results on the test site:

- `tools/list`: 16 tools: `get_course_map, get_fields, search_text, get_lesson, get_revisions, get_revision,
  mlang_inspect, update_fields, undo_batch, undo_last, rollback, purge_revisions, purge_course_cache,
  upload_file, new_module, download_file`. Nothing missing against the spec. `ws_raw` is deliberately not
  registered (a raw call would skip the hash, reason and undo controls).
- `get_fields`: `{"data":[{component, itemtype, itemid, field, text, format, hash, blocks:[{langs, hash}],
  shared, languages, problems, files, courseid, sectionid, viewurl, timemodified, displayname}]}`. The rows are
  under `data`. `text` is returned after the site's mask patterns; the test site had none configured, so masking was
  not exercised.
- `update_fields` without `expectedhash`: refused by the fork before any call, tool error "Item 0 has no
  expectedhash. Call get_fields first ...".
- Language write: `update_fields` with `mode: "lang"`, `lang: "ro"`. **The `expectedhash` of a lang write is the
  hash of that language's block** (`blocks[].hash`), not the field `hash`; the field hash gives a `conflict`
  whose `currenthash` is the block hash. With the block hash: `results[0]` `status: "ok"`, `revisionid`,
  `newhash`. `undo_last` then returned `status: "ok"` with `sourcerevisionid` = the written revision and
  `newhash` equal to the original field hash; a following `get_fields` gave identical text and hash.
- Batch of two with a refused first item (`stoponerror: false`; the default `true` would skip the second item):
  - item 0 in a course outside `writablecourses` (mode replace): `results[0]` `status: "refused"`,
    `code: "notwritablecourse"`; item 1 a valid lang write: `results[1]` `status: "ok"`. `undo_last` undid
    the batch; the field hash was the original again.
  - item 0 with a stale `expectedhash`: `results[0]` `status: "conflict"`, `code: "conflict"`, `currenthash`
    set; `results[1]` `status: "ok"`.
  - The result envelope is `{batchid, results[]}` with no `data` wrapper, plus a plain-text summary in a
    second content block. `undo_last` undoes only the newest batch: undo each batch before starting the next.
- `get_revisions` (`filter.courseid`) lists every write and every undo (`mode: "replace"` for an undo, the
  original row gets `undoneby`).
- `new_module`: sends the 5.3 parameters; see "new_module on 5.3".

## 2. Plain web service REST (`ws_raw`)

The fork does not expose `ws_raw`. The same calls were made as plain REST posts
(`/webservice/rest/server.php`, `wsfunction=local_contentapi_*`, `moodlewsrestformat=json`), the equivalent
of the upstream `ws_raw` tool. Nested parameters are form keys: `items[0][component]=core_course`,
`items[0][expectedhash]=...`, `filter[courseid]=<courseid>`.

The plugin's controls behave the same as through the fork, because they live on the server:

| check | result |
| --- | --- |
| `get_fields` | same rows under `data` |
| `update_fields` item without `expectedhash` | **server** refusal: `results[0]` `status: "refused"`, `code: "hashrequired"` (the fork stops this earlier with a tool error) |
| lang write + `undo_last` | `ok` / `ok`, hash back to the original |
| batch, first item outside `writablecourses` | `results[0]` `refused` `notwritablecourse`, `results[1]` `ok`; `undo_last` restores |
| batch, first item stale hash | `results[0]` `conflict`, `results[1]` `ok` |

Differences from the fork: no client-side hash check, no plain-text summary block, no `undo_last` helper tool (call `local_contentapi_undo_last` yourself), files (draft uploads and downloads) are
the caller's job, and the caller must encode nested parameters itself. Booleans were sent as `0` or `1`.
A server error (for example a course that does not exist) comes back as `{"exception", "errorcode",
"message"}` with HTTP 200.

## 3. `webservice_mcp`

Not installed and not needed (see Licences). Nothing was proven for it.

## new_module on 5.3

`core_courseformat_new_module` on Moodle 5.3 takes:

| parameter | type | note |
| --- | --- | --- |
| `courseid` | int | required |
| `modname` | alphanumext | required; the module must support quick creation |
| `targetsectionid` | int | required; the section **id** (`sectionid` of `get_course_map`), not the section number |
| `targetcmid` | int | optional; place before this module |

It returns one string: the encoded course-state update (JSON array of `{name, action, fields}` entries), not a
`cmid`. Of the core activities only `subsection` supports quick creation (`label`, `page`, `url` and `folder`
fail with "Module X does not support quick creation"). Working call, followed by
`core_course_delete_modules` (`cmids[0]=<cmid>`, read from `get_course_map` before and after) to clean up:

```
wsfunction=core_courseformat_new_module  courseid=<courseid>  modname=subsection  targetsectionid=<sectionid>
```

## Behaviour of the fork's `new_module`

1. It sends `courseid`, `modname`, `targetsectionid` (and `targetcmid` when given), the parameters 5.3 expects.
2. 5.3 answers with an encoded course-state string, not a `cmid`. The fork parses a `cmid` out of that string
   only for an entry that creates the module; when it cannot find one it returns `cmid: null`, and the module is
   found in `get_course_map`.
3. Only `subsection` supports quick creation.

## Notes for agents

1. The `expectedhash` of a lang write is the block hash (`blocks[].hash`) from `get_fields`, not the field hash.
2. There is no tool for module deletion; clean-up of a created module needs `core_course_delete_modules`
   outside the tool set.
3. A call carries at most `maxbatch` items (default 50); a longer list is refused with a message that names the
   limit, so split it.
4. Prefer `undo_batch` with the `batchid` of the write; `undo_last` does nothing after an undo or a call that
   changed nothing.
