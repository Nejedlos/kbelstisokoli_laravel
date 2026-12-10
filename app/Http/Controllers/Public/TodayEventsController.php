<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Services\PublicTodayEvents;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class TodayEventsController extends Controller
{
    public function __invoke(Request $request, PublicTodayEvents $today): Response
    {
        $locale = $request->query('lang');
        if (in_array($locale, config('app.supported_locales'), true)) {
            app()->setLocale($locale);
        }

        $events = $today->get();

        return response()->view('public.partials.today-events', compact('events'), headers: [
            'Cache-Control' => 'private, no-store',
            'Content-Language' => app()->getLocale(),
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
