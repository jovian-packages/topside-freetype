# Log

## 2026-12-05

* **`unitsPerEm()` is `head`'s for every face.** FreeType's `units_per_EM` is 0 for a face it does not scale, so a bitmap face answered 0. It now reads `head`'s `Units_Per_EM` through `FT_Get_Sfnt_Table`, which FreeType keeps for every face it reads; the strike test asks for it. 27 passed on Homebrew PHP 8.4 NTS and ZTS, FreeType 2.15.0; with the record's field the test fails at 0. [face](architecture/face.md)

* **A bitmap face's metrics are its strike's.** FreeType sets no `units_per_EM` and no face ascender for a face it does not scale, so `metrics()` divided by zero for every bitmap face. It now selects the strike of the size asked for, refusing a size the face lacks as `mask()` does, and answers `size->metrics`' ascender, descender and line gap, which FreeType reads from `EBLC`. `TinyFont::strike()` takes the line's descent. 27 passed on Homebrew PHP 8.4 NTS and ZTS, FreeType 2.15.0; with the old `metrics()` the new test fails on the division. [face](architecture/face.md)

## 2026-12-04

* **The face over memory**, to topside's typography contracts. `outline()` answers an `OutlineMemory` over the glyph slot's `FT_Outline`, loaded unhinted at `units_per_EM` pixels, so its unit is `units_per_EM × 64`; no closure, no `Path`. `mask()` answers a bitmap face's pixels at one of its strikes, by address over `FT_Bitmap_Convert`'s copy, with `num_grays - 1` as full coverage; `sizes()` and `outlines()` are new. Both are lent until the face's next glyph. `glyph()` and `advance()` are gone: a run's glyphs and advances are the shaper's. [face](architecture/face.md)
* **A face closes when nothing holds it**, in an `FT_Library` of its own. The driver keeps a `WeakReference` a source; its `release()` is gone. A file with neither outlines nor fixed sizes is refused when it opens. [face](architecture/face.md)
* **Tests** read what a face lends with ext-posi, a test-only `require-dev` as in venusian-opengl: chosen points, contour ends and mask bytes, copied out by address. `TinyFont::strike()` writes a 1-bit bitmap-only font. 26 passed on Homebrew PHP 8.4 NTS and ZTS, FreeType 2.15.0, each piece of the face broken once first. [testing](runbooks/testing.md)

## 2026-11-17

* Created the bundle. README and SECURITY.md in the house style; `.github/workflows/tests.yml`. The suite runs in a workbench, never the repo root: `composer.dev.json` and the repo's own `vendor/` are gone. [testing](runbooks/testing.md)

## 2026-11-16

* **0.11.0**: the `freetype` font face driver for Topside's Typography, on ext-freetype. [face](architecture/face.md)
* **Variable fonts**: a source's coordinates are set when its face opens; one `FT_Face` a source key. Needs ext-freetype with `FT_Get_MM_Var`, `FT_Done_MM_Var` and `FT_Set_Var_Design_Coordinates`. [face](architecture/face.md)
* **TinyFont** (the tests' font writer) writes `fvar` with instance size 4 × axes + 4 and `gvar` x and y deltas as two packed arrays: FreeType reads any other instance size as a font that does not vary, and misreads a delta run that crosses from x into y. [testing](runbooks/testing.md)
* **FreeType versions differ on a damaged `gvar`**: 2.15 answers error 8 from `FT_Set_Var_Design_Coordinates`, 2.14 (Debian 13) from `FT_New_Face`. Both are a `TypographyException`. 26 passed on Homebrew PHP 8.4 NTS and ZTS, the Pi (FreeType 2.14) and Ubuntu 24.04 (2.13.2). [face](architecture/face.md)
