# Local regression tests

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

The check covers all 18 bundled locales, the five new Box messages, the five
related-plugin messages, shared editor labels, distinct group names and exact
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
