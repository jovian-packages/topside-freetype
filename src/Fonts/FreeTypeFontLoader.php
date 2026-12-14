<?php

namespace Jovian\Fonts\FreeType\Fonts;

use FT_Library;
use Surface\Fonts\FontLoader;
use Surface\Fonts\LoadedFont;
use Surface\Contracts\Drawing\Commands\FontSource;

class FreeTypeFontLoader extends FontLoader
{
    /**
     * The process's one FreeType library instance, which every face this driver opens belongs to.
     */
    private static ?FT_Library $library = null;

    public function bringOnline(): bool
    {
        $results = $this->online();

        if (!$results) {
            /** @var FreeTypeFontsAPI $api */
            $api = $this->api;

            if (!$api->available()) {
                $this->logFailure('FreeType font library is not available: ext-freetype is not loaded.');
            } else {
                self::$library = $api->initLibrary();

                if (is_null(self::$library)) {
                    $this->logFailure('FreeType font library failed to initialize.');
                } else {
                    $results = $this->occupy(true);
                }
            }
        }

        return $results;
    }

    public function takeOffline(): bool
    {
        $results = true;

        if ($this->fontsLoaded()) {
            $this->logFailure('FreeType font library refused to go offline: a font is still open.');
            $results = false;
        } elseif ($this->occupied()) {
            /** @var FreeTypeFontsAPI $api */
            $api = $this->api;
            $api->doneLibrary(self::$library);
            self::$library = null;
            $this->occupy(false);
        }

        return $results;
    }

    public function library(): ?FT_Library
    {
        return self::$library;
    }

    protected function wireAPILibrary(): void
    {
        $this->api = new FreeTypeFontsAPI();
    }

    protected function factoryFont(FontSource $source): ?LoadedFont
    {
        return new FreeTypeLoadedFont($source, $this);
    }
}
