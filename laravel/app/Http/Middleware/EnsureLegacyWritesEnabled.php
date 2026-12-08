<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureLegacyWritesEnabled
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(
            config('legacy.database.writes_enabled')
                && ! config('legacy.database.read_only'),
            Response::HTTP_SERVICE_UNAVAILABLE,
            'This migrated domain is read-only until its Laravel write cutover is enabled.',
        );

        return $next($request);
    }
}
