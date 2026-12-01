<?php

declare(strict_types=1);

use Surface\NutsAndBolts\Stroke;
use Surface\Contracts\Engines\Frame;
use Surface\Contracts\Graphics\Painter;
use Surface\NutsAndBolts\LinearGradient;
use Surface\NutsAndBolts\RadialGradient;
use Surface\Contracts\NutsAndBolts\GradientSpread;

/*
| Red at the start, blue at the end. A pixel is checked at a quarter or three quarters of the way, where one color
| plainly outweighs the other, so the test reads which end of the gradient a point maps to.
*/

function redToBlue(): array
{
    return [[0.0, red()], [1.0, blue()]];
}

/** 'red' or 'blue': the one that outweighs the other in an opaque pixel, or 'neither'. */
function nearer(Frame $frame, int $x, int $y): string
{
    [$red, $green, $blue, $alpha] = rgba($frame, $x, $y);

    return match (true) {
        $alpha === 255 && $green === 0 && $red > 2 * $blue => 'red',
        $alpha === 255 && $green === 0 && $blue > 2 * $red => 'blue',
        default => 'neither',
    };
}

it('runs a linear gradient between its two points', function (): void {
    $frame = drawn(scene(fn (Painter $p) => $p->fill(box($p, 0, 0, 100, 10), new LinearGradient(0, 0, 40, 0, redToBlue()))));

    expect(nearer($frame, 10, 5))->toBe('red')
        ->and(nearer($frame, 30, 5))->toBe('blue');
});

it('spreads a linear gradient past its end as it is told', function (GradientSpread $spread, string $past): void {
    $frame = drawn(scene(fn (Painter $p) => $p->fill(box($p, 0, 0, 100, 10), new LinearGradient(0, 0, 20, 0, redToBlue(), $spread))));

    expect(nearer($frame, 25, 5))->toBe($past);
})->with([
    'pad' => [GradientSpread::PAD, 'blue'],
    'repeat' => [GradientSpread::REPEAT, 'red'],
    'reflect' => [GradientSpread::REFLECT, 'blue'],
]);

it('spreads a linear gradient before its start as it is told', function (GradientSpread $spread, string $before): void {
    $frame = drawn(scene(fn (Painter $p) => $p->fill(box($p, 0, 0, 100, 10), new LinearGradient(40, 0, 60, 0, redToBlue(), $spread))));

    expect(nearer($frame, 34, 5))->toBe($before);
})->with([
    'pad' => [GradientSpread::PAD, 'red'],
    'repeat' => [GradientSpread::REPEAT, 'blue'],
    'reflect' => [GradientSpread::REFLECT, 'red'],
]);

it('runs a radial gradient out from its center to its radius', function (GradientSpread $spread, string $past): void {
    $frame = drawn(scene(fn (Painter $p) => $p->fill(box($p, 0, 0, 100, 100), new RadialGradient(50, 50, 20, redToBlue(), $spread))));

    expect(nearer($frame, 54, 50))->toBe('red')
        ->and(nearer($frame, 65, 50))->toBe('blue')
        ->and(nearer($frame, 74, 50))->toBe($past);
})->with([
    'pad' => [GradientSpread::PAD, 'blue'],
    'repeat' => [GradientSpread::REPEAT, 'red'],
]);

it('paints a stroke with a gradient in the shape units', function (): void {
    $frame = drawn(scene(fn (Painter $p) => $p->stroke($p->path()->moveTo(0, 50)->lineTo(100, 50), new LinearGradient(0, 0, 40, 0, redToBlue()), new Stroke(10.0))));

    expect(nearer($frame, 10, 50))->toBe('red')
        ->and(nearer($frame, 30, 50))->toBe('blue');
});

it('draws two stops at one offset as a hard edge, red on its near side and blue on its far side', function (): void {
    $frame = drawn(scene(fn (Painter $p) => $p->fill(box($p, 0, 0, 100, 10), new LinearGradient(0, 0, 100, 0, [[0.0, red()], [0.5, red()], [0.5, blue()], [1.0, blue()]]))));

    expect(rgba($frame, 49, 5))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 50, 5))->toBe([0, 0, 255, 255]);
});

it('holds all 64 stops of a gradient: past its end it shows the 64th, and misses nothing', function (): void {
    // 64 stops at even steps across x 0 to 50, the first 63 red and the 64th blue; past x 50 the pad shows the last stop
    $stops = array_map(static fn (int $i): array => [$i / 63, $i < 63 ? red() : blue()], range(0, 63));
    $frame = frame();
    $response = execute($frame, scene(fn (Painter $p) => $p->fill(box($p, 0, 0, 100, 10), new LinearGradient(0, 0, 50, 0, $stops))));

    expect($response->missed)->toBe([])
        ->and(rgba($frame, 10, 5))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 90, 5))->toBe([0, 0, 255, 255]);
});
