<?php

namespace Jovian\Fonts\FreeType\Fonts;

use FT_Face;
use Surface\Fonts\LoadedFont;

/**
 * A font face opened by FreeType. Its handle is the FT_Face that HarfBuzz and Cairo take.
 */
class FreeTypeLoadedFont extends LoadedFont
{
    protected function open(): ?FT_Face
    {
        $results = null;

        /** @var FreeTypeFontLoader $loader */
        $loader = $this->loader;
        $library = $loader->library();

        if (!is_null($library)) {
            /** @var FreeTypeFontsAPI $api */
            $api = $loader->api();
            $results = $api->newFace($library, $this->source->file, $this->source->face_index, $this->source->instance);
        }

        return $results;
    }

    protected function close(): void
    {
        /** @var FreeTypeFontsAPI $api */
        $api = $this->loader->api();
        $api->doneFace($this->native);
    }
}
