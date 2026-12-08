---
type: Module
title: Face
description: FreeTypeFontFaceDriver and FreeTypeFontFace, Typography's freetype face driver.
resource: src/FreeTypeFontFaceDriver.php
tags: [freetype, typography, fonts]
status: draft
generated: { by: claude-opus/5.5, at: 2026-12-05T16:00:00-05:00 }
sources:
  - id: driver
    resource: src/FreeTypeFontFaceDriver.php
    title: FreeTypeFontFaceDriver
  - id: face
    resource: src/FreeTypeFontFace.php
    title: FreeTypeFontFace
  - id: provider
    resource: src/Providers/VenusianFreeTypeServiceProvider.php
    title: VenusianFreeTypeServiceProvider
  - id: design
    resource: ../../venusian/topside/.okf/design/typography-build.md
    title: topside's typography design, second part
---

# Driver

Registered as `freetype` on `app('typography.faces')`.[^provider] `face($source)`: a `WeakReference` to each face opened, by `FontSource::key()` (path, index, coordinates); a face still held is answered again, and references to faces gone are dropped. Else `FT_Init_FreeType` for this face alone, then `FT_New_Face(path, index)`; error or null → `TypographyException` "FreeType cannot open <key> as a font: error <n>", the library done first.[^driver]

Variable fonts, in `instance()` at open: skipped when the source has no variations or the face lacks `FT_FACE_FLAG_MULTIPLE_MASTERS` (a font that does not vary is drawn as it is). Else `FT_Get_MM_Var`; one 16.16 value an axis in the font's axis order, the source's value for the axis's tag or `axis->def`; `FT_Done_MM_Var`; `FT_Set_Var_Design_Coordinates`. An axis the font lacks is not passed; FreeType clamps.[^driver]

Size, in `size()` at open: a face with `FT_FACE_FLAG_SCALABLE` gets `FT_Set_Pixel_Sizes(0, units_per_EM)`, so an unhinted load gives 26.6 font units unrounded, as `freetype.h` says to get them.[^design] A face without it and with `num_fixed_sizes` 0 is refused: "has neither outlines nor fixed sizes". Any refusal at open does the face's library, and with it the face.[^driver]

# Face

`unitsPerEm()`: `head`'s `Units_Per_EM`, read with `FT_Get_Sfnt_Table(FT_SFNT_HEAD)`, for every face; no `head` → "FreeType holds no head table for it". `glyphCount()`: the record's `num_glyphs`. `metrics($size)`: `ascender`, `-descender`, `height - ascender + descender`, each × size / em. For a face that does not scale FreeType sets no `units_per_EM` and no face ascender (`sfobjs.c`, `sfnt_load_face`, only for a scalable face or one with `sbix`), so its metrics are its strike's: the strike whose `y_ppem / 64` is the size, none → "has the sizes …, not …", selected with `FT_Select_Size`, then `size->metrics`' `ascender`, `-descender` and `height - ascender + descender`, each / 64. FreeType reads a strike's from `EBLC`'s horizontal line metrics, its height the ascender less the descender (`ttsbit.c`, `tt_face_load_strike_metrics`). `outlines()`: `FT_FACE_FLAG_SCALABLE`. `sizes()`: `[]` when it scales, else each of `available_sizes`' `y_ppem / 64`.[^face]

`outline($glyph)`: `null` without outlines. Else `FT_Load_Glyph(FT_LOAD_NO_HINTING | FT_LOAD_NO_BITMAP)` and an `OutlineMemory` over `glyph->outline`: `n_points`, `n_contours`; `points` with a step of two `FT_Pos` and a coordinate of one, a C long, `PHP_INT_SIZE` on Linux and macOS; `tags` through 3, `FT_CURVE_TAG_ON` / `_CONIC` / `_CUBIC`; `contours` two bytes an end; unit `units_per_EM × 64`; `EVEN_ODD` when `flags` has `FT_OUTLINE_EVEN_ODD_FILL`, else `NON_ZERO`; the face as owner. A load error throws.[^face]

`mask($glyph, $size)`: the strike whose `y_ppem / 64` is the size, compared exactly; none → "has the sizes …, not …", or for a face that scales "it has no pixel sizes". `FT_Select_Size`, `FT_Load_Glyph(FT_LOAD_DEFAULT)`; a bitmap with no width or rows → `null`. Else `FT_Bitmap_Init`, `FT_Bitmap_Convert(alignment 1)` and a `GlyphMask` over the target: `buffer`, `width`, `rows`, `pitch`, left `bitmap_left`, top `-bitmap_top` (y down), `ONE_BYTE`, full `num_grays - 1`, the face as owner.[^face]

Lent: every load first gives the last converted bitmap back with `FT_Bitmap_Done`, and FreeType loads into the one slot, so what either call answered holds until the next. `__destruct` gives back the bitmap and does the face's library, which closes the face.[^face]

# Measured

FreeType 2.15.0 (Homebrew), 2.14 (Debian 13), 2.13.2 (Ubuntu 24.04), unless one is named:

* `USE_TYPO_METRICS` set → the record's ascender, descender and height are the OS/2 typographic ones.
* `MVAR` `hasc` is added to the ascender whichever metrics the face uses: `hhea` 800 → 900 and typographic 700 → 800 at the axis maximum, with a delta of 100.
* An `fvar` whose instance size is not 4 × axes + 4 (or + 6): no `FT_FACE_FLAG_MULTIPLE_MASTERS`, `FT_Get_MM_Var` answers 6.
* A `gvar` of 0xFF bytes: error 8 from `FT_Set_Var_Design_Coordinates` on 2.15, from `FT_New_Face` on 2.14.
* SF-Pro.ttf at `wght` 650: em 2048, 'A' is glyph 19.
* 2.15.0: at `units_per_EM` pixels, unhinted, a TrueType point of the em 2048 and a CFF point of the em 1000 read as the font unit × 64. Neither outline has `FT_OUTLINE_EVEN_ODD_FILL`.
* 2.15.0: a 1-bit `EBLC`/`EBDT` strike of 8 ppem has `y_ppem` 512; its glyph converts to a byte a pixel, 1 for a set pixel, `num_grays` 2.

[^driver]: FreeTypeFontFaceDriver
[^face]: FreeTypeFontFace
[^provider]: VenusianFreeTypeServiceProvider
[^design]: topside's typography design, "No hinting" and the `jovian/venusian-freetype` row of stage 4
