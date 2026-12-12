# MCP Loop development verification

The historical checkpoints below are retained for traceability. The final
3.1.0 candidate verification at the end supersedes their remaining-work lists.

Date: 2026-12-11 (Asia/Tokyo)

## Status

Local implementation only, on `feature/mcp-loop-writes`, based on public 3.0.8
(`b2ba44d7a682430990ed30e6f6d649b26c06a40f`). No version bump, commit, push,
Release, WordPress.org change or existing-site deployment was performed.
The separate historical prototype checkout was not changed.

This is a draft-writing foundation, not a completed end-user MCP connection
feature. Exposure is disabled by default. See [the operation contract](MCP-LOOP-WRITES.md).

## Environment

- Disposable WordPress 7.1, PHP 8.3.36, MySQL 8.4.9, InnoDB.
- Official MCP Adapter 0.7.1; `wp plugin verify-checksums mcp-adapter --strict`
  passed against WordPress.org checksums.
- Playwright with local Google Chrome, Classic and Block editors.
- Desktop/tablet/mobile layout checks at 1440, 820 and 375 pixels.
- Dedicated test administrator and temporary author/application-password fixtures.
- Loopback HTTP only; this does not verify a production HTTPS/proxy/OAuth setup.

## Results

| Check | Result |
| --- | --- |
| MCP service/abilities with explicit exposure | 68 checks passed |
| Same suite with default private exposure | 66 checks passed |
| Classic/Block browser suites and HTTP MCP | 29 reported checks passed |
| Existing Box PHP regression suite | 22 checks passed |
| Empty URL regression suite | 17 checks passed |
| Existing WYSIWYG lifecycle unit suite | 6 tests passed |
| PHP syntax | All 71 PHP files passed |
| JavaScript syntax | All JS/CJS files in assets/js and tests passed |
| Missing Abilities API bootstrap guard | Passed |
| Whitespace/diff check | Passed |

The Loop suite covers partial scalar edits, three-level nesting, parent moves
followed by child additions, explicit deletion, empty optional Loops, same-batch
new-row references, limits, required/conditional rules, duplicate names,
role/group isolation, stale revisions/references, and denied published/anonymous
writes. Untouched values and metadata IDs are compared with the original records.

Injected insert/reorder SQL failures roll back. Non-InnoDB storage and an existing
outer transaction fail closed. An independent PHP process waits for the write
guard and then rejects its stale revision. Invalid front-end input retains its
original revision when redisplayed, rather than accepting another writer's edit.

Browser tests exercise existing Box and Loop controls, ordinary field types,
rich text, choices, date, horizontal/accordion/conditional groups, gallery
reordering, file removal and media dialogs. Both editors reject a stale form
after an AI edit, show a visible error, save successfully after reload, and allow
another save from the same screen. AI changes and rich text remain intact.

The authenticated HTTP test initializes the Adapter, lists tools, reads values,
validates and saves a nested field, and verifies the value through `CFS()->get()`.
An anonymous request is denied. No real ChatGPT/Claude client was connected.

## Evidence and cleanup

Local evidence is retained outside the checkout in
`../packages/mcp-loop-dev-20261211/`, including `php-mcp-exposed.txt`,
`php-mcp-private.txt`, `browser-and-http.txt`, individual browser logs,
`php-lint.txt`, `box-php.txt`, `url-php.txt`, `wysiwyg.txt`, and screenshots of
the Classic/Block conflict messages. These are not distribution assets.

`debug-history.log` also retains early, superseded development-test failures.
The final runs produced no new PHP warnings/notices/fatal errors; Adapter
permission-denied messages are expected results of the anonymous-access tests.

The dedicated port 8152 server was stopped, temporary credentials were removed,
and the disposable database `fields_mcp_20261211193905` and installation were
deleted. The shared MySQL service and existing WordPress sites were left alone.

## Not yet release-verified

This section describes the 2026-12-11 checkpoint. The 2026-12-12 implementation
and tests below supersede the direct-write limitation for the listed field types.

The 2026-12-12 scope clarification limits future input support to items configured
in applicable Fields groups, including native WordPress items placed there.
WordPress items outside Fields are excluded for now. See
[remaining field scope](MCP-LOOP-WRITES.md#remaining-field-scope). This clarification
does not change the implementation or the test results recorded above.

- Connection/permission settings for ordinary users and real AI clients.
- Direct writes to WYSIWYG, media, select/checkbox arrays, relationships, native
  WordPress fields and extension-defined types. Existing stored values are
  preserved; deleting their containing row still intentionally removes them.
- Translation catalogs for new user-facing messages.
- Full Plugin Check, declared WordPress/PHP compatibility matrix, physical older
  iPads and alternate database/server configurations.
- Third-party hooks, persistent caches, database reconnects and the full revisions
  workflow. The existing Box revision round-trip test passed, but this is not
  equivalent to testing every extension or revision workflow.

Core post content and Fields are not one atomic WordPress save. Published content
is intentionally not writable through this new service. Programmatic legacy
`CFS()->save()` calls retain overwrite behavior unless supplied a revision.

## 2026-12-12 typed and native Fields update

Still local-only on the same branch, without a version bump, commit, push,
release or change to an existing WordPress installation.

Added typed writes for WYSIWYG, date/time/color, true/false, select/checkbox,
hyperlink, existing file/gallery attachments, relationship/term/user references.
Configured native title/content/category/tag/featured-image Fields now read and
write actual WordPress properties, with no CFS shadow metadata. Native items
outside applicable Fields groups remain inaccessible through these operations.
Post-wide native inputs are not writable as per-row Loop fields.

The native-property revision also protects Block core saves/autosaves and Classic
Heartbeat autosaves. Classic manual saves retain the per-post lock through core's
post update. Fixed native title/content synchronization attempting to edit the
Block entity before its post type/config had loaded (found by the new UI test).

### Completed PHP checks

| Check | Result |
| --- | --- |
| MCP Loop service/abilities, opt-in exposure | 68 passed |
| MCP Loop service/abilities, default private exposure | 66 passed |
| Typed/native Fields suite | 91 passed |
| Existing Box PHP regression | 22 passed |
| Empty URL regression | 17 passed |
| WYSIWYG lifecycle unit suite | 6 passed |
| Syntax and whitespace | 102 PHP/JS/CJS files; diff check passed |
| Official MCP Adapter integrity | Strict official checksum check passed |

Typed/native checks include inclusion/exclusion by group and role, no generic
core-property fallback, native storage and untouched excerpt/status, category
parent policy, schema arrays/objects/booleans, nested rich text, existing IDs and
permissions, required conditional link/file fields, invalid dates/choices,
encoded HTML sanitization, alias conflicts, stale core REST saves, and a taxonomy
SQL failure rolling back both native title and Loop changes. Non-InnoDB taxonomy
storage fails closed. No real customer data or credentials were used.

The focused Classic/Block UI run passed stale Fields and native title/body
rejection, reloading, two consecutive saves, stale autosave rejection and a fresh
autosave followed by manual saving. Authenticated HTTP MCP initialization,
tool discovery, read/validate/save/readback and anonymous denial also passed.
The final full browser run passed 32 reported checks across Classic/Block editors,
plus the authenticated HTTP MCP test (33 total). Box/Loop/other-field regressions
also cover desktop/tablet/mobile widths of 1440/820/375 pixels. No browser errors
remained. The debug log contains expected anonymous Adapter denials, without PHP
warnings, notices, deprecations or fatal errors.

Evidence is outside the checkout at `../packages/mcp-fields-dev-20261212/`.
The environment remains WordPress 7.1 / PHP 8.3.36 / MySQL 8.4.9 with official
MCP Adapter 0.7.1. This is not an old-PHP/old-WordPress compatibility claim or
a real ChatGPT/Claude client test.

The dedicated port 8152 server stopped and its temporary application password was
removed. Database `fields_mcp_20261212104101` and both temporary installation
directories created during this run were deleted. Shared MySQL, the source
WordPress site and other checkouts were not changed. Evidence/logs remain in the
package directory above; `summary.txt` lists the completed checks.

### Remaining work

- Ordinary-user connection/permission settings and real AI-client testing.
- Field-scoped discovery/search of existing media, posts, terms and users;
  uploads and term creation if required by configured Fields.
- Explicit contracts for code/embed/shortcode/external-metabox inputs and the
  configured publish action; no general WordPress editor outside Fields.
- Human-facing translation catalogs, Plugin Check and declared platform matrix.
- Persistent-cache, external-hook/REST-client and complete revision workflows.
  Normal WordPress clients that omit the Fields editor tokens retain their own
  save semantics. External side effects are not covered by database rollback.

## 3.1.0 release candidate, 2026-12-12

### Completed scope

Implemented administrator opt-in and a site-specific AI guide, typed native and
custom Fields, nested Loop operations, scoped reference search/upload/term
creation, configured publication/scheduling, and separately enabled live updates.
There are nine private-by-default Abilities. No generic WordPress edit surface,
AI provider account, custom auth server or permanent Loop-ID migration is added.
All 18 maintained translation catalogs include the new human-facing messages.

### Exact artifact

- ZIP: `atshift-fields-maintenance-for-custom-field-suite-3.1.0.zip`
- SHA-256: `2759384be7942892ec6599fda4097958832a6fa764076861d48e9335c8ba1b09`
- 135 files; 18 PO/MO pairs and one POT; AI guide included under `templates/`.
- No tests, development documents, hidden files or editor backups in the ZIP.
- Installed the ZIP into a second disposable WordPress instance, not a symlink.
- Evidence: `../packages/3.1.0-candidate-2/` (not distributed).

### Results

| Check | Result |
| --- | --- |
| Private / exposed MCP Loop suites | 67 / 68 passed |
| Typed/native Fields | 92 passed |
| Completion, permissions, publication and live-update rollback | 67 passed |
| Existing Box / empty URL | 22 / 17 passed |
| WYSIWYG lifecycle | 6 passed |
| PHP/JS/CJS syntax | 112 files passed |
| Classic and Block browser suites | All five suites passed in both editors |
| Authenticated HTTP MCP | Complete upload/term/row/save/publish/live-update workflow passed |
| Anonymous access and mid-session permission revocation | Denied, content unchanged |
| English/Japanese settings, desktop/mobile screenshots | Passed; inspected |
| Plugin Check on installed ZIP | 0 errors, 349 warnings |
| PHP 7.4 static compatibility | 0 errors, 0 warnings |
| Translation format checks | All 18 catalogs passed |

The final ZIP was tested on WordPress 7.2, PHP 8.6, MySQL 8.4 and official MCP
Adapter 0.7.3. Earlier full runs also covered WordPress 7.1/PHP 8.3/Adapter 0.7.1
and WordPress 7.2/PHP 8.3. WordPress 6.8/PHP 8.3 without Abilities or the Adapter
passed ordinary settings, Box/Loop storage and URL checks. PHP 7.4 was checked
statically, not with a PHP 7.4 runtime. WordPress 6.8 itself emits
`spl_object_hash()` deprecations on PHP 8.6; no core files were patched.

### Failures found and corrected

- WordPress 7.2 Abilities sanitization converted integer media IDs into floats.
  Declaring `integer` explicitly preserves their type. Both direct Ability and
  HTTP MCP regression tests now exercise attachment assignment.
- Replaced the new editor guard's deprecated `spl_object_hash()` call with
  `spl_object_id()`; reflection helpers avoid a deprecated test-only call.
- WordPress 7.2 changed the notice HTML. The stale-save notice was present and
  the overwrite was blocked; the browser assertion now checks its visible text.
- A concurrent test/checker run invalidated a test login. The final suites ran
  sequentially. Final browser logs contain no PHP warnings, notices,
  deprecations or fatal errors.

### Warning review

Compared with public 3.0.8 (308 warnings), 41 are new. They comprise 19 direct
database-operation warnings, 13 no-cache warnings, six meta-key/value warnings
and three template-variable prefix warnings. Lock/snapshot/transaction/storage
operations need fresh authoritative data and cannot use cached snapshots;
queries use prepared values or fixed SQL literals. Cache invalidation follows
writes and rollbacks. Four meta warnings refer to record arrays, not queries;
two concern the narrowly scoped attachment deduplication lookup. The three
variables live in a template included inside a class method, not global scope.
These warnings remain visible, rather than being broadly suppressed. Five
line-specific prepared-SQL suppressions explain a fixed `FOR UPDATE` suffix;
untrusted values still use placeholders. Existing compatibility warnings were
not hidden or unrelated code rewritten to reduce the count.

### Limits

No production site or real customer data was used. HTTP transport was exercised
with a real Adapter and temporary application password on loopback, not a live
ChatGPT/Claude account or a production HTTPS/proxy/OAuth configuration. Physical
older-iPad hardware, PHP 7.4 runtime, persistent object caches and arbitrary
third-party hooks were not verified. External hook side effects cannot be rolled
back with the database. Clients omitting editor revision tokens retain normal
WordPress semantics. A confirmation flag records the AI client's assertion of
approval, not a separate human authentication ceremony. Uploaded WordPress
media may be publicly accessible even when its parent is a draft; the guide and
ability description warn against confidential uploads.

Publication and public-download verification are recorded separately after the
GitHub and WordPress.org release operations. This candidate record is not proof
of distribution or deployment.

### Cleanup and publication handoff

The final package passed 333 PHP assertions, six lifecycle tests and 34 browser
check groups plus the HTTP MCP workflow. Evidence includes
`tests/final-summary.json`, ten browser-suite logs, screenshots, Plugin Check
details/delta and the PHP compatibility report in the candidate directory.
The three disposable databases and installations created for this verification
were removed. The dedicated port 8152 listener is stopped; shared MySQL and
existing sites remain unchanged.

Implementation commit: `e4843357de6a5447e49539e8a11db3fd8b24f0db`.
The committed archive matches all 135 tested package files byte for byte.
At this checkpoint push/release is pending because the Mac is locked and
GitHub Desktop/WordPress.org approval cannot be operated. The SVN working copy
was updated and checked clean, but no SVN commit or GitHub publication occurred.

### Documentation links added after candidate-2

On 2026-12-12, added three website links above the related-plugin panel on the
administrator Field Groups list: field group setup, field value output, and
AI connection/input. Japanese user locales select the Japanese pages; other
locales select English pages. All 18 bundled PO/MO pairs include the three
localized labels. No automatic requests to the website are introduced.

Verification used a new disposable WordPress 7.1 / PHP 8.3.36 installation:
17 PHP assertions, 18-locale PO/MO checks covering 20 selected messages, gettext
format checks, and Japanese/English browser checks at 1440/820/375 pixels passed.
The links precede the existing approved product descriptions, fit the narrow
layout, and remain absent from unrelated screens. The initial browser login
attempt hit core's delayed-focus timing; matching the existing editor test's
350ms login settle resolved it. Final screenshots were inspected. The temporary
site, database, and port 8152 server were removed; shared sites were unchanged.
Evidence: `../packages/3.1.0-guide-links/`.

The candidate-2 ZIP and its earlier verification remain historical and do not
contain these links. Rebuild and verify the release ZIP before publication.
The new `/fields/ai/` and `/en/fields/ai/` website pages are prepared separately
and must be deployed with 3.1.0, not before it. No push, release, SVN update, or
website deployment was performed for this change.

### Final release artifact, 2026-12-12

Rebuilt the distribution after the guide links, translations and orange MCP
icon were finalized. The banner uses "MCP Support" below Fields; the icon uses
"MCP". Public-directory artwork is staged separately from the plugin package.

- Archive: `atshift-fields-maintenance-for-custom-field-suite-3.1.0.zip`
- SHA-256: `ed8977870e150e5e073c162f022cd3fa2ede8833258d6e01782e7d7e98f9953c`
- Contents: 135 files, including all 18 PO/MO pairs and the POT template.
- Environment: WordPress 7.2, PHP 8.3.36, official MCP Adapter 0.7.3.
- Adapter strict checksums and installed archive/source file hashes passed.
- All 333 PHP assertions, six WYSIWYG lifecycle tests, five Classic/Block
  browser suites, HTTP MCP workflow, 17 related-plugin checks and six
  Japanese/English guide viewport checks passed.
- Plugin Check: 0 errors, 349 warnings. File/code/message multisets match the
  reviewed candidate-2 baseline; only line positions may differ.
- Retained HTTP server logs contain no PHP warnings, notices, deprecations,
  fatal errors or parse errors.

The first PHP 8.6 run stopped during environment setup because a WP-CLI vendor
deprecation polluted machine-readable output. PHP 8.3 was used for the complete
final run. Plugin Check emits separate JSON arrays per file; its output parser
was corrected after all tests completed, then the retained output was parsed
and compared without rerunning the already successful tests. No plugin code was
changed for either tool issue. Evidence: `../packages/3.1.0-release/`.

The disposable site, database and test listener were removed. Shared services
and existing sites remain unchanged. The user authorized GitHub, WordPress.org
and prepared product-site publication after final checks. Publication receipts
and public-download verification are recorded separately; this local test
record alone is not evidence of deployment.
