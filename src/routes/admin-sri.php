<?php

use A17\Twill\Facades\TwillRoutes;
use Illuminate\Support\Facades\Route;

// URL nests under the existing /twillSecurityHeaders path. We deliberately do NOT
// add a Route::name('twillSecurityHeaders.') group here — Twill's buildModuleRoutes
// auto-derives the route-name prefix from the URL prefix and would double-apply it.
Route::prefix('twillSecurityHeaders')->group(function () {
    // @phpstan-ignore-next-line
    TwillRoutes::module('sri');
});
