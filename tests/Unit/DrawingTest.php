<?php

declare(strict_types=1);

use Surface\NutsAndBolts\Color;
use Surface\NutsAndBolts\Affine;
use Surface\NutsAndBolts\Stroke;
use Surface\Contracts\Graphics\Painter;
use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\NutsAndBolts\StrokeCap;
use Surface\Contracts\NutsAndBolts\StrokeJoin;

it('fills with a color not multiplied by its alpha, and stores it premultiplied', function (): void {
    $frame = drawn(scene(fn (Painter $p) => $p->fill(box($p, 0, 0, 10, 10), new Color(1.0, 0.0, 0.0, 0.5))));

    expect(rgba($frame, 5, 5))->toBe([128, 0, 0, 128])
        ->and(rgba($frame, 50, 50))->toBe([0, 0, 0, 0]);
});

it('fills by the rule it is given', function (FillRule $rule, array $center): void {
    $frame = drawn(scene(fn (Painter $p) => $p->fill(box($p, 30, 30, 70, 70, box($p, 10, 10, 90, 90)), red(), $rule)));

    expect(rgba($frame, 20, 20))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 50, 50))->toBe($center);
})->with([
    'non-zero' => [FillRule::NON_ZERO, [255, 0, 0, 255]],
    'even-odd' => [FillRule::EVEN_ODD, [0, 0, 0, 0]],
]);

it('strokes at the width it is given', function (): void {
    $frame = drawn(scene(fn (Painter $p) => $p->stroke($p->path()->moveTo(10, 50)->lineTo(90, 50), red(), new Stroke(10.0))));

    expect(rgba($frame, 50, 46))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 50, 53))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 50, 40))->toBe([0, 0, 0, 0]);
});

it('caps a stroke as it is told', function (StrokeCap $cap, array $past): void {
    $frame = drawn(scene(fn (Painter $p) => $p->stroke($p->path()->moveTo(20, 50)->lineTo(80, 50), red(), new Stroke(10.0, $cap))));

    expect(rgba($frame, 82, 50))->toBe($past)
        ->and(rgba($frame, 88, 50))->toBe([0, 0, 0, 0]);
})->with([
    'butt' => [StrokeCap::BUTT, [0, 0, 0, 0]],
    'square' => [StrokeCap::SQUARE, [255, 0, 0, 255]],
    'round' => [StrokeCap::ROUND, [255, 0, 0, 255]],
]);

it('joins a stroke as it is told, and cuts a miter to a bevel past its limit', function (StrokeJoin $join, float $limit, array $corner): void {
    $frame = drawn(scene(fn (Painter $p) => $p->stroke($p->path()->moveTo(20, 50)->lineTo(50, 50)->lineTo(50, 80), red(), new Stroke(10.0, join: $join, miterLimit: $limit))));

    expect(rgba($frame, 53, 46))->toBe($corner)
        ->and(rgba($frame, 35, 50))->toBe([255, 0, 0, 255]);
})->with([
    'miter within its limit' => [StrokeJoin::MITER, 10.0, [255, 0, 0, 255]],
    'miter past its limit' => [StrokeJoin::MITER, 1.0, [0, 0, 0, 0]],
    'bevel' => [StrokeJoin::BEVEL, 10.0, [0, 0, 0, 0]],
]);

it('dashes a stroke from its offset', function (float $offset, array $first, array $second): void {
    $frame = drawn(scene(fn (Painter $p) => $p->stroke($p->path()->moveTo(0, 50)->lineTo(100, 50), red(), new Stroke(4.0, dashes: [10.0, 10.0], dashOffset: $offset))));

    expect(rgba($frame, 5, 50))->toBe($first)
        ->and(rgba($frame, 15, 50))->toBe($second);
})->with([
    'no offset' => [0.0, [255, 0, 0, 255], [0, 0, 0, 0]],
    'an offset of one dash' => [10.0, [0, 0, 0, 0], [255, 0, 0, 255]],
]);

it('draws a solid stroke after a dashed one', function (): void {
    $frame = drawn(scene(fn (Painter $p) => $p
        ->stroke($p->path()->moveTo(0, 20)->lineTo(100, 20), red(), new Stroke(4.0, dashes: [10.0, 10.0]))
        ->stroke($p->path()->moveTo(0, 50)->lineTo(100, 50), red(), new Stroke(4.0))));

    expect(rgba($frame, 15, 20))->toBe([0, 0, 0, 0])
        ->and(rgba($frame, 15, 50))->toBe([255, 0, 0, 255]);
});

it('draws a cubic segment', function (): void {
    $frame = drawn(scene(fn (Painter $p) => $p->fill($p->path()->moveTo(0, 0)->lineTo(60, 0)->cubicTo(60, 30, 30, 60, 0, 60)->close(), red())));

    expect(rgba($frame, 10, 10))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 70, 70))->toBe([0, 0, 0, 0]);
});

it('transforms what follows in a picture, and not the next picture', function (): void {
    $frame = drawn(scene(
        fn (Painter $p) => $p->transform(Affine::translation(50, 0))->fill(box($p, 0, 0, 10, 10), red()),
        fn (Painter $p) => $p->fill(box($p, 0, 20, 10, 30), blue()),
    ));

    expect(rgba($frame, 55, 5))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 5, 5))->toBe([0, 0, 0, 0])
        ->and(rgba($frame, 5, 25))->toBe([0, 0, 255, 255]);
});

it('applies a transform to what is drawn first, under the one before it', function (): void {
    $frame = drawn(scene(fn (Painter $p) => $p
        ->transform(Affine::translation(50, 0))
        ->transform(Affine::scaling(2, 2))
        ->fill(box($p, 0, 0, 10, 10), red())));

    expect(rgba($frame, 65, 15))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 75, 5))->toBe([0, 0, 0, 0]);
});

it('ends what a save changed at its restore', function (): void {
    $frame = drawn(scene(fn (Painter $p) => $p
        ->save()
        ->transform(Affine::translation(50, 0))
        ->restore()
        ->fill(box($p, 0, 0, 10, 10), red())));

    expect(rgba($frame, 5, 5))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 55, 5))->toBe([0, 0, 0, 0]);
});

it('transforms what is inside a group, and not what follows it', function (): void {
    $square = fn () => recorder()->record(fn (Painter $p) => $p->fill(box($p, 0, 0, 10, 10), red()));
    $moved = recorder()->group()->add($square())->setTransform(Affine::translation(50, 0));
    $frame = drawn(recorder()->group()->add($moved)->add($square()));

    expect(rgba($frame, 55, 5))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 5, 5))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 25, 5))->toBe([0, 0, 0, 0]);
});

it('draws at the frame scale', function (): void {
    $frame = drawn(scene(fn (Painter $p) => $p->fill(box($p, 0, 0, 10, 10), red())), 2.0);

    expect(rgba($frame, 15, 15))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 25, 25))->toBe([0, 0, 0, 0]);
});

it('builds a picture once and draws it again from what it built', function (): void {
    $picture = recorder()->record(fn (Painter $p) => $p->fill(box($p, 0, 0, 10, 10), red()));
    $frame = frame();
    execute($frame, recorder()->group()->add($picture));
    $built = engine()->kept[$picture];
    execute($frame, recorder()->group()->add($picture));

    expect(engine()->kept[$picture])->toBe($built)
        ->and(rgba($frame, 5, 5))->toBe([255, 0, 0, 255]);
});
