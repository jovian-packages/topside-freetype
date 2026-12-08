<?php

declare(strict_types=1);

use Jovian\Typography\FreeType\FreeTypeFontFaceDriver;
use Jovian\Typography\FreeType\Tests\Fixtures\TinyFont;
use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\Typography\MaskDepth;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\FontSource;

/*
 * The FreeType face: each test writes a font holding known values and checks the face answers
 * exactly those, as FreeType reads them, where FreeType keeps them.
 */

beforeEach(function (): void {
    $this->directory = fontDirectory();
    $this->driver = new FreeTypeFontFaceDriver();
});

it('reads the em and the glyph count, and scales the ascender, descender and line gap to a size', function (): void {
    $font = new TinyFont();   // hhea 800 / -200 / 90
    $font->unitsPerEm = 2000;
    $font->simple(500, []);
    $typo = new TinyFont();   // OS/2 typographic 700 / -300 / 50, used when USE_TYPO_METRICS is set
    $typo->useTypoMetrics = true;

    $face = $this->driver->face(new FontSource($font->write("{$this->directory}/face.ttf")));
    $metrics = $face->metrics(20);
    $typoMetrics = $this->driver->face(new FontSource($typo->write("{$this->directory}/typo.ttf")))->metrics(20);

    expect([$face->unitsPerEm(), $face->glyphCount()])->toBe([2000, 2])
        ->and([$metrics->ascent, $metrics->descent, $metrics->lineGap])->toEqualWithDelta([8.0, 2.0, 0.9], 1e-9)
        ->and([$typoMetrics->ascent, $typoMetrics->descent, $typoMetrics->lineGap])->toEqualWithDelta([14.0, 6.0, 1.0], 1e-9);
});

it('says a face of outlines has outlines and no sizes', function (): void {
    $face = $this->driver->face(new FontSource((new TinyFont())->write("{$this->directory}/face.ttf")));

    expect($face->outlines())->toBeTrue()
        ->and($face->sizes())->toBe([]);
});

it('lends a TrueType outline where FreeType keeps it, in 26.6 units of the em, quadratic, by the non-zero rule', function (): void {
    $font = new TinyFont();
    $font->unitsPerEm = 2048;
    $square = $font->simple(600, [[[0, 0, true], [0, 700, true], [500, 700, true], [500, 0, true]]]);
    $two = $font->simple(400, [[[0, 0, true], [200, 400, false], [400, 0, true]], [[100, 100, true], [150, 150, true], [200, 100, true]]]);
    $face = $this->driver->face(new FontSource($font->write("{$this->directory}/face.ttf")));

    $outline = $face->outline($square);
    expect([$outline->points, $outline->contours, $outline->unit, $outline->rule])->toBe([4, 1, 2048 * 64, FillRule::NON_ZERO])
        ->and($outline->owner)->toBe($face)
        ->and([pointAt($outline, 0, 2048), pointAt($outline, 2, 2048), endAt($outline, 0)])->toBe([[0.0, 0.0, 'on'], [500.0, 700.0, 'on'], 3]);

    $outline = $face->outline($two);
    expect([$outline->points, $outline->contours])->toBe([6, 2])
        ->and([pointAt($outline, 1, 2048), pointAt($outline, 2, 2048), pointAt($outline, 4, 2048)])
        ->toBe([[200.0, 400.0, 'quadratic'], [400.0, 0.0, 'on'], [150.0, 150.0, 'on']])
        ->and([endAt($outline, 0), endAt($outline, 1)])->toBe([2, 5])
        ->and($face->outline(0)->points)->toBe(0);
})->skip(! function_exists('posi_mem_read'), 'needs ext-posi to read an outline\'s memory');

it('lends a CFF outline as cubic curves', function (): void {
    $font = new TinyFont();
    $font->simple(500, []);
    // glyph 1: 0 0 rmoveto, 100 0 0 100 -100 0 rrcurveto, endchar
    $font->cff = true;
    $font->cffTable = TinyFont::cffTableOf(["\x0E", "\x8B\x8B\x15\xEF\x8B\x8B\xEF\x27\x8B\x08\x0E"]);
    $face = $this->driver->face(new FontSource($font->write("{$this->directory}/face.otf")));

    $outline = $face->outline(1);
    expect([$outline->points, $outline->contours, endAt($outline, 0)])->toBe([4, 1, 3])
        ->and([pointAt($outline, 0, 1000), pointAt($outline, 1, 1000), pointAt($outline, 2, 1000), pointAt($outline, 3, 1000)])
        ->toBe([[0.0, 0.0, 'on'], [100.0, 0.0, 'cubic'], [100.0, 100.0, 'cubic'], [0.0, 100.0, 'on']]);
})->skip(! function_exists('posi_mem_read'), 'needs ext-posi to read an outline\'s memory');

it('lends each glyph in turn where FreeType keeps it, the face its owner', function (): void {
    $font = new TinyFont();
    $square = $font->simple(600, [[[0, 0, true], [0, 700, true], [500, 700, true], [500, 0, true]]]);
    $triangle = $font->simple(600, [[[10, 10, true], [20, 30, true], [30, 10, true]]]);
    $face = $this->driver->face(new FontSource($font->write("{$this->directory}/face.ttf")));

    $first = $face->outline($square);
    $read = [pointAt($first, 1, 1000), pointAt($first, 3, 1000)];
    $next = $face->outline($triangle);

    expect($read)->toBe([[0.0, 700.0, 'on'], [500.0, 0.0, 'on']])
        ->and([$next->points, pointAt($next, 1, 1000), endAt($next, 0)])->toBe([3, [20.0, 30.0, 'on'], 2])
        ->and([$first->owner, $next->owner])->toBe([$face, $face]);
})->skip(! function_exists('posi_mem_read'), 'needs ext-posi to read an outline\'s memory');

it('refuses a glyph FreeType cannot load', function (): void {
    $face = $this->driver->face(new FontSource((new TinyFont())->write("{$this->directory}/face.ttf")));

    expect(fn () => $face->outline(5))->toThrow(TypographyException::class, 'cannot load glyph 5');
});

it('lends a bitmap face\'s pixels at its strike, a byte each with the font\'s own values, and no outline', function (): void {
    $path = TinyFont::strike("{$this->directory}/strike.ttf", 8, [
        '#.......',
        '........',
        '........',
        '...##...',
        '........',
        '........',
        '........',
        '.......#',
    ]);
    $face = $this->driver->face(new FontSource($path));
    $mask = $face->mask(1, 8.0);

    expect([$face->outlines(), $face->sizes(), $face->outline(1), $face->unitsPerEm()])->toBe([false, [8.0], null, 1000])
        ->and([$mask->width, $mask->height, $mask->stride, $mask->left, $mask->top, $mask->depth, $mask->full])
        ->toBe([8, 8, 8, 0, -8, MaskDepth::ONE_BYTE, 1])
        ->and($mask->owner)->toBe($face)
        ->and([byteAt($mask->address), byteAt($mask->address + 1), byteAt($mask->address + 3 * 8 + 3), byteAt($mask->address + 7 * 8 + 7)])
        ->toBe([1, 0, 1, 1])
        ->and($face->mask(0, 8.0))->toBeNull();
})->skip(! function_exists('posi_mem_read'), 'needs ext-posi to read a mask\'s memory');

it('answers a bitmap face\'s line metrics as its strike\'s, which FreeType reads from EBLC', function (): void {
    $face = $this->driver->face(new FontSource(TinyFont::strike("{$this->directory}/strike.ttf", 8, array_fill(0, 8, '#'), descent: 2)));
    $metrics = $face->metrics(8.0);

    expect([$metrics->ascent, $metrics->descent, $metrics->lineGap])->toBe([6.0, 2.0, 0.0])
        ->and(fn () => $face->metrics(9.0))->toThrow(TypographyException::class, 'has the sizes 8, not 9');
});

it('refuses a mask at a size the face does not have, and of a face that scales', function (): void {
    $strike = $this->driver->face(new FontSource(TinyFont::strike("{$this->directory}/strike.ttf", 8, ['#'])));
    $scales = $this->driver->face(new FontSource((new TinyFont())->write("{$this->directory}/face.ttf")));

    expect(fn () => $strike->mask(1, 9.0))->toThrow(TypographyException::class, 'has the sizes 8, not 9')
        ->and(fn () => $scales->mask(0, 8.0))->toThrow(TypographyException::class, 'it has no pixel sizes');
});

it('opens a face of a collection by its index', function (): void {
    $regular = new TinyFont();
    $tall = new TinyFont();
    $tall->hhea = [900, -100, 0];
    $path = TinyFont::collection("{$this->directory}/pair.ttc", $regular, $tall);

    expect($this->driver->face(new FontSource($path, 1))->metrics(1000)->ascent)->toEqual(900.0)
        ->and($this->driver->face(new FontSource($path, 0))->metrics(1000)->ascent)->toEqual(800.0);
});

it('answers one face a source while something holds it, and opens it again once nothing does', function (): void {
    $source = new FontSource((new TinyFont())->write("{$this->directory}/face.ttf"));
    $face = $this->driver->face($source);

    expect($this->driver->face(new FontSource($source->path)))->toBe($face);

    $held = WeakReference::create($face);
    unset($face);

    expect($held->get())->toBeNull()
        ->and($this->driver->face($source)->unitsPerEm())->toBe(1000);
});

it('refuses a file that is not a font, and one that is missing, as a TypographyException', function (): void {
    file_put_contents("{$this->directory}/text.ttf", 'not a font at all');

    expect(fn () => $this->driver->face(new FontSource("{$this->directory}/text.ttf")))->toThrow(TypographyException::class, 'cannot open')
        ->and(fn () => $this->driver->face(new FontSource("{$this->directory}/none.ttf")))->toThrow(TypographyException::class, 'cannot open');
});
