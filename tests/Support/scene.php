<?php

declare(strict_types=1);

use Surface\Graphics\DrawList;
use Surface\NutsAndBolts\Color;
use Surface\Engines\PixelMemory;
use Surface\Engines\FrameRequest;
use Surface\Engines\FrameResponse;
use Surface\NutsAndBolts\FormatSpec;
use Surface\Contracts\Engines\Frame;
use Surface\Engines\OffscreenSurface;
use Surface\Contracts\Graphics\Group;
use Surface\Contracts\Graphics\Painter;
use Surface\Contracts\Graphics\Picture;
use Surface\Contracts\Graphics\Recorder;
use Surface\Contracts\Engines\FrameHolds;
use Surface\Contracts\Engines\DrawingSurface;
use Surface\Contracts\Engines\EngineException;
use Surface\Contracts\NutsAndBolts\PathBuilder;
use Jovian\Rendering\ThorVG\Engine\ThorVGEngine;

/*
| What the tests share: the engine and the recorder as an application reaches them, and small scenes on a 100 x 100
| frame. Pixels are checked at points well inside and well outside a shape.
*/

function engine(): ThorVGEngine
{
    return app('engines')->driver('thorvg');
}

function recorder(): Recorder
{
    return app('graphics.recorders')->driver();
}

/** A group holding one picture for each closure, in order. */
function scene(Closure ...$pictures): Group
{
    $root = recorder()->group();
    foreach ($pictures as $draw) {
        $root->add(recorder()->record($draw));
    }

    return $root;
}

/** A picture of a $color square from ($x, $y), $side across. */
function square(float $x, float $y, float $side, Color $color): Picture
{
    return recorder()->record(fn (Painter $p) => $p->fill(box($p, $x, $y, $x + $side, $y + $side), $color));
}

function list_of(Group $root): DrawList
{
    return recorder()->list($root);
}

/** A new frame on a 100 x 100 surface that lends nothing. */
function frame(float $scale = 1.0): Frame
{
    return engine()->frame(new OffscreenSurface(100, 100, $scale));
}

function execute(Frame $frame, Group ...$roots): FrameResponse
{
    return engine()->execute(new FrameRequest($frame, array_map(list_of(...), $roots)));
}

/** $lists drawn into $frame as $holds says the frame is. */
function held(Frame $frame, FrameHolds $holds, DrawList ...$lists): FrameResponse
{
    return engine()->execute(new FrameRequest($frame, $lists, holds: $holds));
}

/** A new 100 x 100 frame with $root drawn into it. */
function drawn(Group $root, float $scale = 1.0): Frame
{
    $frame = frame($scale);
    execute($frame, $root);

    return $frame;
}

/** The closed rectangle from ($x0, $y0) to ($x1, $y1), as a new path or added to $into. */
function box(Painter|Recorder $from, float $x0, float $y0, float $x1, float $y1, ?PathBuilder $into = null): PathBuilder
{
    return ($into ?? $from->path())->moveTo($x0, $y0)->lineTo($x1, $y0)->lineTo($x1, $y1)->lineTo($x0, $y1)->close();
}

/** @return array{int, int, int, int} the pixel at ($x, $y) as red, green, blue, alpha */
function rgba(Frame $frame, int $x, int $y): array
{
    return pixelAt($frame->give(PixelMemory::class), $x, $y);
}

/**
 * One pixel of the memory a frame hands over, read by ThorVG: the pixel at its address loaded as a 1 x 1 raw picture
 * in the memory's own format and drawn onto a cleared 1 x 1 canvas in that format, whose four bytes are then read.
 *
 * @return array{int, int, int, int} red, green, blue, alpha, premultiplied
 */
function pixelAt(PixelMemory $memory, int $x, int $y): array
{
    if ($x < 0 || $y < 0 || $x >= $memory->width || $y >= $memory->height) {
        throw new OutOfRangeException("The point {$x}, {$y} is outside a frame of {$memory->width} by {$memory->height}.");
    }
    $rgba = $memory->format->equals(FormatSpec::rgba8Premultiplied());
    $cs = $rgba ? TVG_COLORSPACE_ABGR8888 : TVG_COLORSPACE_ARGB8888;
    $picture = tvg_picture_new();
    tvg_picture_load_raw($picture, $memory->address + $y * $memory->stride + $x * 4, 1, 1, $cs, true) === TVG_RESULT_SUCCESS || throw new RuntimeException('ThorVG did not load the pixel.');
    $bytes = str_repeat("\0", 4);
    $canvas = tvg_swcanvas_create(TVG_ENGINE_OPTION_DEFAULT);
    tvg_swcanvas_set_target($canvas, $bytes, 1, 1, 1, $cs);
    tvg_canvas_add($canvas, $picture);
    tvg_canvas_update($canvas);
    tvg_canvas_draw($canvas, true);
    tvg_canvas_sync($canvas);

    return $rgba
        ? [ord($bytes[0]), ord($bytes[1]), ord($bytes[2]), ord($bytes[3])]
        : [ord($bytes[2]), ord($bytes[1]), ord($bytes[0]), ord($bytes[3])];
}

/**
 * The four bytes of one pixel of $memory in the order they lie in memory, read by ThorVG: the pixel loaded as a 1 x 1
 * raw picture and drawn onto a cleared 1 x 1 canvas, both in ARGB8888, so ThorVG copies the bytes as they are,
 * whatever the memory's format.
 *
 * @return array{int, int, int, int}
 */
function bytesAt(PixelMemory $memory, int $x, int $y): array
{
    if ($x < 0 || $y < 0 || $x >= $memory->width || $y >= $memory->height) {
        throw new OutOfRangeException("The point {$x}, {$y} is outside a frame of {$memory->width} by {$memory->height}.");
    }
    $picture = tvg_picture_new();
    tvg_picture_load_raw($picture, $memory->address + $y * $memory->stride + $x * 4, 1, 1, TVG_COLORSPACE_ARGB8888, true) === TVG_RESULT_SUCCESS || throw new RuntimeException('ThorVG did not load the pixel.');
    $bytes = str_repeat("\0", 4);
    $canvas = tvg_swcanvas_create(TVG_ENGINE_OPTION_DEFAULT);
    tvg_swcanvas_set_target($canvas, $bytes, 1, 1, 1, TVG_COLORSPACE_ARGB8888);
    tvg_canvas_add($canvas, $picture);
    tvg_canvas_update($canvas);
    tvg_canvas_draw($canvas, true);
    tvg_canvas_sync($canvas);

    return [ord($bytes[0]), ord($bytes[1]), ord($bytes[2]), ord($bytes[3])];
}

/**
 * $width x $height memory ext-thorvg allocates for a ThorVG canvas and keeps, zeroed, described as a surface would
 * lend it in $format, premultiplied BGRA when none is given.
 */
function lentMemory(int $width, int $height, ?FormatSpec $format = null, ?int $stride = null): PixelMemory
{
    $stride ??= $width * 4;
    $format ??= FormatSpec::bgra8Premultiplied();
    $owner = tvg_swcanvas_create(TVG_ENGINE_OPTION_DEFAULT);
    tvg_swcanvas_alloc_target($owner, intdiv($stride, 4), $width, $height, TVG_COLORSPACE_ARGB8888) === TVG_RESULT_SUCCESS || throw new RuntimeException('ext-thorvg did not allocate the memory.');

    return new PixelMemory(tvg_swcanvas_get_target_address($owner), $width, $height, $stride, $format, $owner);
}

/**
 * A surface of $width x $height at $scale that lends $lent in each of $forms, and wants a frame of the engine's own
 * in $formats.
 *
 * @param list<FormatSpec> $formats
 */
function lending(int $width, int $height, float $scale, object $lent, array $forms = [PixelMemory::class], array $formats = []): DrawingSurface
{
    return new class($width, $height, $scale, $lent, $forms, $formats) implements DrawingSurface
    {
        public function __construct(
            private readonly int $width,
            private readonly int $height,
            private readonly float $scale,
            private readonly object $lent,
            private readonly array $forms,
            private readonly array $formats,
        ) {}

        public function size(): array
        {
            return [$this->width, $this->height];
        }

        public function scale(): float
        {
            return $this->scale;
        }

        public function lends(): array
        {
            return $this->forms;
        }

        /** A surface that lends memory is not asked which formats a frame of the engine's own is wanted in. */
        public function formats(): array
        {
            if (in_array(PixelMemory::class, $this->forms, true)) {
                throw new LogicException('formats() is not read on a surface that lends memory.');
            }

            return $this->formats;
        }

        public function lend(string $form): object
        {
            in_array($form, $this->forms, true) || throw EngineException::notLent($form, $this->forms);

            return $this->lent;
        }
    };
}

function red(): Color
{
    return new Color(1.0, 0.0, 0.0);
}

function blue(): Color
{
    return new Color(0.0, 0.0, 1.0);
}
