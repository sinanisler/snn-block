# Pattern library: research and proposed plan (26 Dec 2026)

Report: https://prototype.sinan.im/snn-block/pattern-library-report-2026-12-26/ . A first 30 patterns are built ([../design-library.md](../design-library.md)). **Owner, 26 Dec 2026: plan approved, but blocks first, then this library, then onboarding.** The report still says "start now" and suggests a free part: both are out of date (100% premium).
Catalogue: [pattern-library-catalogue-2026-12-26.txt](pattern-library-catalogue-2026-12-26.txt) (1,000 layouts, 66 categories, with the blocks each one needs).

- Three layers stay separate: layout, design kit (a set of Global styles), content. Every layout has the same named content places, so a layout can be swapped and the content stays.
- Four section tones (light, soft, dark, accent) by one class. No dark versions by hand.
- Do not register the library in the theme: 1,000 patterns make the editor's request 12.5 MB and 1.4 s on the server (measured, `.build/patterns-research/load-test.php`). About 40 essentials in the theme, the rest from a library server, fetched by the website's server.
- One source for people and the MCP. Proposed tools: find, insert, swap pattern, apply kit, start site.
- Inserted patterns carry no WordPress `patternName`: WordPress 7.0 would open them in content-only mode (owner decided against it, 20 Dec 2026).
- `includes/ai/abilities/generate-block-pattern.php` still writes core blocks; replace it.
- 670 layouts need no new block: an estimate from the names, single sections only, and too optimistic. 60 of the 72 full pages need the Menu block, so no complete website is possible before Menu and Form. Menu opens 84 more, Form 79. Not on the roadmap: Map, Countdown, Before and after, Count-up number.
- Order: all needed blocks, default set, foundation with 12 test patterns, 150 layouts, onboarding and public pages, 400, 1,000.
- Pictures: free photos with a checked licence, copied to our server. Our own designs only, no real brands.
