<?php

namespace Jovian\Typography\FreeType;

use FT_Face;
use FT_Library;
use Surface\Contracts\Typography\FontFace;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\FontSource;
use Surface\Typography\Faces\FontFaceDriver;
use WeakReference;

/**
 * 'freetype': faces FreeType opens, through ext-freetype. Each face is opened in an FT_Library of its own, done when
 * nothing holds the face; while something does, the same source answers the same face.
 */
class FreeTypeFontFaceDriver extends FontFaceDriver
{
    /** @var array<string, WeakReference<FreeTypeFontFace>> */
    private array $faces = [];

    public function driver(): string
    {
        return 'freetype';
    }

    /**
     * @throws TypographyException When FreeType cannot start, cannot open the source as a font, finds neither outlines
     *                             nor fixed sizes in it, or cannot set its coordinates or its size.
     */
    public function face(FontSource $source): FontFace
    {
        $key = $source->key();
        $held = isset($this->faces[$key]) ? $this->faces[$key]->get() : null;
        if (! is_null($held)) {
            return $held;
        }
        $this->faces = array_filter($this->faces, static fn (WeakReference $face): bool => ! is_null($face->get()));

        $error = FT_Init_FreeType($library);
        if ($error !== 0 || is_null($library)) {
            throw new TypographyException("FreeType cannot start: error {$error}.");
        }
        $error = FT_New_Face($library, $source->path, $source->index, $face);
        if ($error !== 0 || is_null($face)) {
            FT_Done_FreeType($library);
            throw new TypographyException("FreeType cannot open {$key} as a font: error {$error}.");
        }
        try {
            $this->instance($library, $face, $source);
            $this->size($face, $source);
        } catch (TypographyException $refused) {
            FT_Done_FreeType($library);

            throw $refused;
        }
        $opened = new FreeTypeFontFace($source, $library, $face);
        $this->faces[$key] = WeakReference::create($opened);

        return $opened;
    }

    /**
     * Sets the instance a source names as the face's design coordinates, once: each source is its own FT_Face. Every
     * axis of the font gets a value, in the font's axis order: the source's, or the axis's default. An axis the font
     * lacks is not passed; FreeType clamps a value to its axis. A font that does not vary is drawn as it is.
     *
     * @throws TypographyException When FreeType cannot read the axes of a variable font, or set them.
     */
    private function instance(FT_Library $library, FT_Face $face, FontSource $source): void
    {
        if ($source->variations === [] || ($face->face_flags & FT_FACE_FLAG_MULTIPLE_MASTERS) === 0) {
            return;
        }
        $error = FT_Get_MM_Var($face, $master);
        if ($error !== 0 || is_null($master)) {
            throw new TypographyException("FreeType cannot read the axes of {$source->key()}: error {$error}.");
        }
        $coordinates = [];
        foreach ($master->axis as $axis) {
            $tag = pack('N', $axis->tag);
            $coordinates[] = isset($source->variations[$tag])
                ? (int) round($source->variations[$tag] * 65536)
                : $axis->def;
        }
        FT_Done_MM_Var($library, $master);

        $error = FT_Set_Var_Design_Coordinates($face, count($coordinates), $coordinates);
        if ($error !== 0) {
            throw new TypographyException("FreeType cannot draw {$source->key()} at its coordinates: error {$error}.");
        }
    }

    /**
     * A face with outlines sized at its units per em in pixels, which FreeType gives for unrounded font units; a face
     * with fixed sizes is sized at a strike each time a mask is asked for.
     *
     * @throws TypographyException When the face has neither, or FreeType cannot size it.
     */
    private function size(FT_Face $face, FontSource $source): void
    {
        if (($face->face_flags & FT_FACE_FLAG_SCALABLE) === 0) {
            if ($face->num_fixed_sizes === 0) {
                throw new TypographyException("{$source->key()} has neither outlines nor fixed sizes for FreeType to read.");
            }

            return;
        }
        $error = FT_Set_Pixel_Sizes($face, 0, $face->units_per_EM);
        if ($error !== 0) {
            throw new TypographyException("FreeType cannot size {$source->key()} at its units per em: error {$error}.");
        }
    }
}
