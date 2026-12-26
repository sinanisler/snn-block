# Onboarding and default set: decisions and draft (26 Dec 2026)

**Built the same evening as a first version: [../design-library.md](../design-library.md).** The prototype below is only the draft of it.

Next to the [pattern library](pattern-library-2026-12-26.md).

## Decided by the owner

- Presets instead of one fixed default set (changed 26 Dec 2026): people select a colour palette, create their design with it and can fine-tune everything.
- Neutral is one of the presets, and the one used when onboarding is skipped (our reading, not confirmed by the owner).
- Onboarding: palette first, then one of three ready designs shown in that palette, then fine-tune step by step. The preview beside the steps shows what is being built.
- "Skip" is on the first step (17 Dec 2026).

## Today

A new website has only black, white, the system font and seven fixed sizes (`SNN_Global_Styles::defaults()`). That is too little for patterns.

## Draft of the set of names

Every preset fills the same names with other values. The draft has 8 colour pairs, 5 backgrounds and 7 font pairs to choose from.

`onboarding-plan-2026-12-26/kit.js` in the dev site's folder: 11 colours (background, surface, text, text-soft, line, primary, on-primary, primary-text, accent, dark, on-dark), fluid text sizes and headings, spaces, corners, shadows, widths, two font names. Onboarding changes the values, never the names, so patterns keep working. All other colours are worked out from the main colour and the background.

Tested 26 Dec 2026, nothing saved: 215 colour sets stay above 4.5 to 1; the theme's own import read all 946 design files without losing a value. Scripts: `.build/onboarding/` (`test.js`, `test.php`, `proto.js`).

Mind when building:

- `defaults()` also applies to websites that never saved Global styles. Write the set when a new website is set up, so older ones do not change.
- An import never installs fonts. Install the font files first.
- Make pages only at the last step.

## Prototype, unfinished

https://prototype.sinan.im/snn-block/onboarding-plan-2026-12-26/prototype.html : 8 steps, 6 example trades, 9 designs, drawn pictures.

The prototype still asks for the design before the colours; the palette has to come first. Known faults: text on the opener "Card on picture" cannot be read in the tone "Main colour"; the design thumbnails are cut off on phones; the main goal does not change anything yet.
