<?php

declare(strict_types=1);

use Surface\NutsAndBolts\Color;
use Surface\NutsAndBolts\Affine;
use Surface\NutsAndBolts\Stroke;
use Surface\Contracts\Graphics\Painter;
use Surface\NutsAndBolts\LinearGradient;
use Surface\Contracts\Engines\Capability;
use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\NutsAndBolts\GradientSpread;
use Surface\Contracts\Engines\Mail\CapabilityMissing;

/** Every CapabilityMissing the engine sends from now on. */
function sent(): ArrayObject
{
    $mail = new ArrayObject();
    app('signals')->listen('engine.capability.missing.thorvg', function (CapabilityMissing $missing) use ($mail): void {
        $mail->append([$missing->engine, $missing->capability]);
    });

    return $mail;
}

it('answers for each capability as ThorVG has it', function (): void {
    expect(array_combine(array_column(Capability::cases(), 'value'), array_map(engine()->supports(...), Capability::cases())))->toBe([
        'quadratic-segments' => false,
        'clip-to-path' => true,
        'group-opacity' => true,
        'gradient-spread' => true,
        'stroke-dashes' => true,
        'stroke-miter-limit' => true,
        'gradient-hard-stops' => true,
        'gradient-unlimited-stops' => true,
    ]);
});

it('draws each capability it has and says nothing', function (Closure $draw, int $x, int $y): void {
    $mail = sent();
    $frame = frame();
    $response = execute($frame, scene($draw));

    expect($response->missed)->toBe([])
        ->and($mail->count())->toBe(0)
        ->and(rgba($frame, $x, $y))->toBe([255, 0, 0, 255]);
})->with([
    'a clip to a path' => [fn (Painter $p) => $p->clip(box($p, 0, 0, 50, 100))->fill(box($p, 0, 0, 100, 10), red()), 25, 5],
    'a repeating gradient' => [fn (Painter $p) => $p->fill(box($p, 0, 0, 100, 10), new LinearGradient(0, 0, 20, 0, [[0.0, red()], [0.5, red()], [1.0, blue()]], GradientSpread::REPEAT)), 25, 5],
    'dashes' => [fn (Painter $p) => $p->stroke($p->path()->moveTo(0, 50)->lineTo(100, 50), red(), new Stroke(4.0, dashes: [10.0, 10.0])), 5, 50],
    'a miter limit' => [fn (Painter $p) => $p->stroke($p->path()->moveTo(20, 50)->lineTo(50, 50)->lineTo(50, 80), red(), new Stroke(10.0, miterLimit: 10.0)), 53, 46],
    'two stops at one offset' => [fn (Painter $p) => $p->fill(box($p, 0, 0, 100, 10), new LinearGradient(0, 0, 100, 0, [[0.0, red()], [0.5, red()], [0.5, blue()], [1.0, blue()]])), 25, 5],
]);

it('draws a group opacity once over all the group holds, not over each thing in it', function (): void {
    $half = fn (float $x) => recorder()->record(fn (Painter $p) => $p->fill(box($p, $x, 0, $x + 40, 10), red()));
    $faded = recorder()->group()->add($half(0))->add($half(20))->setOpacity(0.5);
    $frame = frame();
    $response = execute($frame, recorder()->group()->add($faded));

    expect($response->missed)->toBe([])
        ->and(rgba($frame, 10, 5))->toBe([128, 0, 0, 128])
        ->and(rgba($frame, 30, 5))->toBe([128, 0, 0, 128])
        ->and(rgba($frame, 50, 5))->toBe([128, 0, 0, 128])
        ->and(rgba($frame, 80, 5))->toBe([0, 0, 0, 0]);
});

it('leaves out a fill, a stroke or a clip whose path holds a quadratic, and draws the rest', function (): void {
    $mail = sent();
    $frame = frame();
    $response = execute($frame, scene(
        fn (Painter $p) => $p
            ->fill(box($p, 0, 0, 10, 10), red())
            ->fill($p->path()->moveTo(20, 0)->lineTo(40, 0)->quadTo(40, 20, 20, 20)->close(), red())
            ->stroke($p->path()->moveTo(0, 50)->quadTo(50, 40, 100, 50), red(), new Stroke(6.0))
            ->fill(box($p, 60, 0, 70, 10), blue()),
        fn (Painter $p) => $p
            ->save()
            ->clip($p->path()->moveTo(0, 60)->lineTo(100, 60)->quadTo(100, 100, 0, 100)->close())
            ->fill(box($p, 0, 60, 100, 100), red())
            ->restore()
            ->fill(box($p, 80, 0, 90, 10), blue()),
    ));

    expect($response->missed)->toBe([Capability::QUADRATIC_SEGMENTS])
        ->and($mail->getArrayCopy())->toBe([['thorvg', Capability::QUADRATIC_SEGMENTS]])
        ->and(rgba($frame, 5, 5))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 25, 5))->toBe([0, 0, 0, 0])
        ->and(rgba($frame, 50, 47))->toBe([0, 0, 0, 0])
        ->and(rgba($frame, 65, 5))->toBe([0, 0, 255, 255])
        ->and(rgba($frame, 50, 70))->toBe([0, 0, 0, 0])
        ->and(rgba($frame, 85, 5))->toBe([0, 0, 255, 255]);
});

it('leaves out a group whose clip holds a quadratic, with all that is inside it', function (): void {
    $clipped = recorder()->group()
        ->add(recorder()->group()->add(square(20, 20, 20, red())))
        ->setClip(recorder()->path()->moveTo(0, 0)->lineTo(100, 0)->quadTo(100, 100, 0, 100)->close());
    $frame = frame();
    $response = execute($frame, recorder()->group()->add(square(0, 0, 10, blue()))->add($clipped));

    expect($response->missed)->toBe([Capability::QUADRATIC_SEGMENTS])
        ->and(rgba($frame, 30, 30))->toBe([0, 0, 0, 0])
        ->and(rgba($frame, 5, 5))->toBe([0, 0, 255, 255]);
});

it('sends CapabilityMissing once for each capability, naming the engine', function (): void {
    $mail = sent();
    $quadratic = fn () => scene(fn (Painter $p) => $p->fill($p->path()->moveTo(0, 0)->quadTo(10, 10, 20, 0)->close(), red()));
    $frame = frame();
    execute($frame, $quadratic());
    execute($frame, $quadratic());

    expect($mail->getArrayCopy())->toBe([['thorvg', Capability::QUADRATIC_SEGMENTS]]);
});

it('draws only inside a clip, until its restore', function (): void {
    $frame = drawn(scene(fn (Painter $p) => $p
        ->save()
        ->clip(box($p, 0, 0, 50, 100))
        ->fill(box($p, 0, 0, 100, 10), red())
        ->restore()
        ->fill(box($p, 0, 20, 100, 30), blue())));

    expect(rgba($frame, 25, 5))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 75, 5))->toBe([0, 0, 0, 0])
        ->and(rgba($frame, 75, 25))->toBe([0, 0, 255, 255]);
});

it('ends a clip made outside any save with its picture', function (): void {
    $frame = drawn(scene(
        fn (Painter $p) => $p->clip(box($p, 0, 0, 50, 100))->fill(box($p, 0, 0, 100, 10), red()),
        fn (Painter $p) => $p->fill(box($p, 0, 20, 100, 30), blue()),
    ));

    expect(rgba($frame, 75, 5))->toBe([0, 0, 0, 0])
        ->and(rgba($frame, 75, 25))->toBe([0, 0, 255, 255]);
});

it('cuts a clip by the non-zero rule whatever rule the fill before it used', function (FillRule $before): void {
    $frame = drawn(scene(fn (Painter $p) => $p
        ->fill(box($p, 0, 0, 2, 2), blue(), $before)
        ->clip(box($p, 30, 30, 70, 70, box($p, 10, 10, 90, 90)))
        ->fill(box($p, 0, 0, 100, 100), red())));

    expect(rgba($frame, 50, 50))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 20, 20))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 5, 95))->toBe([0, 0, 0, 0]);
})->with([
    'after a non-zero fill' => [FillRule::NON_ZERO],
    'after an even-odd fill' => [FillRule::EVEN_ODD],
]);

it('clips what is inside a group to the group clip, by the non-zero rule, and not what follows it', function (): void {
    $wide = fn (float $y) => recorder()->record(fn (Painter $p) => $p->fill(box($p, 0, $y, 100, $y + 10), red(), FillRule::EVEN_ODD));
    $clipped = recorder()->group()->add($wide(0))->setClip(box(recorder(), 30, 0, 70, 100, box(recorder(), 10, 0, 90, 100)));
    $frame = drawn(recorder()->group()->add($clipped)->add($wide(20)));

    expect(rgba($frame, 50, 5))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 5, 5))->toBe([0, 0, 0, 0])
        ->and(rgba($frame, 5, 25))->toBe([255, 0, 0, 255]);
});

it('clips a group under its own transform', function (): void {
    $clipped = recorder()->group()
        ->add(square(0, 0, 100, new Color(1.0, 0.0, 0.0)))
        ->setTransform(Affine::translation(50, 0))
        ->setClip(box(recorder(), 0, 0, 20, 20));
    $frame = drawn(recorder()->group()->add($clipped));

    expect(rgba($frame, 60, 10))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 10, 10))->toBe([0, 0, 0, 0])
        ->and(rgba($frame, 80, 10))->toBe([0, 0, 0, 0]);
});
