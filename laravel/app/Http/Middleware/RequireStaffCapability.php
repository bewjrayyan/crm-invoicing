<?php

namespace App\Http\Middleware;

use App\Models\Staff;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireStaffCapability
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(
        Request $request,
        Closure $next,
        string $capability,
        ?string $feature = null,
    ): Response {
        $staff = $request->user('staff');

        abort_unless(
            $staff instanceof Staff && $staff->canPerform($capability, $feature),
            Response::HTTP_FORBIDDEN,
        );

        return $next($request);
    }
}
