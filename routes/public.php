<?php

use App\Http\Controllers\Public\ClubEventController;
use App\Http\Controllers\Public\ContactController;
use App\Http\Controllers\Public\GalleryController;
use App\Http\Controllers\Public\HistoryController;
use App\Http\Controllers\Public\HomeController;
use App\Http\Controllers\Public\MatchController;
use App\Http\Controllers\Public\NewsController;
use App\Http\Controllers\Public\PageController;
use App\Http\Controllers\Public\RunSchedulerController;
use App\Http\Controllers\Public\SearchController;
use App\Http\Controllers\Public\TeamController;
use App\Http\Controllers\Public\TodayEventsController;
use App\Http\Controllers\Public\TrainingController;
use App\Http\Controllers\PublicLeadController;
use App\Http\Middleware\CheckTwoFactorTimeout;
use App\Http\Middleware\EnsureTwoFactorEnabled;
use App\Http\Middleware\SecurityHeadersMiddleware;
use App\Models\Gallery;
use App\Models\Page;
use App\Models\Post;
use App\Models\Team;
use App\Services\SeoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public Routes
|--------------------------------------------------------------------------
|
| Zde jsou definovány veřejné trasy pro frontend basketbalového oddílu.
| Tyto trasy jsou přístupné komukoliv bez nutnosti přihlášení.
|
*/

Route::get('/system/schedule/{token}', RunSchedulerController::class)->name('system.schedule');

Route::get('/dnes-v-klubu', TodayEventsController::class)
    ->withoutMiddleware('web')
    ->middleware([SecurityHeadersMiddleware::class, 'public.maintenance'])
    ->name('public.home.today-events');

Route::name('public.')->middleware(['public.maintenance', 'redirects'])->withoutMiddleware([EnsureTwoFactorEnabled::class, CheckTwoFactorTimeout::class])->group(function (): void {
    // Úvod
    Route::get('/', HomeController::class)->name('home');

    // O klubu
    Route::get('/o-klubu', function () {
        return view('public.about');
    })->name('about');

    // Novinky
    Route::get('/novinky', [NewsController::class, 'index'])->name('news.index');
    Route::get('/novinky/{slug}', [NewsController::class, 'show'])->name('news.show');

    // Zápasy
    Route::get('/zapasy', [MatchController::class, 'index'])->name('matches.index');
    Route::get('/zapasy/{id}', [MatchController::class, 'show'])
        ->whereNumber('id')
        ->name('matches.show');

    // Týmy (plural hlavní přehled)
    Route::get('/tymy', [TeamController::class, 'index'])->name('teams.index');
    Route::get('/tymy/soupisky', [TeamController::class, 'roster'])->name('teams.roster');
    Route::get('/tymy/{slug}', [TeamController::class, 'show'])->name('teams.show');

    // Zpětná kompatibilita: /tym -> 301 redirect na /tymy
    Route::get('/tym', function () {
        return redirect('/tymy', 301);
    });
    Route::get('/tym/{slug}', function ($slug) {
        return redirect('/tymy/'.$slug, 301);
    });

    // Galerie
    Route::get('/galerie', [GalleryController::class, 'index'])->name('galleries.index');
    Route::get('/galerie/{slug}', [GalleryController::class, 'show'])->name('galleries.show');

    // Tréninky
    Route::get('/treninky', [TrainingController::class, 'index'])->name('trainings.index');

    // Akce (Turnaje, Soustředění)
    Route::get('/akce', [ClubEventController::class, 'index'])->name('events.index');
    Route::get('/akce/{id}', [ClubEventController::class, 'show'])
        ->whereNumber('id')
        ->name('events.show');

    // Historie
    Route::get('/historie', [HistoryController::class, 'index'])->name('history.index');

    // Kontakt
    Route::get('/kontakt', [ContactController::class, 'index'])->name('contact.index');
    Route::post('/kontakt', [PublicLeadController::class, 'storeContact'])->name('contact.store')->middleware('throttle:5,1');
    Route::get('/napiste-nam', function (Request $request) {
        return view('public.contact.form', ['to' => $request->query('to', '')]);
    })->name('contact-form');

    // Nábor – GET (statická landing page)
    Route::get('/nabor', function () {
        $teams = Team::where('category', 'senior')->orderBy('slug')->get();

        return view('public.recruitment', compact('teams'));
    })->name('recruitment.index');

    // Nábor – Samostatná stránka s formulářem
    Route::get('/join/{team?}', function ($team = null) {
        $homePage = Page::where('slug', 'home')->first();
        $seo = app(SeoService::class)->getMetadata($homePage); // Základní SEO z homepage
        $seo['title'] = 'Chci hrát za C & E | Kbelští sokoli';

        return view('public.join', compact('team', 'seo'));
    })->name('recruitment.join');

    // Nábor – POST (zpracování leadu)
    Route::post('/nabor', [PublicLeadController::class, 'storeRecruitment'])->name('recruitment.store')->middleware('throttle:5,1');

    // Vyhledávání
    Route::get('/hledat', [SearchController::class, 'index'])->name('search');

    // GDPR
    Route::get('/gdpr', function () {
        return view('public.gdpr');
    })->name('gdpr');

    // Robots.txt & Sitemap & LLMs
    Route::get('/robots.txt', function () {
        return response(file_get_contents(public_path('robots.txt')), 200, ['Content-Type' => 'text/plain']);
    });
    Route::get('/llms.txt', function () {
        return response(file_get_contents(public_path('llms.txt')), 200, ['Content-Type' => 'text/plain']);
    });
    Route::get('/sitemap.xml', function () {
        if (file_exists(public_path('sitemap.xml'))) {
            return response()->file(public_path('sitemap.xml'), ['Content-Type' => 'text/xml']);
        }

        return response()->view('public.sitemap', [
            'pages' => Page::where('status', 'published')->where('is_visible', true)->get(),
            'posts' => Post::where('status', 'published')->where('is_visible', true)->get(),
            'galleries' => Gallery::where('is_public', true)->where('is_visible', true)->get(),
        ], 200)->header('Content-Type', 'text/xml');
    })->name('sitemap');

    // Generic pages (always at the end of the group)
    Route::get('/{slug}', [PageController::class, 'show'])
        ->name('pages.show')
        ->where('slug', '^(?!admin|clenska-sekce|login|logout|logout-success|two-factor|auth|user|api|up|system)[A-Za-z0-9][A-Za-z0-9_-]*$');
});
