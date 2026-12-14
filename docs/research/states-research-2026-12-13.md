# States research (backlog #17, 13 Dec 2026)

What SNN Block already has, what Bricks offers, and what to build next.

**Status 14 Dec 2026: all six gaps built** (owner approved all). Later the same day (owner): no name whitelist; any valid selector, guarded structurally (each comma part scoped to &, no { } ; @ < \ /), and the editor checks it with CSS.supports. Decision taken: the overlay stays on ::before; a user ::before state is not printed while the block has an overlay (the panel says so and offers Move to ::after). Gap 5 (canvas preview) already existed (snn-force-* classes); it now covers selector states too. Selector states are block-only for now; on global classes = later, owner's call.

## What SNN Block has today

- **Element states** (`SNN_Style::STATES`, engine/style.php), printed in this order so a later one wins:
  First (`:first-child`), Last (`:last-child`), Odd, Even, Hover, Focus within, Focus (`:focus-visible`), Active.
- **Class states** (`class:<name>`): a state while a class is on the block itself (`.is-open.x`), on its parent
  (`.is-open > .x`) or on any ancestor (`.is-open .x`), with a label; up to 12 per block; printed after the element states.
- Every state holds **base, tablet, mobile and custom CSS**, so a hover can differ per view.
- **Global classes carry states** too (same layer shape), so `.card:hover` is one place for every card.
- The state bar (cursor button next to the selector box) shows a dot on states that hold values; × goes back to Normal.
- Tests: states-test.php, class-states-test.php, hover-rules-test.php, hover-coverage-test.php.

## What Bricks offers (Bricks 2.4.x)

- Pseudo-classes in the selector box: `:hover`, `:active`, `:focus`, `:focus-visible`, `:focus-within`, `:visited`,
  `:first-child`, `:last-child`, `:nth-child()`, plus any typed pseudo-class (`:not(...)`, `:checked`).
- Pseudo-elements: `::before`, `::after` (with a Content field), `::placeholder`, `::selection`, `::marker`.
- Custom selectors on an element/class: `& > svg`, `& .title` — style a child the element has no control for.
- States work on global classes and per breakpoint, like ours.

## Gaps, by value

| Priority | Gap | Why it matters | Proposal |
|---|---|---|---|
| 1 | `::before` / `::after` | Decorative lines, quote marks, overlays, badges without extra blocks. Our overlay already uses `::before`, so a user `::before` must not clash with it. | Two pseudo-element states with a Content field; when the block has an overlay, the overlay moves to a wrapper rule or the user state uses `::after` only. Decide with the owner. |
| 2 | Custom child selector (`& > svg`, `& a`) | Icons inside buttons, links inside rich text (now that Text has Link to), list markers. | A "Custom selector" state: one text field, `&` = the block; validated like class names; per view. |
| 3 | Typed pseudo-class (`:nth-child(3n)`, `:not(:last-child)`, `:checked`, `:disabled`, `:visited`) | Grids of cards, separators between items, forms later. | Let the state menu accept a typed `:something(...)` with a strict whitelist regex; keep the eight fixed ones as presets. |
| 4 | `::placeholder`, `::selection`, `::marker` | Forms (base block "form" is on the foundations list), lists. | Add with the form and list blocks, not before. |
| 5 | Preview a state on the canvas | Hover values are edited without seeing them unless the mouse is on the block. | While a state is active in the panel, add a forced class on the canvas block (`.snn-force-hover`) and print the state rule for it in the editor only. Check what exists first (backlog #1 was a hover confusion). |
| 6 | Transition hint | A hover without a transition snaps. | When a hover state has values and the block has no transition, show a one-line hint with a "Add 0.3s" button. |

## Recommendation

Build 2 (custom child selector) and 5 (canvas preview) first: both are small, both remove daily friction, and 2 also
covers many cases people reach for `::before` for. Then 1 (`::before`/`::after`) after deciding how it lives next to the
overlay. 3 and 4 wait for the form/list base blocks.
