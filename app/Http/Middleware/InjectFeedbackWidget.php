<?php

namespace App\Http\Middleware;

use App\Services\Auth\TwoFactorService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InjectFeedbackWidget
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $this->shouldInject($request, $response)) {
            return $response;
        }

        $this->injectWidget($request, $response);

        return $response;
    }

    protected function shouldInject(Request $request, Response $response): bool
    {
        if (! config('feedback.enabled', true)) {
            return false;
        }

        // 0. Quick path for performance: skip images, css, js by extension before anything else
        $path = $request->getPathInfo();
        if (preg_match('/\.(jpg|jpeg|png|gif|svg|webp|css|js|map|woff|woff2|ttf|eot)$/i', $path)) {
            return false;
        }

        // 1. MUST be HTML response
        $contentType = $response->headers->get('Content-Type');
        if (! str_contains((string) $contentType, 'text/html')) {
            return false;
        }

        // 2. MUST be authenticated OR on a test host
        $user = $request->user();
        if ($user && ! app(TwoFactorService::class)->canUseAuthenticatedFeatures($request, $user)) {
            return false;
        }

        $host = $request->getHost();
        $isTestHost = str_contains($host, 'new.') || str_contains($host, '.new.') || str_contains($host, 'staging.') || str_contains($host, 'dev.') || str_contains($host, '.test') || str_contains($host, 'localhost');

        if (! $user && ! $isTestHost) {
            return false;
        }

        // 3. Skip AJAX/JSON/Widget/Livewire requests
        if ($request->isXmlHttpRequest() ||
            $request->expectsJson() ||
            $request->hasHeader('X-Livewire') ||
            $request->routeIs('feedback.*')) {
            return false;
        }

        // 4. Skip redirects, special responses and partials
        if ($response instanceof RedirectResponse ||
            $response instanceof StreamedResponse ||
            $response instanceof BinaryFileResponse ||
            $response->isServerError() ||
            $response->isClientError()) {
            return false;
        }

        // 5. Content check: MUST have </body> tag for reliable injection
        $content = $response->getContent();
        if (! str_contains($content, '</body>')) {
            return false;
        }

        return true;
    }

    protected function getSourceArea(Request $request): string
    {
        $path = $request->getPathInfo();
        if ($path === '/admin' || str_starts_with($path, '/admin/')) {
            return 'admin';
        }
        if ($path === '/member' || str_starts_with($path, '/member/')) {
            return 'member';
        }

        return 'public';
    }

    protected function injectWidget(Request $request, Response $response): void
    {
        $content = $response->getContent();

        if (str_contains($content, 'ks-fb-loader') || str_contains($content, 'ks-fb-root')) {
            return; // Již injektováno nebo přítomno
        }

        try {
            $widgetUrl = route('feedback.widget');
            $jsUrl = '';

            // Optimalizováno: Cachujeme URL widgetu v rámci requestu a framework cache, ale s ohledem na verzi manifestu
            $manifestPath = public_path('build/manifest.json');
            $mtime = file_exists($manifestPath) ? filemtime($manifestPath) : '0';
            $cacheKey = "feedback_widget_js_url_{$mtime}";

            $jsUrl = Cache::remember($cacheKey, 3600, function () use ($manifestPath) {
                if (file_exists($manifestPath)) {
                    $manifest = json_decode(file_get_contents($manifestPath), true);
                    if (isset($manifest['resources/js/feedback-widget.js']['file'])) {
                        return asset('build/'.$manifest['resources/js/feedback-widget.js']['file']);
                    }
                }

                return '';
            });

            if (empty($jsUrl)) {
                return;
            }

            $renderParams = ['url' => $request->fullUrl()];
            if (Auth::check()) {
                $renderParams['user_id'] = Auth::id();
            }

            // Strategy logic
            $strategy = config('feedback.screenshot.strategy', 'auto');
            $area = $this->getSourceArea($request);
            if (in_array($area, ['admin', 'member'])) {
                $strategy = 'playwright';
            }

            $cfg = [
                'strategy' => $strategy,
                'area' => $area, // Pro debug v JS
                'isLocal' => app()->environment('local'),
                'playwright' => [
                    'enabled' => config('feedback.screenshot.playwright.enabled', true),
                    'timeout' => (int) config('feedback.screenshot.playwright.timeout', 30000),
                    'renderUrl' => URL::temporarySignedRoute('screenshot.render', now()->addHours(24), $renderParams),
                ],
                'endpoints' => [
                    'serverScreenshot' => Route::has('feedback.screenshot') ? route('feedback.screenshot') : null,
                ],
            ];
            $cfgJson = json_encode($cfg);

        } catch (\Exception $e) {
            Log::warning('Feedback widget initialization failed, skipping injection: '.$e->getMessage());

            return;
        }

        $loader = <<<HTML
<script id="ks-fb-config" class="ks-feedback-ignore">window.KS_FEEDBACK_CONFIG = {$cfgJson};</script>
<script id="ks-fb-loader" class="ks-feedback-ignore" data-navigate-once>
    (function() {
        let isFeedbackLoading = false;

        function loadFeedback() {
            if (isFeedbackLoading || document.getElementById('ks-fb-root')) {
                return;
            }
            isFeedbackLoading = true;

            // 1. Load the script first (if not already loaded)
            if (!window.ksFeedbackWidgetRegistered && !document.querySelector('script[src*="feedback-widget"]')) {
                const script = document.createElement('script');
                script.src = '{$jsUrl}';
                script.type = 'module';
                document.head.appendChild(script);
            }

            // Fetch the widget HTML
            fetch('{$widgetUrl}')
                .then(response => response.text())
                .then(html => {
                    if (!html || document.getElementById('ks-fb-root')) return;

                    // Počkáme na registraci komponenty v Alpine
                    let attempts = 0;
                    const checkRegistration = () => {
                        attempts++;
                        if (window.ksFeedbackWidgetRegistered) {
                            const temp = document.createElement('div');
                            temp.innerHTML = html.trim();
                            const widgetRoot = temp.querySelector('#ks-fb-root');
                            if (widgetRoot) {
                                document.body.appendChild(widgetRoot);
                                // Pokud už Alpine běží, musíme ho upozornit na nový prvek
                                if (window.Alpine && typeof window.Alpine.initTree === 'function') {
                                    window.Alpine.initTree(widgetRoot);
                                }
                            }
                        } else if (attempts < 100) {
                            setTimeout(checkRegistration, 50);
                            return; // Wait for the next check
                        } else {
                            console.error('Feedback widget: Alpine component registration timeout');
                        }
                        isFeedbackLoading = false;
                    };
                    checkRegistration();
                })
                .catch(err => {
                    console.error('Feedback widget load failed', err);
                    isFeedbackLoading = false;
                });
        }

        loadFeedback();
        document.addEventListener('livewire:navigated', loadFeedback);
    })();
</script>
HTML;

        // Bezpečné vložení před </body>
        // Použijeme replace, aby se zamezilo chybnému rozdělení stringu
        $pos = strripos($content, '</body>');

        if ($pos !== false) {
            $newContent = substr_replace($content, $loader."\n</body>", $pos, 7);
            $response->setContent($newContent);
        }
    }
}
