<?php

namespace Xsamratx\ElementFlow\Support;

use Illuminate\Contracts\Foundation\Application;

/**
 * Decides if Element Flow may run.
 *
 * Rule of thumb: on in local development, never in production.
 */
class Guard
{
    public static function enabled(Application $app): bool
    {
        // Production is a hard "no", whatever the config says.
        if ($app->environment('production')) {
            return false;
        }

        $setting = $app['config']->get('element-flow.enabled');

        if ($setting !== null && $setting !== '') {
            return filter_var($setting, FILTER_VALIDATE_BOOLEAN);
        }

        // Automatic mode: only for local development with debug on.
        return $app->environment('local') && (bool) $app['config']->get('app.debug');
    }
}
