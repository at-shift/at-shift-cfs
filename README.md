<div align="center">
  <img src="assets/plugin-icons/atshift-fields-icon-256.png" width="128" height="128" alt="atshift Fields">
  <h1>atshift Fields</h1>
  <p><strong>Structure WordPress content with custom fields, create flexible editing screens, and enable AI-assisted editing through MCP.</strong></p>
  <p>
    <a href="https://plugins.at-shift.net/en/fields/">Official Website</a> ·
    <a href="https://plugins.at-shift.net/en/fields/guide/">Setup Guide</a> ·
    <a href="https://plugins.at-shift.net/en/fields/output/">Reference</a> ·
    <a href="https://plugins.at-shift.net/en/fields/api/">API</a> ·
    <a href="https://plugins.at-shift.net/en/fields/examples/">Examples</a> ·
    <a href="https://wordpress.org/plugins/atshift-fields-maintenance-for-custom-field-suite/">WordPress.org</a> ·
    <a href="https://plugins.at-shift.net/fields/">日本語</a>
  </p>
</div>

## Overview

Organize post content into custom fields and use tabs, accordions, and conditional logic to show editors the fields they need. With optional MCP integration, AI assistants can read the field structure and view or edit values within the permissions you grant.

atshift Fields preserves existing Custom Field Suite data and template compatibility.

It preserves the familiar CFS API, including `CFS()->get()`, while adding security hardening, current WordPress and PHP compatibility fixes, native WordPress fields, layout groups, multilingual admin labels, and a clearer Field Group editor.

Formal WordPress.org name: **atshift Fields (Maintenance for Custom Field Suite)**. Short name: **atshift Fields**.

## Features

- CFS-compatible data structures and template APIs
- Text, textarea, WYSIWYG, email, URL, phone, number, date, time, file, gallery, color, code, shortcode, embed, term, relationship, and user fields
- Select, checkbox, true / false, and radio button fields
- Tab, loop, horizontal, box, accordion, and conditional groups
- Native WordPress fields for post title, content, save / publish, categories, tags, and featured image
- Classic meta box placement for moving compatible meta boxes into field groups
- Role-aware editing controls and edit-screen display settings
- Drag-and-drop field organization with clearer nested group editing
- Validation and safer front-end output guidance
- Administration-only User fields that are omitted from front-end forms and ignored on public submission
- Bundled translations inherited from the maintained CFS package

## Requirements

- WordPress 5.0 or later
- PHP 7.4 or later

Verified locally with WordPress 7.2, PHP 8.3 / 8.6, and MySQL 8.4. Ordinary Fields also passed focused checks on WordPress 6.8 without the Abilities API or MCP Adapter. These are verification versions, not strict minimum requirements.

## Installation

1. Install the public release from [WordPress.org](https://wordpress.org/plugins/atshift-fields-maintenance-for-custom-field-suite/).
2. If replacing the original Custom Field Suite plugin, back up your files and database first.
3. Deactivate the original Custom Field Suite plugin.
4. Activate **atshift Fields** from the WordPress Plugins screen.
5. Open **Field Groups** in the WordPress admin menu and review your field groups.

For setup details, see the [field group setup guide](https://plugins.at-shift.net/en/fields/guide/).

## Compatibility Notes

### Box Groups

Choose **Box Group** in the Field Group editor to keep related input fields inside an always-open frame. Set an optional heading and instructions, then use **Add field inside** to add its children.

Box Groups can be used at the top level or inside Loops, Accordions and Conditional Groups. A Box can contain input fields and Conditional Groups; other layout groups and Loops cannot be placed directly inside it. Boxes do not add a level to stored values: retrieve each child with its existing field name, or with that name in a Loop row. This is an input-screen layout, not automatic front-end markup.

### Existing Data

atshift Fields is an unofficial maintenance build based on Custom Field Suite 2.6.7. It is not an official upstream release by the original author.

Existing CFS field data and common template calls such as `CFS()->get()` are preserved. Always test replacement on a staging site before using it in production.

This package includes local security and compatibility hardening for known CFS 2.6.7 vulnerability classes. WordPress.org publication is not a substitute for an independent third-party security audit.

## Safe Front-End Output

Do not output CFS values directly in theme templates without escaping them. Although this maintenance build hardens plugin-side handling, theme output should still be escaped according to where the value is rendered.

```php
echo esc_html( CFS()->get( 'my_text_field' ) );
```

For field-specific examples and context-appropriate escaping, see the [field output reference](https://plugins.at-shift.net/en/fields/output/).

## Documentation

| Topic | English | 日本語 |
| --- | --- | --- |
| Official website | [plugins.at-shift.net/en/fields](https://plugins.at-shift.net/en/fields/) | [plugins.at-shift.net/fields](https://plugins.at-shift.net/fields/) |
| Adding and arranging fields | [Setup guide](https://plugins.at-shift.net/en/fields/guide/) | [設定ガイド](https://plugins.at-shift.net/fields/guide/) |
| Retrieving and displaying values | [Output reference](https://plugins.at-shift.net/en/fields/output/) | [出力リファレンス](https://plugins.at-shift.net/fields/output/) |
| Compatibility API | [API reference](https://plugins.at-shift.net/en/fields/api/) | [APIリファレンス](https://plugins.at-shift.net/fields/api/) |
| Implementation examples | [Examples](https://plugins.at-shift.net/en/fields/examples/) | [実装例](https://plugins.at-shift.net/fields/examples/) |
| WordPress.org | [Plugin page](https://wordpress.org/plugins/atshift-fields-maintenance-for-custom-field-suite/) | [プラグインページ](https://ja.wordpress.org/plugins/atshift-fields-maintenance-for-custom-field-suite/) |

## Related Projects

- [atshift Feed Builder](https://wordpress.org/plugins/atshift-feed-builder/) includes Fields values in feeds. In 1.1.0 and later, use MCP to configure and preview feeds and save new drafts. Review and publish them in WordPress.
- [atshift User Profile Fields](https://wordpress.org/plugins/atshift-user-profile-fields/) organizes user profile fields. [User Profile Fields Pro](https://plugins.at-shift.net/en/user-profile-fields/pro/) 1.4.0 and later supports MCP searches and counts using permitted fields, and profile change proposals for administrator approval.
- [atshift Freeform Login](https://wordpress.org/plugins/atshift-freeform-login/) customizes the login screen and supports passkeys. [Freeform Login Pro](https://plugins.at-shift.net/en/freeform-login/#pricing) adds video backgrounds, custom logos, and more layout controls.
- [atshift Members](https://wordpress.org/plugins/atshift-members/) manages registration, accounts, and protected content. [Members Pro](https://plugins.at-shift.net/en/members/pro/) supports membership status checks and change requests via MCP, with human approval.

## AI Field Editing

Version 3.1.0 adds opt-in AI field operations, including
nested Loop edits with conflict detection and transactional storage.
See [MCP Loop operations](docs/MCP-LOOP-WRITES.md)
for supported field types, connection policy, limitations and tests.
This includes typed rich-text/media/reference selections and native
WordPress title/content/category/tag/featured-image inputs **only when configured
in applicable Fields groups**. WordPress properties outside Fields remain out of
scope. Settings > Fields: AI connection separates reading, draft saving, file
uploads, term creation, publication and live updates, all disabled by default.
Configured Save / Publish controls authorize explicit publication or scheduling;
published/private/scheduled field updates require a separate permission and
confirmation. Neither operation changes unconfigured WordPress properties.

### Connecting an AI Client

1. For this optional feature, use WordPress 6.9+ and install/activate the official
   [MCP Adapter](https://wordpress.org/plugins/mcp-adapter/). Ordinary Fields
   editing does not require the Adapter.
2. Under **Settings > Fields: AI connection**, enable only the operations needed
   and download the site-specific AI guide.
3. Give the guide to your AI and configure the endpoint using a dedicated
   WordPress account and application password over HTTPS. Keep credentials in
   secure client settings, never in a prompt. The default Adapter uses HTTP
   Basic; OAuth-only chat clients need a compatible bridge or integration.
4. Select an existing draft/post by ID. The AI reads its Fields schema and values,
   proposes changes, validates them and saves with conflict detection. Loop rows
   can be added, edited, deleted and reordered, including nested rows.

Existing media/terms can be searched, or small files and terms created for
configured fields with separate permission. Uploads are limited to 1 MiB and
standard safe formats; media URLs are normally public even for draft posts.
Do not upload confidential documents. External metaboxes and unknown third-party
field types are read-only. There is no unrestricted WordPress or field-definition
editor. See the [operation guide](docs/MCP-LOOP-WRITES.md) for limits and workflow.

## Maintenance Release Notes

### 3.1.1

- Updated the related plugins section on the Field Groups screen with Pro features and MCP support in Feed Builder 1.1.0, User Profile Fields Pro, and Members Pro.
- Updated all 18 bundled translations.

### 3.1.0

- Added opt-in MCP editing for configured Fields, including nested Loop rows.
- Added field-scoped media and reference operations, confirmed publication/scheduling, and separately enabled live updates.
- Added revision checks to protect against conflicting AI and manual edits.
- Added connection settings, an AI guide, documentation links, and translated notices.

### 3.0.8

- Added Box Groups for related input fields, including support inside Loops.
- Added related plugin links to the Field Groups list.
- Fixed a JavaScript error on the Field Groups list.
- Fixed a PHP deprecation when rendering or saving an empty URL field.
- Updated bundled translations for Box Groups and related group labels.

### 3.0.7.6

- Fixed the row visibility icon narrowing the first Loop row when the field heading and instructions are empty.

### 3.0.7.5

- Added accessible up/down buttons for Loop rows, including nested and collapsed rows.
- Enabled touch dragging for Loop rows and enlarged controls on touch devices.
- Avoided rebuilding unrelated rich-text editors when sorting other fields.
- Preserved nested row data and unsaved rich-text content when reordering. No storage format or CFS API changes.

### 3.0.7.4

- Fixed nested Loop rows being saved under the wrong parent after reordering and adding or inserting rows.
- Kept nested row paths consistent for empty loops and deeper nesting. No changes to the stored data format or CFS API.

### 3.0.7.3

- Confirmed compatibility with WordPress 7.2 and PHP 8.6.
- Made field-setting attribute escaping explicit and tightened translation, prepared-query, and site-timezone handling.

### 3.0.7.2

- Fixed WYSIWYG fields becoming blank or non-editable after a block-editor reload or metabox move.
- Preserved unsaved rich-text content when restoring an editor after a metabox move.
- No changes to stored field data or the CFS API.

### 3.0.7.1

- Fixed `CFS()->save()` selecting a field inside a layout group instead of a same-named direct field in another group, while preserving the previous lookup order when only layout fields share a name.

### 3.0.7

- Fixed API and revision saves so fields nested in Horizontal, Accordion, and Conditional groups are saved correctly, including layout groups inside Loop rows.
- Ignored unknown API field names safely instead of emitting PHP warnings.

For full release history, see [GitHub Releases](https://github.com/at-shift/at-shift-cfs/releases).

## Attribution

- Original: Custom Field Suite (CFS) / Matt Gibbs
- Original WordPress.org plugin: <https://wordpress.org/plugins/custom-field-suite/>
- Original source: <https://github.com/mgibbs189/custom-field-suite>
- Extension and maintenance: @shift

The original author attribution and GPLv2 license are preserved. This repository is an independent GPLv2 maintenance redistribution based on the upstream 2.6.7 source code.

## License

This maintenance build is distributed under the GNU General Public License version 2 (GPLv2), the same license as the upstream plugin.

See [LICENSE](LICENSE) for the full GPLv2 license text.
