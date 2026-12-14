<?php

use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\Fonts\FontLoading;
use Surface\Fonts\FontsServiceProvider;
use Surface\Contracts\Drawing\Commands\FontSource;
use Jovian\Fonts\FreeType\Tests\Fixtures\RecordingLog;
use Jovian\Fonts\FreeType\Fonts\FreeTypeFontLoader;
use Jovian\Fonts\FreeType\Providers\FreeTypeServiceProvider;

/**
 * A font file each machine family installs, with a face in it other than the first where the file
 * holds several.
 */
function freetypeSystemFont(): FontSource
{
    return device_os_family() === 'mac'
        ? new FontSource('/System/Library/Fonts/Helvetica.ttc', 1)
        : new FontSource('/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf');
}

/**
 * A variable font file this machine family installs, whose default face is its regular and whose
 * first named instance is another style; null on a machine with neither file.
 */
function freetypeVariableFont(): ?string
{
    $results = null;

    foreach (['/System/Library/Fonts/SFNS.ttf', '/usr/share/fonts/opentype/cantarell/Cantarell-VF.otf'] as $file) {
        if (is_null($results) && is_file($file)) {
            $results = $file;
        }
    }

    return $results;
}

beforeEach(function () {
    $app = new RenderedInstance(dirname(__DIR__, 2));
    $app->registerInstance('config', new Repository([]));
    $app->registerInstance('log', new RecordingLog());

    test()->app = $app;
});

it('opens a system font into freetype once, refuses a face the file does not have, and closes it on release', function () {
    $source = freetypeSystemFont();
    $loader = new FreeTypeFontLoader(test()->app);
    $log = test()->app->make('log');

    expect($loader->load($source))->toBeNull()
        ->and($log->logged('its library is offline'))->toBeTrue()
        ->and($loader->bringOnline())->toBeTrue();

    $font = $loader->load($source);

    expect($font->native())->toBeInstanceOf(FT_Face::class)
        ->and($font->source()->file)->toBe(realpath($source->file))
        ->and($font->source()->face_index)->toBe($source->face_index)
        ->and($loader->load($source))->toBe($font)
        ->and($loader->load(new FontSource($source->file, 99)))->toBeNull()
        ->and($log->logged("face [99] instance [0] was not loaded: its library refused it."))->toBeTrue()
        ->and($loader->takeOffline())->toBeFalse();

    $font->release();

    expect($font->loaded())->toBeFalse()
        ->and($font->native())->toBeNull()
        ->and($loader->takeOffline())->toBeTrue()
        ->and($loader->online())->toBeFalse();
});

it('opens a variable font\'s named instance as a face of its own, beside the file\'s default face', function () {
    $file = freetypeVariableFont();
    $loader = new FreeTypeFontLoader(test()->app);

    expect($loader->bringOnline())->toBeTrue();

    $default = $loader->load(new FontSource($file));
    $instance = $loader->load(new FontSource($file, 0, [], 1));

    expect($default->native())->toBeInstanceOf(FT_Face::class)
        ->and($instance->native())->toBeInstanceOf(FT_Face::class)
        ->and($instance)->not->toBe($default)
        ->and($instance->source()->instance)->toBe(1)
        ->and($loader->load(new FontSource($file, 0, [], 1)))->toBe($instance)
        ->and($default->native()->style_name)->toBe('Regular')
        ->and($instance->native()->style_name)->not->toBe('Regular')
        ->and($loader->load(new FontSource($file, 0, [], 9999)))->toBeNull()
        ->and(test()->app->make('log')->logged('face [0] instance [9999] was not loaded: its library refused it.'))->toBeTrue();

    $default->release();
    $instance->release();

    expect($loader->takeOffline())->toBeTrue();
})->skip(fn (): bool => is_null(freetypeVariableFont()), 'this machine has no variable font file at a known path');

it('is added to topside\'s font loading manager by its provider, as "freetype"', function () {
    (new FontsServiceProvider(test()->app))->register();
    (new FreeTypeServiceProvider(test()->app))->register();

    $loader = FontLoading::driver('freetype');
    $font = $loader->load(freetypeSystemFont());

    expect($loader)->toBeInstanceOf(FreeTypeFontLoader::class)
        ->and($loader->online())->toBeTrue()
        ->and($font->native())->toBeInstanceOf(FT_Face::class);

    $font->release();

    expect($loader->takeOffline())->toBeTrue();
});
