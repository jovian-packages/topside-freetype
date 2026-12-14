<?php

namespace Jovian\Fonts\FreeType\Fonts;

use FT_Face;
use FT_Library;
use Surface\Fonts\FontsAPI;

/**
 * Holds every ext-freetype call the font loader makes.
 */
class FreeTypeFontsAPI extends FontsAPI
{
    public function available(): bool
    {
        return extension_loaded('freetype');
    }

    /**
     * A new FreeType library instance; null when FreeType refuses.
     */
    public function initLibrary(): ?FT_Library
    {
        return FT_Init_FreeType($library) === 0 ? $library : null;
    }

    public function doneLibrary(FT_Library $library): bool
    {
        return FT_Done_FreeType($library) === 0;
    }

    /**
     * The face at $face_index in the file, opened, as its named instance $instance when that is over
     * 0: FreeType takes the instance in the upper 16 bits of the index. Null when FreeType refuses the
     * file, the face or the instance.
     */
    public function newFace(FT_Library $library, string $file, int $face_index, int $instance = 0): ?FT_Face
    {
        return FT_New_Face($library, $file, ($instance << 16) | $face_index, $face) === 0 ? $face : null;
    }

    public function doneFace(FT_Face $face): bool
    {
        return FT_Done_Face($face) === 0;
    }
}
