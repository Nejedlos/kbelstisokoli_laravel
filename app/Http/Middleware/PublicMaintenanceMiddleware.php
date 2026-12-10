<?php

namespace App\Http\Middleware;

use App\Services\Auth\TwoFactorService;
use App\Services\BrandingService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class PublicMaintenanceMiddleware
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $branding = app(BrandingService::class)->getSettings();

        if (! data_get($branding, 'maintenance_mode')) {
            return $next($request);
        }

        if ($request->routeIs('public.home.today-events')) {
            return response()->noContent()->header('Cache-Control', 'private, no-store');
        }

        $user = $request->user();
        if ($user?->canAccessAdmin() && app(TwoFactorService::class)->canUseAuthenticatedFeatures($request, $user)) {
            return $next($request);
        }

        // Pokud je zapnutý maintenance mode, přesměrujeme všechny veřejné podstránky na úvodní stránku
        if ($request->routeIs('public.*') && ! $request->routeIs('public.home')) {

            Log::info('PublicMaintenanceMiddleware.redirect', [
                'path' => $request->path(),
                'route' => optional($request->route())->getName(),
            ]);

            return redirect()->route('public.home');
        }

        return $next($request);
    }
}
