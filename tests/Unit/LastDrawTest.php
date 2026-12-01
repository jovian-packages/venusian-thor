<?php

declare(strict_types=1);

use Surface\NutsAndBolts\Color;
use Surface\NutsAndBolts\Affine;
use Surface\Contracts\Engines\Frame;
use Surface\Contracts\Graphics\Group;
use Surface\Contracts\Graphics\Painter;
use Surface\Contracts\Engines\FrameHolds;

/*
| A request whose frame holds its last draw is drawn by changing only what differs. For each kind of change the kept
| scene compares, the same lists are drawn twice: into a frame that held the last request, told LAST_DRAW, and into a
| new frame, told NOTHING. Pixels are read at points well inside changed and unchanged places, never on an edge, and
| each must be the value written here in both frames.
*/

/**
 * Draws $before() into a frame, changes it with $change, and draws the result into that frame as LAST_DRAW and into a
 * new frame as NOTHING.
 *
 * @param Closure(): list<Group> $before the roots of the lists, made once
 * @param Closure(list<Group>): list<Group> $change the roots after the change
 * @return array{Frame, Frame, list<array{int, int, int, int}>} the frame drawn as LAST_DRAW, the new frame, and the regions the LAST_DRAW request changed
 */
function redrawn(Closure $before, Closure $change): array
{
    $roots = $before();
    $kept = frame();
    held($kept, FrameHolds::NOTHING, ...array_map(list_of(...), $roots));
    $roots = $change($roots);
    $changed = held($kept, FrameHolds::LAST_DRAW, ...array_map(list_of(...), $roots))->changed;
    $new = frame();
    held($new, FrameHolds::NOTHING, ...array_map(list_of(...), $roots));

    return [$kept, $new, $changed];
}

/** @param array<string, array{array{int, int}, array{int, int, int, int}}> $points by name: the point and the pixel expected there */
function samePicture(Frame $kept, Frame $new, array $points): void
{
    foreach ($points as $name => [$at, $pixel]) {
        expect(rgba($kept, ...$at))->toBe($pixel, "{$name}, drawn as LAST_DRAW")
            ->and(rgba($new, ...$at))->toBe($pixel, "{$name}, drawn as NOTHING");
    }
}

function green(): Color
{
    return new Color(0.0, 1.0, 0.0);
}

/** The pixels the tests expect: opaque red, blue and green, and transparent black. */
function pixel(string $name): array
{
    return match ($name) {
        'red' => [255, 0, 0, 255],
        'blue' => [0, 0, 255, 255],
        'green' => [0, 255, 0, 255],
        'none' => [0, 0, 0, 0],
    };
}

it('changes nothing and answers no region when the lists are the same', function (): void {
    [$kept, $new, $changed] = redrawn(
        fn () => [recorder()->group()->add(square(0, 0, 20, red()))],
        fn (array $roots) => $roots,
    );

    expect($changed)->toBe([]);
    samePicture($kept, $new, ['the square' => [[10, 10], pixel('red')], 'outside' => [[50, 50], pixel('none')]]);
});

it('answers regions that hold the old and the new place of a moved picture, and not the whole frame', function (): void {
    $move = recorder()->group()->add(square(0, 0, 20, red()));
    [$kept, $new, $changed] = redrawn(
        fn () => [recorder()->group()->add(square(70, 70, 20, blue()))->add($move)],
        function (array $roots) use ($move) {
            $move->setTransform(Affine::translation(40, 0));

            return $roots;
        },
    );
    $covers = fn (int $x, int $y) => array_filter($changed, fn (array $r) => $x >= $r[0] && $x < $r[0] + $r[2] && $y >= $r[1] && $y < $r[1] + $r[3]) !== [];

    expect($changed)->not->toBe([[0, 0, 100, 100]])
        ->and($covers(10, 10))->toBeTrue()
        ->and($covers(50, 10))->toBeTrue()
        ->and($covers(80, 80))->toBeFalse();
    samePicture($kept, $new, ['the old place' => [[10, 10], pixel('none')], 'the new place' => [[50, 10], pixel('red')], 'unchanged' => [[80, 80], pixel('blue')]]);
});

it('draws a picture added to a group, and removes one taken from it', function (): void {
    $gone = square(40, 0, 20, blue());
    $group = recorder()->group()->add(square(0, 0, 20, red()))->add($gone);
    [$kept, $new] = redrawn(
        fn () => [recorder()->group()->add($group)],
        function (array $roots) use ($group, $gone) {
            $group->remove($gone)->add(square(0, 40, 20, green()));

            return $roots;
        },
    );

    samePicture($kept, $new, ['kept' => [[10, 10], pixel('red')], 'removed' => [[50, 10], pixel('none')], 'added' => [[10, 50], pixel('green')]]);
});

it('reorders two overlapping pictures, which is not the same as removing one', function (): void {
    $red = square(0, 0, 40, red());
    $blue = square(20, 20, 40, blue());
    $group = recorder()->group()->add($red)->add($blue);
    [$kept, $new] = redrawn(
        fn () => [recorder()->group()->add($group)],
        function (array $roots) use ($group, $red, $blue) {
            $group->remove($red)->remove($blue)->add($blue)->add($red);

            return $roots;
        },
    );

    samePicture($kept, $new, ['the overlap' => [[30, 30], pixel('red')], 'blue alone' => [[50, 50], pixel('blue')], 'red alone' => [[10, 10], pixel('red')]]);
});

it('adds, removes and swaps whole lists', function (Closure $change, array $points): void {
    $a = recorder()->group()->add(square(0, 0, 40, red()));
    $b = recorder()->group()->add(square(20, 20, 40, blue()));
    [$kept, $new] = redrawn(fn () => [$a, $b], fn (array $roots) => $change($a, $b));

    samePicture($kept, $new, $points);
})->with([
    'a list added' => [fn (Group $a, Group $b) => [$a, $b, recorder()->group()->add(square(60, 60, 30, green()))], ['the new list' => [[75, 75], pixel('green')], 'the overlap' => [[30, 30], pixel('blue')]]],
    'a list removed' => [fn (Group $a, Group $b) => [$a], ['what the removed list drew' => [[50, 50], pixel('none')], 'the overlap' => [[30, 30], pixel('red')]]],
    'two lists swapped' => [fn (Group $a, Group $b) => [$b, $a], ['the overlap' => [[30, 30], pixel('red')], 'blue alone' => [[50, 50], pixel('blue')]]],
]);

it('moves a group when its transform changes', function (): void {
    $group = recorder()->group()->add(square(0, 0, 20, red()));
    [$kept, $new] = redrawn(
        fn () => [recorder()->group()->add($group)],
        function (array $roots) use ($group) {
            $group->setTransform(Affine::translation(50, 50));

            return $roots;
        },
    );

    samePicture($kept, $new, ['the old place' => [[10, 10], pixel('none')], 'the new place' => [[60, 60], pixel('red')]]);
});

it('draws the same picture into two frames, each from a scene of its own', function (): void {
    $root = recorder()->group()->add(square(0, 0, 20, red()));
    $first = frame();
    $second = frame();
    held($first, FrameHolds::NOTHING, list_of($root));
    held($second, FrameHolds::NOTHING, list_of($root));
    $root->setTransform(Affine::translation(60, 60));
    held($second, FrameHolds::LAST_DRAW, list_of($root));
    $root->setTransform(null);
    held($first, FrameHolds::LAST_DRAW, list_of($root));

    expect(rgba($first, 10, 10))->toBe(pixel('red'))
        ->and(rgba($first, 70, 70))->toBe(pixel('none'))
        ->and(rgba($second, 70, 70))->toBe(pixel('red'))
        ->and(rgba($second, 10, 10))->toBe(pixel('none'));
});

it('draws a group at its new opacity, and back at 1', function (float $from, float $to, array $overlap): void {
    $group = recorder()->group()->add(square(0, 0, 40, red()))->add(square(20, 0, 40, red()))->setOpacity($from);
    [$kept, $new] = redrawn(
        fn () => [recorder()->group()->add(square(70, 0, 20, blue()))->add($group)],
        function (array $roots) use ($group, $to) {
            $group->setOpacity($to);

            return $roots;
        },
    );

    samePicture($kept, $new, ['inside both squares' => [[30, 10], $overlap], 'unchanged' => [[80, 10], pixel('blue')]]);
})->with([
    '1 to 0.5' => [1.0, 0.5, [128, 0, 0, 128]],
    '0.5 to 1' => [0.5, 1.0, pixel('red')],
]);

it('draws a request whole when a clip on a kept group is added, changed or removed', function (?Closure $from, ?Closure $to, array $points): void {
    $group = recorder()->group()->add(square(0, 0, 100, red()));
    if (! is_null($from)) {
        $group->setClip($from());
    }
    [$kept, $new, $changed] = redrawn(
        fn () => [recorder()->group()->add($group)],
        function (array $roots) use ($group, $to) {
            $group->setClip(is_null($to) ? null : $to());

            return $roots;
        },
    );

    expect($changed)->toBe([[0, 0, 100, 100]]);
    samePicture($kept, $new, $points);
})->with([
    'a rect clip added' => [null, fn () => box(recorder(), 0, 0, 40, 40), ['inside' => [[20, 20], pixel('red')], 'outside' => [[70, 70], pixel('none')]]],
    'a rect clip changed' => [fn () => box(recorder(), 0, 0, 40, 40), fn () => box(recorder(), 50, 50, 100, 100), ['the old inside' => [[20, 20], pixel('none')], 'the new inside' => [[70, 70], pixel('red')]]],
    'a rect clip removed' => [fn () => box(recorder(), 0, 0, 40, 40), null, ['the old inside' => [[20, 20], pixel('red')], 'what it cut away' => [[70, 70], pixel('red')]]],
    'a curved clip removed' => [fn () => recorder()->path()->moveTo(0, 0)->lineTo(40, 0)->cubicTo(40, 30, 30, 40, 0, 40)->close(), null, ['the old inside' => [[10, 10], pixel('red')], 'what it cut away' => [[70, 70], pixel('red')]]],
]);

it('draws a new picture recorded in the place of another', function (): void {
    $group = recorder()->group()->add($old = square(20, 20, 40, red()));
    [$kept, $new] = redrawn(
        fn () => [recorder()->group()->add($group)],
        function (array $roots) use ($group, $old) {
            $group->remove($old)->add(square(20, 20, 40, blue()));

            return $roots;
        },
    );

    samePicture($kept, $new, ['the place' => [[40, 40], pixel('blue')], 'outside' => [[80, 80], pixel('none')]]);
});

it('draws several changes in one request, and a run of requests each drawn as LAST_DRAW', function (): void {
    $a = recorder()->group()->add(square(0, 0, 20, red()));
    $b = recorder()->group()->add(square(40, 40, 20, blue()))->setOpacity(0.5);
    $root = recorder()->group()->add($a)->add($b);
    $kept = frame();
    held($kept, FrameHolds::NOTHING, list_of($root));
    $a->setTransform(Affine::translation(0, 60));
    $b->setOpacity(1.0);
    held($kept, FrameHolds::LAST_DRAW, list_of($root));
    $root->add(recorder()->group()->add(square(70, 0, 20, green())));
    held($kept, FrameHolds::LAST_DRAW, list_of($root));
    $root->remove($b);
    held($kept, FrameHolds::LAST_DRAW, list_of($root));
    $new = frame();
    held($new, FrameHolds::NOTHING, list_of($root));

    samePicture($kept, $new, [
        'the first group, moved' => [[10, 70], pixel('red')],
        'where it was' => [[10, 10], pixel('none')],
        'the second group, gone' => [[50, 50], pixel('none')],
        'the group added' => [[80, 10], pixel('green')],
    ]);
});
