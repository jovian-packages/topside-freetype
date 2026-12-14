<?php

namespace Jovian\Fonts\FreeType\Providers;

use Surface\Fonts\FontLoadingManager;
use Voyager\Contracts\Core\FrameworkCore;
use Voyager\NutsAndBolts\ServiceProvider;
use Jovian\Fonts\FreeType\Fonts\FreeTypeFontLoader;

class FreeTypeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->callAfterResolving(
            FontLoadingManager::class,
            fn(FontLoadingManager $loaders) => $loaders->extend(
                'freetype',
                fn(FrameworkCore $app) => new FreeTypeFontLoader($app),
            ),
        );
    }
}
