<?php

namespace Jovian\Typography\FreeType;

use FT_Bitmap;
use FT_Face;
use FT_GlyphSlot;
use FT_Library;
use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\Typography\MaskDepth;
use Surface\Contracts\Typography\FontFace;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\FaceMetrics;
use Surface\NutsAndBolts\FontSource;
use Surface\NutsAndBolts\GlyphMask;
use Surface\NutsAndBolts\OutlineMemory;

/**
 * A face FreeType opened, in a library of its own: what FreeType reads from the file, as FreeType reads it. Metrics
 * are the face's ascender, descender and height, and for a face with fixed sizes its strike's. A face with outlines
 * is sized at its units per em in pixels, so an outline loaded unhinted lies in 26.6 font units, unrounded at any
 * coordinates; a face with fixed sizes gives each glyph's pixels at one of its strikes, converted to a byte a pixel.
 * What it lends lies where FreeType keeps it, in the glyph slot or the converted bitmap, until the face is next asked
 * for a glyph. Closed when nothing holds it.
 */
final class FreeTypeFontFace implements FontFace
{
    /** The bitmap FT_Bitmap_Convert last wrote, lent until the next glyph. */
    private ?FT_Bitmap $converted = null;

    public function __construct(
        private readonly FontSource $source,
        private readonly FT_Library $library,
        private readonly FT_Face $face,
    ) {}

    public function source(): FontSource
    {
        return $this->source;
    }

    /**
     * head's units per em, for every face. FreeType sets units_per_EM only for a face it scales (sfobjs.c,
     * sfnt_load_face), and keeps head's for every face it reads, answered by FT_Get_Sfnt_Table.
     *
     * @throws TypographyException When the face has no head table.
     */
    public function unitsPerEm(): int
    {
        return FT_Get_Sfnt_Table($this->face, FT_SFNT_HEAD)?->Units_Per_EM
            ?? throw new TypographyException("Cannot read {$this->source->key()}: FreeType holds no head table for it.");
    }

    public function glyphCount(): int
    {
        return $this->face->num_glyphs;
    }

    /**
     * A face with outlines: its ascender, descender and line gap scaled to the size. A face with fixed sizes: those of
     * its strike whose y_ppem is the size, as FreeType sizes it, from the strike's own line metrics; FreeType sets no
     * units per em and no face ascender for a face it does not scale (sfobjs.c, sfnt_load_face).
     *
     * @throws TypographyException When the face has fixed sizes and not the size, or FreeType cannot select it.
     */
    public function metrics(float $size): FaceMetrics
    {
        if (! $this->outlines()) {
            $this->select($size);
            $strike = $this->face->size->metrics;

            return new FaceMetrics(
                $strike->ascender / 64,
                -$strike->descender / 64,
                ($strike->height - $strike->ascender + $strike->descender) / 64,
            );
        }
        $scale = $size / $this->face->units_per_EM;

        // height is FreeType's baseline-to-baseline distance: ascender - descender + line gap
        return new FaceMetrics(
            $this->face->ascender * $scale,
            -$this->face->descender * $scale,
            ($this->face->height - $this->face->ascender + $this->face->descender) * $scale,
        );
    }

    /** The y_ppem of each strike, in pixels, for a face FreeType does not scale. */
    public function sizes(): array
    {
        if ($this->outlines()) {
            return [];
        }

        return array_map(static fn (\FT_Bitmap_Size $strike): float => $strike->y_ppem / 64, $this->face->available_sizes);
    }

    public function outlines(): bool
    {
        return ($this->face->face_flags & FT_FACE_FLAG_SCALABLE) !== 0;
    }

    /**
     * FreeType's FT_Outline for the glyph, loaded unhinted and without its bitmap: points are FT_Vector, two FT_Pos,
     * a C long each, the size of a PHP int on every platform ext-freetype builds for; tags are a byte a point, read
     * through FT_CURVE_TAG's mask of 3; contour ends are two bytes each. FT_OUTLINE_EVEN_ODD_FILL says the fill rule.
     *
     * @throws TypographyException When FreeType cannot load the glyph.
     */
    public function outline(int $glyph): ?OutlineMemory
    {
        if (! $this->outlines()) {
            return null;
        }
        $outline = $this->load($glyph, FT_LOAD_NO_HINTING | FT_LOAD_NO_BITMAP)->outline;

        return new OutlineMemory(
            $outline->n_points,
            $outline->n_contours,
            $outline->points,
            2 * PHP_INT_SIZE,
            PHP_INT_SIZE,
            $outline->tags,
            3,
            FT_CURVE_TAG_ON,
            FT_CURVE_TAG_CONIC,
            FT_CURVE_TAG_CUBIC,
            $outline->contours,
            2,
            $this->face->units_per_EM * 64,
            ($outline->flags & FT_OUTLINE_EVEN_ODD_FILL) !== 0 ? FillRule::EVEN_ODD : FillRule::NON_ZERO,
            $this,
        );
    }

    /**
     * The glyph's pixels at the strike whose y_ppem is the size, as FT_Bitmap_Convert gives them a byte each with the
     * font's own values; num_grays less one is full coverage.
     *
     * @throws TypographyException When the size is not one of sizes(), or FreeType cannot select it, load the glyph or
     *                             convert its bitmap.
     */
    public function mask(int $glyph, float $size): ?GlyphMask
    {
        if ($this->outlines()) {
            throw new TypographyException("The face {$this->source->key()} scales its outlines; it has no pixel sizes.");
        }
        $this->lend();
        $this->select($size);
        $slot = $this->load($glyph, FT_LOAD_DEFAULT);
        if ($slot->bitmap->width === 0 || $slot->bitmap->rows === 0) {
            return null;
        }
        FT_Bitmap_Init($target);
        $error = FT_Bitmap_Convert($this->library, $slot->bitmap, $target, 1);
        if ($error !== 0) {
            FT_Bitmap_Done($this->library, $target);
            throw new TypographyException("FreeType cannot convert glyph {$glyph} of {$this->source->key()}: error {$error}.");
        }
        $this->converted = $target;

        return new GlyphMask(
            $target->buffer, $target->width, $target->rows, $target->pitch,
            $slot->bitmap_left, -$slot->bitmap_top, MaskDepth::ONE_BYTE, $target->num_grays - 1, $this,
        );
    }

    /** Its library done, and with it the face and anything still lent. */
    public function __destruct()
    {
        $this->lend();
        FT_Done_FreeType($this->library);
    }

    /**
     * Sizes the face at its strike whose y_ppem is the size.
     *
     * @throws TypographyException When the size is not one of sizes(), or FreeType cannot select it.
     */
    private function select(float $size): void
    {
        $strike = array_search($size, $this->sizes(), true);
        if ($strike === false) {
            throw new TypographyException("The face {$this->source->key()} has the sizes ".implode(', ', $this->sizes()).", not {$size}.");
        }
        $error = FT_Select_Size($this->face, $strike);
        if ($error !== 0) {
            throw new TypographyException("FreeType cannot select the size {$size} of {$this->source->key()}: error {$error}.");
        }
    }

    /** The bitmap lent by the last mask(), given back to FreeType: the face is asked for another glyph. */
    private function lend(): void
    {
        if (! is_null($this->converted)) {
            $converted = $this->converted;
            $this->converted = null;
            FT_Bitmap_Done($this->library, $converted);
        }
    }

    /** @throws TypographyException When FreeType cannot load the glyph. */
    private function load(int $glyph, int $flags): FT_GlyphSlot
    {
        $this->lend();
        $error = FT_Load_Glyph($this->face, $glyph, $flags);
        if ($error !== 0) {
            throw new TypographyException("FreeType cannot load glyph {$glyph} of {$this->source->key()}: error {$error}.");
        }

        return $this->face->glyph;
    }
}
