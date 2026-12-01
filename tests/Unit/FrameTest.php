<?php

declare(strict_types=1);

use Surface\Engines\Gfx;
use Surface\NutsAndBolts\Color;
use Surface\NutsAndBolts\Affine;
use Surface\Engines\PixelMemory;
use Surface\Engines\FrameRequest;
use Surface\Contracts\Engines\Frame;
use Surface\Engines\OffscreenSurface;
use Surface\Contracts\Graphics\Painter;
use Surface\Contracts\Engines\FrameHolds;
use Surface\Contracts\Engines\PixelLayout;
use Surface\Contracts\Engines\FrameOutcome;
use Surface\Contracts\Engines\EngineException;
use Jovian\Rendering\ThorVG\Engine\ThorVGFrame;
use Jovian\Rendering\ThorVG\Engine\ThorVGEngine;

it('is the engine registered as thorvg', function (): void {
    expect(engine()->name())->toBe('thorvg')
        ->and(engine()->gives())->toBe([PixelMemory::class])
        ->and(engine()->takes())->toBe([PixelMemory::class]);
});

it('makes the memory of a frame of its own outside PHP, so a large frame does not grow PHP memory by its size', function (): void {
    $before = memory_get_usage();
    $frame = engine()->frame(new OffscreenSurface(1920, 1080));
    $grown = memory_get_usage() - $before;

    expect($frame->give(PixelMemory::class)->stride)->toBe(7680)
        ->and($grown)->toBeLessThan(1920 * 1080 * 4);
});

it('makes a frame of its own at the surface size and scale, cleared, in premultiplied BGRA memory', function (): void {
    $frame = frame(2.0);
    $memory = $frame->give(PixelMemory::class);

    expect($frame->size())->toBe([100, 100])
        ->and($frame->scale())->toBe(2.0)
        ->and($frame->gives())->toBe([PixelMemory::class])
        ->and([$memory->width, $memory->height, $memory->stride, $memory->layout])->toBe([100, 100, 400, PixelLayout::BGRA_PREMULTIPLIED])
        ->and(rgba($frame, 50, 50))->toBe([0, 0, 0, 0]);
});

it('draws into the same memory each time and answers a cleared draw with the whole frame changed', function (): void {
    $frame = frame();
    $address = $frame->give(PixelMemory::class)->address;
    $response = execute($frame, scene(fn (Painter $p) => $p->fill(box($p, 0, 0, 10, 10), red())));

    expect($response->frame)->toBe($frame)
        ->and($response->outcome)->toBe(FrameOutcome::DRAWN)
        ->and($response->changed)->toBe([[0, 0, 100, 100]])
        ->and($response->missed)->toBe([])
        ->and($frame->give(PixelMemory::class)->address)->toBe($address)
        ->and(rgba($frame, 5, 5))->toBe([255, 0, 0, 255]);
});

it('clears the frame before drawing a request whose frame holds nothing', function (): void {
    $frame = frame();
    execute($frame, recorder()->group()->add(square(0, 0, 10, red())));
    $response = held($frame, FrameHolds::NOTHING, list_of(recorder()->group()->add(square(40, 0, 10, blue()))));

    expect($response->changed)->toBe([[0, 0, 100, 100]])
        ->and(rgba($frame, 5, 5))->toBe([0, 0, 0, 0])
        ->and(rgba($frame, 45, 5))->toBe([0, 0, 255, 255]);
});

it('draws every paint over what the frame holds when the request says it holds a backdrop, clearing nothing', function (): void {
    $frame = frame();
    execute($frame, recorder()->group()->add(square(0, 0, 10, red())));
    $response = held($frame, FrameHolds::BACKDROP, list_of(recorder()->group()->add(square(20, 0, 10, blue()))));

    expect($response->changed)->toBe([[0, 0, 100, 100]])
        ->and(rgba($frame, 5, 5))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 25, 5))->toBe([0, 0, 255, 255]);
});

it('blends a translucent paint over a backdrop once each request, a second unchanged request included', function (): void {
    // at alpha 51 both ways ThorVG rounds a blend, by alpha + 1 and by alpha, give the same bytes
    $frame = frame();
    execute($frame, recorder()->group()->add(square(80, 80, 10, blue())));
    $faint = list_of(recorder()->group()->add(recorder()->record(fn (Painter $p) => $p->fill(box($p, 0, 0, 100, 50), new Color(1.0, 0.0, 0.0, 0.2)))));
    held($frame, FrameHolds::BACKDROP, $faint);
    $once = rgba($frame, 50, 25);
    held($frame, FrameHolds::BACKDROP, $faint);

    expect($once)->toBe([51, 0, 0, 51])
        ->and(rgba($frame, 50, 25))->toBe([91, 0, 0, 91])
        ->and(rgba($frame, 85, 85))->toBe([0, 0, 255, 255]);
});

it('draws a request whose frame holds its last draw first as a whole frame, on a frame never drawn', function (): void {
    $frame = frame();
    $response = held($frame, FrameHolds::LAST_DRAW, list_of(recorder()->group()->add(square(0, 0, 10, red()))));

    expect($response->changed)->toBe([[0, 0, 100, 100]])
        ->and(rgba($frame, 5, 5))->toBe([255, 0, 0, 255]);
});

it('draws a request whose frame holds its last draw as a whole frame after a backdrop was drawn into it', function (): void {
    $frame = frame();
    $root = recorder()->group()->add(square(0, 0, 10, red()));
    held($frame, FrameHolds::NOTHING, list_of($root));
    held($frame, FrameHolds::BACKDROP, list_of(recorder()->group()->add(square(50, 50, 10, blue()))));
    $response = held($frame, FrameHolds::LAST_DRAW, list_of($root));

    expect($response->changed)->toBe([[0, 0, 100, 100]])
        ->and(rgba($frame, 5, 5))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 55, 55))->toBe([0, 0, 0, 0]);
});

it('draws each list in order, the first under the rest', function (): void {
    $frame = frame();
    engine()->execute(new FrameRequest($frame, [
        list_of(scene(fn (Painter $p) => $p->fill(box($p, 0, 0, 20, 20), red()))),
        list_of(scene(fn (Painter $p) => $p->fill(box($p, 10, 10, 30, 30), blue()))),
    ]));

    expect(rgba($frame, 5, 5))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 15, 15))->toBe([0, 0, 255, 255]);
});

it('refuses a form it does not give', function (): void {
    expect(fn () => frame()->give(stdClass::class))->toThrow(EngineException::class);
});

it('refuses every use once released', function (): void {
    $frame = frame();
    $frame->release();

    expect(fn () => $frame->give(PixelMemory::class))->toThrow(EngineException::class, 'released')
        ->and(fn () => execute($frame, scene()))->toThrow(EngineException::class, 'released')
        ->and($frame->size())->toBe([100, 100]);
});

it('keeps the memory alive while a PixelMemory it gave is held, after release', function (): void {
    $frame = drawn(scene(fn (Painter $p) => $p->fill(box($p, 0, 0, 10, 10), red())));
    $memory = $frame->give(PixelMemory::class);
    $frame->release();
    unset($frame);

    expect(pixelAt($memory, 5, 5))->toBe([255, 0, 0, 255]);
});

it('refuses a frame that is not its own class, before drawing anything', function (): void {
    $foreign = new class implements Frame
    {
        public function size(): array
        {
            return [100, 100];
        }

        public function scale(): float
        {
            return 1.0;
        }

        public function gives(): array
        {
            return [];
        }

        public function give(string $form): object
        {
            throw EngineException::formNotGiven($form, []);
        }

        public function release(): void {}
    };

    expect(fn () => engine()->execute(new FrameRequest($foreign, [])))->toThrow(EngineException::class, $foreign::class);
});

it('draws a frame of its own class made by another instance of the engine', function (): void {
    $frame = (new ThorVGEngine())->frame(new OffscreenSurface(100, 100));
    execute($frame, scene(fn (Painter $p) => $p->fill(box($p, 0, 0, 10, 10), red())));

    expect($frame)->toBeInstanceOf(ThorVGFrame::class)
        ->and(rgba($frame, 5, 5))->toBe([255, 0, 0, 255]);
});

it('draws straight into the memory a surface lends, in either premultiplied layout, at the surface scale', function (PixelLayout $layout): void {
    $lent = lentMemory(100, 100, $layout);
    $frame = engine()->frame(lending(100, 100, 2.0, $lent));
    execute($frame, scene(fn (Painter $p) => $p->fill(box($p, 0, 0, 10, 10), red())));

    expect($frame->size())->toBe([100, 100])
        ->and($frame->scale())->toBe(2.0)
        ->and($frame->give(PixelMemory::class))->toBe($lent)
        ->and(pixelAt($lent, 15, 15))->toBe([255, 0, 0, 255])
        ->and(pixelAt($lent, 25, 25))->toBe([0, 0, 0, 0]);
})->with([
    PixelLayout::BGRA_PREMULTIPLIED,
    PixelLayout::RGBA_PREMULTIPLIED,
]);

it('takes lent memory whose rows are longer than the width', function (): void {
    $wide = lentMemory(160, 100);
    $lent = new PixelMemory($wide->address, 100, 100, $wide->stride, PixelLayout::BGRA_PREMULTIPLIED, $wide);
    $frame = engine()->frame(lending(100, 100, 1.0, $lent));
    execute($frame, scene(fn (Painter $p) => $p->fill(box($p, 0, 90, 100, 100), red())));

    expect($frame->give(PixelMemory::class)->stride)->toBe(640)
        ->and(pixelAt($wide, 95, 95))->toBe([255, 0, 0, 255])
        ->and(pixelAt($wide, 120, 95))->toBe([0, 0, 0, 0]);
});

it('refuses lent memory of another size, naming both', function (): void {
    expect(fn () => engine()->frame(lending(100, 100, 1.0, lentMemory(80, 100))))
        ->toThrow(EngineException::class, 'The surface is 100x100 and lends memory of 80x100.');
});

it('refuses lent memory whose rows ThorVG cannot address', function (int $stride, int $offset): void {
    $owner = lentMemory(100, 100);
    $lent = new PixelMemory($owner->address + $offset, 50, 50, $stride, PixelLayout::BGRA_PREMULTIPLIED, $owner);

    expect(fn () => engine()->frame(lending(50, 50, 1.0, $lent)))->toThrow(EngineException::class, "a stride of {$stride}");
})->with([
    'shorter than a row' => [196, 0],
    'not whole pixels' => [202, 0],
    'not 4-byte aligned' => [200, 2],
]);

it('refuses lent memory in a straight layout, naming both layouts', function (PixelLayout $layout): void {
    $owner = lentMemory(100, 100);
    $lent = new PixelMemory($owner->address, 100, 100, $owner->stride, $layout, $owner);

    expect(fn () => engine()->frame(lending(100, 100, 1.0, $lent)))
        ->toThrow(EngineException::class, "ThorVG draws into bgra-premultiplied or rgba-premultiplied memory; the surface lends {$layout->value}.");
})->with([
    PixelLayout::BGRA_STRAIGHT,
    PixelLayout::RGBA_STRAIGHT,
]);

it('refuses a surface that lends only what it does not take', function (): void {
    expect(fn () => engine()->frame(lending(100, 100, 1.0, new stdClass(), [stdClass::class])))
        ->toThrow(EngineException::class, 'the surface lends stdClass');
});

it('refuses a size ThorVG cannot make', function (): void {
    expect(fn () => engine()->frame(new OffscreenSurface(0, 10)))->toThrow(EngineException::class, 'a 0x10 frame');
});

it('draws the next request as a new frame would after a throw part way through a walk', function (FrameHolds $next, float $scale, Closure $nest, array $red, array $clear): void {
    // ext-thorvg refuses a number that is not finite as ThorVG's 32-bit float
    $unreadable = recorder()->record(fn (Painter $p) => $p->fill(box($p, 0, 0, 1.0e39, 10), blue()));
    $frame = frame($scale);
    held($frame, FrameHolds::NOTHING, list_of(recorder()->group()->add(square(30, 30, 30, blue()))));

    expect(fn () => execute($frame, recorder()->group()->add($nest($unreadable))))->toThrow(ValueError::class);

    $response = held($frame, $next, list_of(scene(fn (Painter $p) => $p->fill(box($p, 0, 0, 10, 10), red()))));

    expect($response->changed)->toBe([[0, 0, 100, 100]])
        ->and(rgba($frame, ...$red))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, ...$clear))->toBe([0, 0, 0, 0]);
})->with([
    'nothing held' => [FrameHolds::NOTHING],
    'its last draw held' => [FrameHolds::LAST_DRAW],
])->with([
    'inside one group, at scale 2' => [2.0, fn ($picture) => recorder()->group()->add($picture), [15, 15], [30, 30]],
    'inside a group under a translated group' => [1.0, fn ($picture) => recorder()->group()->add(recorder()->group()->add($picture))->setTransform(Affine::translation(50, 50)), [5, 5], [55, 55]],
]);

it('draws through the kernel a request that accepts PixelMemory', function (): void {
    $frame = frame();
    $response = Gfx::pipeline('thorvg')->draw(new FrameRequest($frame, [list_of(scene(fn (Painter $p) => $p->fill(box($p, 0, 0, 10, 10), red())))], [PixelMemory::class]));

    expect($response->outcome)->toBe(FrameOutcome::DRAWN)
        ->and($response->frame)->toBe($frame)
        ->and(rgba($frame, 5, 5))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 50, 50))->toBe([0, 0, 0, 0]);
});

it('lets a frame go when it is dropped without release, after each way of drawing', function (bool $lent): void {
    $frame = $lent ? engine()->frame(lending(100, 100, 1.0, lentMemory(100, 100))) : frame();
    $root = recorder()->group()->add(recorder()->group()->add(square(0, 0, 10, red()))->setClip(box(recorder(), 0, 0, 50, 50)));
    held($frame, FrameHolds::NOTHING, list_of($root));
    held($frame, FrameHolds::LAST_DRAW, list_of($root));
    held($frame, FrameHolds::BACKDROP, list_of($root));
    $gone = WeakReference::create($frame);
    unset($frame);

    expect($gone->get())->toBeNull();
})->with([
    'its own memory' => [false],
    'lent memory' => [true],
]);
