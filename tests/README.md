# Local regression tests

## MCP Loop development

`verify-mcp-loop.php` is destructive test code for a disposable local database.
It creates/deletes fixtures, injects SQL failures, temporarily switches the CFS
values table engine, and launches a second PHP writer. Never run on production.

```bash
ATSHIFT_CFS_DISPOSABLE=1 "$PHP_BINARY" "$WP_CLI_PATH" --path="$WP_PATH" eval-file tests/verify-mcp-loop.php
```

To check official Adapter exposure, install `fixtures/mcp-exposure.php` as a
mu-plugin only in that disposable site, activate MCP Adapter, and run with
`ATSHIFT_CFS_TEST_MCP=1`. Without that flag, the abilities remain private.
`fixtures/editor-mode.php` is also required for UI tests.

`run-mcp-local.cjs` accepts the usual WP/CLI/PHP/browser variables plus
`ATSHIFT_CFS_DISPOSABLE=1` and `TEST_OUTPUT_DIR`. It requires a database named
`fields_mcp_` followed by 14 digits and the dedicated `mcp_test_admin` account.
The PHP suite requires the same database naming and dedicated account safeguards.
`prepare-mcp-local.cjs` creates a new isolated database/site from `WP_CORE_SOURCE`
(excluding its config/content), using `MYSQL_BINARY`, `WP_CLI_PATH`, and
`PHP_BINARY`. Only the default themes and MCP Adapter are copied; the plugin under
test is symlinked. It prints the new path/database. It never copies site credentials.
Remove only that disposable database/directory after testing; leave shared MySQL
and the source WordPress site running as they were.

`run-mcp-php.cjs` runs both exposure policies, the typed/native suite, existing
completion/publication/live-update suite, existing Box/URL/WYSIWYG regressions,
syntax and diff checks, retaining logs in
`TEST_OUTPUT_DIR`. The typed/native suite temporarily changes the taxonomy table
engine and creates/deletes synthetic users, posts, terms and an image.
The browser runner changes that disposable user's password, starts a loopback-only PHP server,
checks Classic/Block UI, other field types, stale editor/native autosave rejection
and repeated saves, then tests HTTP MCP with a
temporary application password. The HTTP workflow covers field-scoped search,
image upload, term creation, Loop insertion, draft save, publication, confirmed
live update, permission revocation and anonymous denial. Settings enable/save/
disable and the guide download are checked at desktop/mobile widths. The
password is deleted and server stopped on
exit. The selected port must be unused.
For a focused rerun, `MCP_TEST_FILES=verify-mcp-editor.cjs` selects only the editor
suite (both editors) plus HTTP MCP. This is not a replacement for the full run.

The completion suite also injects a publication-hook mutation and a live SQL
failure to verify rollback of post/custom values and cron cache. The HTTP fixture
temporarily drafts other test groups so their unrelated required fields cannot
affect publication, restoring them in cleanup. Never use these fixtures on a
shared site. `mcp-translations.json`, `guide-translations.json` and `update-mcp-translations.php` maintain the
reviewed new strings through WordPress POMO, followed by gettext format checks.

Use a disposable WordPress installation with `WP_ENVIRONMENT_TYPE` set to `local`.
These tests create, edit and delete fixture posts, field groups and media. Do not
run them against production or a shared database containing important content.

## Box Group

1. Install the working plugin and activate it in the disposable site.
2. Copy `fixtures/editor-mode.php` into that site's `wp-content/mu-plugins/`.
   This enables the requested editor for posts while leaving the field-definition
   screen in its normal Classic mode.
3. Provide these environment variables without committing credentials:
   `WP_PATH`, `WP_CLI_PATH`, `PHP_BINARY`, `WP_TEST_URL`, `WP_TEST_USER`,
   `WP_TEST_PASSWORD`. `WP_TEST_URL` must use localhost or 127.0.0.1.
4. Make Playwright available to Node. Optionally set `BROWSER_EXECUTABLE_PATH`
   and an existing `SCREENSHOT_DIR` to retain screenshots.
5. Run the PHP checks and browser checks below, first with `classic` and then
   with `block` as the `loop_test_editor` option.

```bash
"$PHP_BINARY" "$WP_CLI_PATH" --path="$WP_PATH" eval-file tests/verify-box-group.php
"$PHP_BINARY" "$WP_CLI_PATH" --path="$WP_PATH" option update loop_test_editor classic
node tests/verify-box-group.cjs
node tests/verify-box-structure.cjs
"$PHP_BINARY" "$WP_CLI_PATH" --path="$WP_PATH" option update loop_test_editor block
node tests/verify-box-group.cjs
node tests/verify-box-structure.cjs
```

The PHP suite checks flat API values, nested required/conditional validation,
revisions, import/export, escaped labels and validation retry values. The browser
suites check rendering at 1440/820/375 pixels, Loop-row additions and rich text,
actual definition drag/drop, additions after moving/reparenting a Box, sibling
ordering, duplication/deletion, and input/save/reload of newly added fields.

Generated layout and conditional field names are renumbered by the existing
save implementation. Structural tests compare stored values by stable field ID,
including IDs within each Loop row, instead of assuming those names are fixed.

## Box localization

Compile each changed PO with `msgfmt --check --check-format` into its matching
MO, then run this read-only check. `WP_PATH` only supplies WordPress POMO source;
no database, credentials or HTTP server are used.

```bash
WP_PATH=/path/to/wordpress php tests/verify-box-i18n.php
```

The check covers all 18 bundled locales, the five new Box messages, the related
plugin and Pro descriptions, MCP version numbers, three documentation-link labels, shared editor labels, distinct group names and exact
PO/MO agreement. Japanese uses the
same Box Group name as User Profile Fields. This is scoped to Box and its related
editor controls, not a certification of every historical translation.

## Existing behavior

The related-plugin panel is limited to the Field Groups list for administrators.
Check screen/capability guards and its Japanese/English links and narrow layout:

```bash
"$PHP_BINARY" "$WP_CLI_PATH" --path="$WP_PATH" eval-file tests/verify-related-plugins.php
node tests/verify-related-plugins.cjs
```

Run these in both editor modes after changes to shared field rendering:

```bash
node tests/verify-loop-touch.cjs
node tests/verify-loop-heading-layout.cjs
node tests/verify-field-ui-smoke.cjs
node --test tests/verify-wysiwyg-lifecycle.cjs
"$PHP_BINARY" "$WP_CLI_PATH" --path="$WP_PATH" eval-file tests/verify-url-empty.php
```

Touch emulation and narrow desktop viewports do not replace tests on physical
older iPads. Run suites sequentially because they reset their own fixtures.
Stop the test HTTP server afterward and remove only the disposable database and
installation, never unrelated WordPress/MySQL services.

The URL regression suite turns PHP warnings/deprecations into failures and
creates a new post each time. The field UI smoke fixture also recreates its own
posts/media on `reset`, so URL values saved by an earlier run cannot hide warnings
that only occur for never-saved fields.
# Release candidate verification

`build-release.cjs` creates a fresh distribution ZIP and SHA-256 manifest in
`RELEASE_OUTPUT_DIR`; it refuses to replace an already verified ZIP. Install that
ZIP (not a source symlink) before running the PHP/browser suites and Plugin Check.
Tests, development documents and hidden/editor-backup files are not distributed.

`run-mcp-local.cjs` includes an authenticated HTTP workflow for media upload,
term creation, nested row input, validation, draft saving, publication and live
editing. `MCP_HTTP_ONLY=1` selects that workflow without the browser suites.
It also verifies permission revocation and anonymous denial, and removes its
temporary application password. Run state-changing suites and Plugin Check
sequentially when they share an installation.

`verify-pre-abilities.php` checks the ordinary settings page on a disposable
WordPress version without Abilities/MCP Adapter. Use PHP supported by that core
version; old WordPress may itself emit deprecations on newer PHP releases.
