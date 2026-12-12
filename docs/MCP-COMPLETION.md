# MCP completion checklist

Working branch: `feature/mcp-loop-writes`. Do not release while implementation
or pre-publication verification is incomplete or failing. Publication and public
download verification are recorded after the corresponding release operations.

## Implementation

- [x] Revision-bound nested Loop operations and existing storage compatibility.
- [x] Typed values and configured native WordPress Fields.
- [x] Classic/Block Editor save and autosave conflict protection.
- [x] Administrator opt-in, separate write permissions, connection guide.
- [x] Field-scoped reference discovery, media upload and term creation.
- [x] Code View, Embed Code and Shortcode contracts; extension boundary.
- [x] Explicit configured Save / Publish action and full validation.
- [x] Separately enabled, confirmed live updates preserving status and date.
- [x] Human-facing translations and public documentation.

## Release gates

- [x] Real WordPress PHP regressions, including permission denials and rollback.
- [x] Classic/Block browser flows and HTTP MCP connection/workflow.
- [x] Current WordPress/PHP matrix, PHP 7.4 static compatibility, and activation without the Adapter (see verification limits).
- [x] Plugin Check and security review of the complete diff (0 errors; warning analysis recorded).
- [x] Exact distribution ZIP installation and regression checks.
- [ ] Public changelog/version review, GitHub and WordPress.org publication.
- [ ] Verify public ZIPs and clean up the disposable test environment.

Scope: applicable Fields definitions for the authenticated account and post.
No general WordPress editor, role changes, schema editing, arbitrary remote file
fetch, custom authentication server or silent existing-data migration.
