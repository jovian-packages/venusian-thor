<?php

namespace Jovian\Rendering\ThorVG\Engine;

use Tvg_Paint;
use Surface\Contracts\Engines\Capability;

/**
 * A picture made ready for ThorVG: a scene that is never added to a canvas, which each place the picture is drawn
 * duplicates, and what the picture used that ThorVG lacks.
 */
readonly class ThorVGPicture
{
    /** @param array<string, Capability> $missed by the capability's value */
    public function __construct(
        public Tvg_Paint $template,
        public array $missed,
    ) {}
}
