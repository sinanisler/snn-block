# Docs

**What is open and what comes next: [roadmap.md](roadmap.md).**

Feature docs: [design-history.md](design-history.md) (earlier versions of the design), [components.md](components.md) (reusable components with client inputs), [translation.md](translation.md), [seo.md](seo.md), [redirects.md](redirects.md), [cookies.md](cookies.md), [mail.md](mail.md), [login.md](login.md), [logs.md](logs.md), [post-types.md](post-types.md), [custom-fields.md](custom-fields.md), [settings-history.md](settings-history.md), [admin-design.md](admin-design.md), [mcp.md](mcp.md).

Research notes and test results for the SNN Block theme.

## Research and findings

- [Block editor research and findings (ARCHIVED, old core/html structure)](research/block-editor-core-html-2026-11-04.md): what was learned about WordPress 7.1.4 (Custom HTML with editable blocks, page CSS in the editor, layout traps), test results, editing test. Replaced by `snn` mode; kept as history. More research notes are in [research/](research/).

## Screenshots

One folder per design test. Each folder has three views: the design HTML, the front end, and the block editor with the List View open.

| Test | Design HTML | Front end | Block editor with List View |
|---|---|---|---|
| [2026-11-04 Fluxa Motion Studio](screenshots/2026-11-04-fluxa-motion-studio/) | [1-design-html.jpg](screenshots/2026-11-04-fluxa-motion-studio/1-design-html.jpg) | [2-frontend.jpg](screenshots/2026-11-04-fluxa-motion-studio/2-frontend.jpg) | [3-block-editor-list-view.jpg](screenshots/2026-11-04-fluxa-motion-studio/3-block-editor-list-view.jpg) |
| [2026-11-04 Neon Festival](screenshots/2026-11-04-neon-festival/) | [1-design-html.jpg](screenshots/2026-11-04-neon-festival/1-design-html.jpg) | [2-frontend.jpg](screenshots/2026-11-04-neon-festival/2-frontend.jpg) | [3-block-editor-list-view.jpg](screenshots/2026-11-04-neon-festival/3-block-editor-list-view.jpg) |
| [2026-11-04 Sunset Bakery](screenshots/2026-11-04-sunset-bakery/) | [1-design-html.jpg](screenshots/2026-11-04-sunset-bakery/1-design-html.jpg) | [2-frontend.jpg](screenshots/2026-11-04-sunset-bakery/2-frontend.jpg) | [3-block-editor-list-view.jpg](screenshots/2026-11-04-sunset-bakery/3-block-editor-list-view.jpg) |

## Adding a new design test

1. Create `docs/screenshots/<date>-<design-name>/`.
2. Save `1-design-html.jpg`, `2-frontend.jpg` and `3-block-editor-list-view.jpg` in it.
3. Add a row to the table above and a line to the findings file.

Templates, header and footer: [templates.md](templates.md).

Dynamic tags and what they filter: [dynamic-tags.md](dynamic-tags.md).

Design presets, patterns and Website Setup (onboarding): [design-library.md](design-library.md).
