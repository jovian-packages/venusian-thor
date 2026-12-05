<?php

declare(strict_types=1);

use Surface\Contracts\Engines\Capability;
use Surface\Contracts\Engines\FrameHolds;
use Surface\Contracts\Engines\GlyphCapability;
use Surface\Contracts\Engines\GlyphEngine;
use Surface\Contracts\Graphics\Painter;
use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\NutsAndBolts\Affine;
use Surface\NutsAndBolts\LinearGradient;

it('implements GlyphEngine and supports runs and masks while still reporting no quadratic path segments', function (): void {
    $engine = engine();

    expect($engine)->toBeInstanceOf(GlyphEngine::class)
        ->and($engine->supportsGlyphs(GlyphCapability::RUNS))->toBeTrue()
        ->and($engine->supportsGlyphs(GlyphCapability::MASKS))->toBeTrue()
        ->and($engine->supports(Capability::QUADRATIC_SEGMENTS))->toBeFalse();
});

it('draws TrueType quadratic runs via masks without missing QUADRATIC_SEGMENTS, and straight runs via outlines', function (): void {
    $path = writeTempFont(testTrueTypeFont('ThorTTF'), 'ttf');
    try {
        configurePhpTypography([$path]);
        $box = typesetRun('A', 'ThorTTF', 100.0);
        $arch = typesetRun('O', 'ThorTTF', 100.0);
        $gradient = new LinearGradient(0.0, 0.0, 60.0, 0.0, [[0.0, red()], [0.4, red()], [0.6, blue()], [1.0, blue()]]);

        $frame = frame();
        $response = execute($frame, scene(
            fn (Painter $p) => $p->glyphs($box, red()),
            fn (Painter $p) => $p->transform(Affine::translation(40.0, 0.0))->glyphs($arch, $gradient),
        ));

        expect($response->missed)->toBe([])
            ->and(rgba($frame, 20, 50))->toBe([255, 0, 0, 255])
            ->and(rgba($frame, 55, 70))->toBe([255, 0, 0, 255])
            ->and(rgba($frame, 85, 70))->toBe([0, 0, 255, 255])
            ->and(rgba($frame, 70, 10))->toBe([0, 0, 0, 0]);
    } finally {
        @unlink($path);
    }
});

it('draws CFF cubic outline runs cleanly and honors non-zero and even-odd fill rules', function (): void {
    $path = writeTempFont(testCffFont('ThorCFF'), 'otf');
    try {
        configurePhpTypography([$path]);
        $cubic = typesetRun('B', 'ThorCFF', 100.0);
        $nz = nestedSquaresRun(FillRule::NON_ZERO, 100.0);
        $eo = nestedSquaresRun(FillRule::EVEN_ODD, 100.0);

        $frame = frame();
        $response = execute($frame, scene(
            fn (Painter $p) => $p->glyphs($cubic, blue()),
            fn (Painter $p) => $p->transform(Affine::translation(0.0, 50.0))->glyphs($nz, red()),
            fn (Painter $p) => $p->transform(Affine::translation(50.0, 50.0))->glyphs($eo, blue()),
        ));

        expect($response->missed)->toBe([])
            ->and(rgba($frame, 30, 55))->toBe([0, 0, 255, 255])
            ->and(rgba($frame, 20, 80))->toBe([255, 0, 0, 255])
            ->and(rgba($frame, 55, 80))->toBe([0, 0, 255, 255])
            ->and(rgba($frame, 70, 80))->toBe([0, 0, 0, 0]);
    } finally {
        @unlink($path);
    }
});

it('draws bitmap-face runs through masks with solid, partial coverage, gradient, clip and group opacity', function (): void {
    $solid = bitmapRun(8, 8, left: 0, top: 0);
    $partial = bitmapRun(6, 6, left: 0, top: 0, coverage: 128);
    $gradient = new LinearGradient(0.0, 0.0, 8.0, 0.0, [[0.0, red()], [0.4, red()], [0.6, blue()], [1.0, blue()]]);

    $root = recorder()->group();
    $root->add(recorder()->record(fn (Painter $p) => $p->transform(Affine::translation(10.0, 10.0))->glyphs($solid, red())));
    $root->add(recorder()->record(fn (Painter $p) => $p->transform(Affine::translation(30.0, 10.0))->glyphs($solid, $gradient)));
    $root->add(recorder()->record(fn (Painter $p) => $p->transform(Affine::translation(50.0, 10.0))->glyphs($partial, red())));
    $root->add(recorder()->record(fn (Painter $p) => $p->save()->clip(box($p, 70.0, 0.0, 74.0, 100.0))->transform(Affine::translation(70.0, 10.0))->glyphs($solid, blue())->restore()));

    $half = recorder()->group()->setOpacity(0.5);
    $half->add(recorder()->record(fn (Painter $p) => $p->transform(Affine::translation(10.0, 40.0))->glyphs($solid, red())));
    $root->add($half);

    $frame = frame();
    $response = execute($frame, $root);
    $halfPixel = rgba($frame, 14, 44);
    $partialPixel = rgba($frame, 53, 13);

    expect($response->missed)->toBe([])
        ->and(rgba($frame, 14, 14))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 18, 14))->toBe([0, 0, 0, 0])
        ->and(rgba($frame, 31, 14))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 37, 14))->toBe([0, 0, 255, 255])
        ->and($partialPixel[0])->toBeGreaterThanOrEqual(127)->toBeLessThanOrEqual(128)
        ->and($partialPixel[3])->toBeGreaterThanOrEqual(127)->toBeLessThanOrEqual(128)
        ->and(rgba($frame, 72, 14))->toBe([0, 0, 255, 255])
        ->and(rgba($frame, 76, 14))->toBe([0, 0, 0, 0])
        ->and($halfPixel[0])->toBeGreaterThanOrEqual(126)->toBeLessThanOrEqual(129)
        ->and($halfPixel[3])->toBeGreaterThanOrEqual(126)->toBeLessThanOrEqual(129);
});

it('snaps upright glyph masks to whole device pixels under picture and group translations and caches one ThorVGPicture across scales', function (): void {
    $run = bitmapRun(4, 4, left: 0, top: 0);
    $picture = recorder()->record(fn (Painter $p) => $p->transform(Affine::translation(10.3, 20.7))->glyphs($run, red()));

    $root = recorder()->group();
    $root->add($picture);

    // Scale 1.0: floor(10.3 + 0.5) = 10, floor(20.7 + 0.5) = 21 -> crisp 4x4 at (10..13, 21..24).
    $f1 = frame(1.0);
    expect(execute($f1, $root)->missed)->toBe([])
        ->and(rgba($f1, 10, 21))->toBe([255, 0, 0, 255])
        ->and(rgba($f1, 13, 24))->toBe([255, 0, 0, 255])
        ->and(rgba($f1, 9, 21))->toBe([0, 0, 0, 0])
        ->and(rgba($f1, 14, 21))->toBe([0, 0, 0, 0]);

    $kept = engine()->kept[$picture];

    // Same picture at scale 2.0: floor(20.6 + 0.5) = 21, floor(41.4 + 0.5) = 41 -> crisp 8x8 at (21..28, 41..48).
    $f2 = frame(2.0);
    expect(execute($f2, $root)->missed)->toBe([])
        ->and(engine()->kept[$picture])->toBe($kept)
        ->and(rgba($f2, 21, 41))->toBe([255, 0, 0, 255])
        ->and(rgba($f2, 28, 48))->toBe([255, 0, 0, 255])
        ->and(rgba($f2, 20, 41))->toBe([0, 0, 0, 0])
        ->and(rgba($f2, 29, 41))->toBe([0, 0, 0, 0]);

    // Group-level fractional translation: (15.7, 25.3) -> crisp 4x4 at (16..19, 25..28).
    $plain = recorder()->record(fn (Painter $p) => $p->glyphs($run, blue()));
    $groupRoot = recorder()->group();
    $moved = recorder()->group()->setTransform(Affine::translation(15.7, 25.3));
    $moved->add($plain);
    $groupRoot->add($moved);

    $f3 = frame(1.0);
    expect(execute($f3, $groupRoot)->missed)->toBe([])
        ->and(rgba($f3, 16, 25))->toBe([0, 0, 255, 255])
        ->and(rgba($f3, 19, 28))->toBe([0, 0, 255, 255])
        ->and(rgba($f3, 15, 25))->toBe([0, 0, 0, 0])
        ->and(rgba($f3, 20, 25))->toBe([0, 0, 0, 0]);
});

it('transforms glyph masks under rotation and works with LAST_DRAW partial redraws and BACKDROP', function (): void {
    $run = bitmapRun(8, 4, left: 0, top: 0);
    $grad = new LinearGradient(0.0, 0.0, 8.0, 0.0, [[0.0, red()], [0.4, red()], [0.6, blue()], [1.0, blue()]]);
    $rotated = Affine::translation(50.0, 20.0)->multiply(Affine::rotation(M_PI / 2.0));
    $fRot = drawn(scene(fn (Painter $p) => $p->transform($rotated)->glyphs($run, $grad)));

    expect(rgba($fRot, 48, 22))->toBe([255, 0, 0, 255])
        ->and(rgba($fRot, 48, 26))->toBe([0, 0, 255, 255])
        ->and(rgba($fRot, 55, 22))->toBe([0, 0, 0, 0]);

    // LAST_DRAW: unchanged -> zero dirty regions; moved -> old place cleared, new place drawn.
    $root = recorder()->group();
    $holder = recorder()->group()->setTransform(Affine::translation(10.0, 10.0));
    $holder->add(recorder()->record(fn (Painter $p) => $p->glyphs($run, red())));
    $root->add($holder);

    $frame = frame();
    held($frame, FrameHolds::NOTHING, list_of($root));
    $still = held($frame, FrameHolds::LAST_DRAW, list_of($root));
    expect($still->changed)->toBe([]);

    $holder->setTransform(Affine::translation(40.0, 40.0));
    held($frame, FrameHolds::LAST_DRAW, list_of($root));
    expect(rgba($frame, 14, 12))->toBe([0, 0, 0, 0])
        ->and(rgba($frame, 44, 42))->toBe([255, 0, 0, 255]);

    // BACKDROP: draws blue glyph over the existing red glyph frame without clearing.
    $over = scene(fn (Painter $p) => $p->transform(Affine::translation(70.0, 10.0))->glyphs($run, blue()));
    held($frame, FrameHolds::BACKDROP, list_of($over));
    expect(rgba($frame, 44, 42))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 74, 12))->toBe([0, 0, 255, 255]);
});

it('draws empty whitespace runs cleanly with no missed capabilities', function (): void {
    $path = writeTempFont(testTrueTypeFont('EmptyTTF'), 'ttf');
    try {
        configurePhpTypography([$path]);
        $space = typesetRun(' ', 'EmptyTTF', 100.0);
        $frame = frame();

        expect(execute($frame, scene(fn (Painter $p) => $p->glyphs($space, red())))->missed)->toBe([])
            ->and(rgba($frame, 20, 20))->toBe([0, 0, 0, 0]);
    } finally {
        @unlink($path);
    }
});
