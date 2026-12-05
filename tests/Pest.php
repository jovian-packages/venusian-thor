<?php

declare(strict_types=1);

use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\Core\Providers\TopsideServiceProvider;
use Jovian\Rendering\ThorVG\Providers\VenusianThorServiceProvider;

/*
| A real framework core with topside and this package's provider: the engine is reached through topside's engine
| manager and reads lists the application's recorder made. Nothing here opens a window.
*/

foreach (['thorvg'] as $extension) {
    extension_loaded($extension) || throw new RuntimeException("ext-{$extension} is not loaded in this PHP; these tests need it.");
}

pest()->beforeEach(function (): void {
    $this->app = core();
})->in('Unit');

/** A booted framework core with topside's providers and this package's. */
function core(): RenderedInstance
{
    $app = new RenderedInstance(sys_get_temp_dir());
    $app->registerInstance('config', new Repository(['app' => ['name' => 'venusian-thor-tests'], 'main' => ['title' => 'ThorVG Tests']]));
    $app->register(TopsideServiceProvider::class);
    $app->register(VenusianThorServiceProvider::class);
    $app->boot();

    return $app;
}

require_once __DIR__.'/Support/scene.php';
require_once __DIR__.'/Support/fonts.php';
