<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Threads
    |--------------------------------------------------------------------------
    |
    | ThorVG's worker threads, passed to tvg_engine_init(). 0 draws on the
    | calling thread. ThorVG counts its inits, and only the first one in the
    | process sets the threads: an engine made after another init in the
    | same process draws with the threads that init set.
    |
    */

    'threads' => 0,

];
