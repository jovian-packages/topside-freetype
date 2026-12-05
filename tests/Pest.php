<?php

declare(strict_types=1);

use Surface\NutsAndBolts\OutlineMemory;

if (! extension_loaded('freetype')) {
    throw new RuntimeException('ext-freetype is not loaded: build and enable php-io-extensions/freetype for this PHP.');
}

/** A directory for the fonts one test writes, removed after the test. */
function fontDirectory(): string
{
    $directory = sys_get_temp_dir().'/venusian-freetype-'.getmypid().'-'.bin2hex(random_bytes(4));
    mkdir($directory);
    register_shutdown_function(function () use ($directory): void {
        array_map('unlink', glob($directory.'/*') ?: []);
        @rmdir($directory);
    });

    return $directory;
}

/** The $count bytes at $address: copied into memory ext-posi holds, read there, and that memory freed. */
function bytesAt(int $address, int $count): string
{
    $copy = posi_mem_alloc($count);
    memcpy($copy, $address, $count);
    $bytes = posi_mem_read($copy, $count);
    posi_mem_free($copy);

    return $bytes;
}

/** The byte at an address. */
function byteAt(int $address): int
{
    return ord(bytesAt($address, 1));
}

/**
 * Point $i of an outline the face lends, read by the layout its fields give: [x, y, kind] in font units, y up, kind
 * 'on', 'quadratic' or 'cubic' from its tag.
 *
 * @return array{float, float, string}
 */
function pointAt(OutlineMemory $memory, int $i, float $unitsPerEm): array
{
    $integer = [2 => 's', 4 => 'l', 8 => 'q'][$memory->coordinateBytes];
    [, $x, $y] = unpack("{$integer}2", bytesAt($memory->xy + $i * $memory->pointStep, 2 * $memory->coordinateBytes));
    $scale = $unitsPerEm / $memory->unit;

    return [$x * $scale, $y * $scale, match (byteAt($memory->tags + $i) & $memory->tagBits) {
        $memory->onCurve => 'on',
        $memory->quadratic => 'quadratic',
        $memory->cubic => 'cubic',
    }];
}

/** Contour $c's last point number. */
function endAt(OutlineMemory $memory, int $c): int
{
    return unpack([2 => 'S', 4 => 'L'][$memory->endBytes], bytesAt($memory->ends + $c * $memory->endBytes, $memory->endBytes))[1];
}
