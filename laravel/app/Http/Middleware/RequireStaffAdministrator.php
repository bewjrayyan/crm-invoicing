<?php

namespace App\Http\Middleware;

use App\Models\Staff;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireStaffAdministrator
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $staff = $request->user('staff');

        abort_unless(
            $staff instanceof Staff && $staff->isAdministrator(),
            Response::HTTP_FORBIDDEN,
        );

        return $next($request);
    }
}
