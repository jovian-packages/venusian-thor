<?php

namespace Jovian\Rendering\ThorVG\Providers;

use Surface\Engines\EngineManager;
use Voyager\NutsAndBolts\ServiceProvider;
use Voyager\Contracts\Core\FrameworkCore;
use Jovian\Rendering\ThorVG\Engine\ThorVGEngine;

class VenusianThorServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->callAfterResolving('engines', function (EngineManager $engines): void {
            $engines->extend('thorvg', fn (FrameworkCore $app) => new ThorVGEngine(
                (int) $app->make('config')->get('thorvg.threads', 0),
            ));
        });
    }

    public function boot(): void
    {
        $source = realpath($raw = __DIR__.'/../../config/thorvg.php') ?: $raw;
        $this->publishes([$source => $this->app->configPath('thorvg.php')], 'thorvg-config');
        $this->mergeConfigFrom($source, 'thorvg');
    }
}
