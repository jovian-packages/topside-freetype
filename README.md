# jovian/venusian-freetype

FreeType for Venusian Topside's Typography: the `freetype` font face driver. FreeType reads the font file and answers its metrics, its outlines where FreeType keeps them, and a bitmap face's pixels, for TrueType, CFF, variable and bitmap-only fonts.

## Requirements

- Linux or macOS, PHP 8.4+.
- [ext-freetype](https://github.com/php-io-extensions/freetype) 0.11, built against FreeType 2.13.2 or later, from a source that has `FT_Bitmap_Convert`, `FT_Bitmap_Done`, `FT_Outline`'s fields and `FT_Face::$available_sizes`.
- The test suite also needs ext-posi, and the package does not. ext-posi reads the outlines and masks a face lends by address; it is in `require-dev` and `suggest`, never `require`. A test that needs it is skipped where it is not loaded.

## Install

```bash
composer require jovian/venusian-freetype
```

The provider registers `freetype` on Typography's faces manager. Name it in `config/typography.php`:

```php
'face' => 'freetype',
```

## Usage

Nothing changes in application code. Text is set through Typography, and the faces behind it are FreeType's:

```php
use Surface\Typography\Typography;

$text = Typography::set('Hello world', Typography::font('body'));
```

A face on its own:

```php
use Surface\NutsAndBolts\FontSource;

$face = app('typography.faces')->driver('freetype')->face(new FontSource('/Library/Fonts/SF-Pro.ttf', 0, ['wght' => 650]));

$face->unitsPerEm();                 // 2048
$face->metrics(14)->ascent;          // scaled to size 14
$outline = $face->outline(19);       // an OutlineMemory: where FreeType keeps glyph 19's points, at wght 650
$outline->unit;                      // 131072: 26.6 font units, 2048 × 64 to the em
```

## Behaviour

- **One face a source, while something holds it.** A source is a file, a face index and, for a variable font, its variation coordinates. Each face is opened with `FT_New_Face` in an `FT_Library` of its own, and closed with that library when nothing holds the face. While something does, the same source answers the same face. Two instances of one file never share a face.
- **Metrics.** FreeType's ascender, descender and height, scaled to the size asked for. The line gap is the height less the ascender and descender. FreeType takes the OS/2 typographic metrics when the font sets `USE_TYPO_METRICS`. A face FreeType does not scale has no units per em and no face ascender in FreeType's face record, so `unitsPerEm()` reads `head`'s for every face, and its metrics are its strike's at the size asked for, which must be one of its sizes, as FreeType sizes it (`FT_Select_Size`) from the strike's own line metrics in `EBLC`.
- **Outlines, by address.** A face FreeType scales has outlines and no sizes. It is sized at its units per em in pixels, and a glyph is loaded with `FT_LOAD_NO_HINTING | FT_LOAD_NO_BITMAP`, so its points are 26.6 font units, unrounded at any coordinates. `outline()` answers an `OutlineMemory` over the glyph slot's `FT_Outline`: its points, tags and contour ends where FreeType keeps them, TrueType points quadratic and CFF ones cubic, and the fill rule from `FT_OUTLINE_EVEN_ODD_FILL`.
- **A bitmap face's pixels, by address.** A face FreeType does not scale has no outlines, and its sizes are its strikes' `y_ppem`. `mask()` selects the strike of the size asked for, loads the glyph, and answers a `GlyphMask` over `FT_Bitmap_Convert`'s copy: a byte a pixel with the font's own values, and `num_grays` less one as full coverage. A glyph with no pixels answers `null`.
- **Lent.** An outline or a mask holds until the face is next asked for a glyph: FreeType loads the next glyph into the same slot, and the converted bitmap is given back with `FT_Bitmap_Done`. A reader copies what it keeps before it asks again.
- **Variable fonts.** The source's coordinates are set when its face opens (`FT_Set_Var_Design_Coordinates`). Every axis of the font gets a value, in the font's axis order: the source's, or the axis's default. An axis the font lacks is not passed, and FreeType clamps a value to its axis. Outlines follow `gvar`, and the ascender, descender and line gap `MVAR`, which FreeType applies to whichever metrics the face uses, `hhea` included. A font that does not vary is drawn as it is.
- **Refusals.** A `TypographyException` names the source and FreeType's error code for a file FreeType cannot open, a glyph it cannot load, coordinates it cannot set, a strike it cannot select, and a bitmap it cannot convert. A file with neither outlines nor fixed sizes is refused when it opens, and a mask at a size the face does not have is refused, naming the sizes it has.
- **No bytes in PHP.** Outlines and pixels reach their reader by address. No point and no pixel passes through PHP here.

## Testing

See [.okf/runbooks/testing.md](.okf/runbooks/testing.md). The tests write their own fonts, so they need no font installed.

## License

MIT. See [LICENSE](LICENSE).
