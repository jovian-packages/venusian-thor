<?php

namespace Jovian\Rendering\ThorVG\Engine;

use Tvg_Paint;
use Surface\Contracts\Graphics\Picture;
use Surface\Contracts\Engines\EngineCapability;

/**
 * A picture made ready for ThorVG: a scene that is never added to a canvas, which each place the picture is drawn
 * duplicates, and what the picture used that ThorVG lacks. Pictures that carry glyph masks keep one cached template
 * per scale (and one un-snapped template per scale for transformed groups) so the same Picture can be drawn on frames
 * at different scales while engine()->kept[$picture] stays one object.
 */
class ThorVGPicture
{
    /** @var array<string, Tvg_Paint> cached mask-bearing templates keyed by scale and snap mode */
    protected array $variants = [];

    /** @param array<string, EngineCapability> $missed by the capability's value */
    public function __construct(
        public readonly Tvg_Paint $template,
        public readonly array $missed,
        public readonly bool $hasMasks = false,
        ?string $variantKey = null,
    ) {
        if($hasMasks && ! is_null($variantKey))
        {
            $this->variants[$variantKey] = $template;
        }
    }

    /**
     * A template for $picture at $scale and the enclosing group's snap state, reusing a cached template when available
     * and avoiding unbounded caching for fractional group offsets.
     */
    public function templateFor(Picture $picture, float $scale, bool $snap, float $groupFx, float $groupFy, string $maskKey, bool $cacheable): Tvg_Paint
    {
        if(! $this->hasMasks)
        {
            return $this->template;
        }
        if(isset($this->variants[$maskKey]))
        {
            return $this->variants[$maskKey];
        }
        $scene = ThorVGCompiler::compileScene($picture, $scale, $snap, $groupFx, $groupFy);
        if($cacheable)
        {
            $this->variants[$maskKey] = $scene;
        }

        return $scene;
    }
}
