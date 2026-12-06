<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class RunSchedulerController extends Controller
{
    public function __invoke(Request $request, string $token): Response
    {
        $configuredToken = config('app.schedule_token');
        abort_unless(is_string($configuredToken) && $configuredToken !== '' && hash_equals($configuredToken, $token), 403, __('scheduler.invalid_token'));

        if (! config('app.schedule_http_enabled')) {
            return response()->noContent();
        }

        if (PHP_SAPI !== 'cli') {
            set_time_limit(300);
        }
        $exitCode = Artisan::call('schedule:run');
        $output = Artisan::output();
        $success = $exitCode === 0;
        $heartbeat = $success ? $this->recordHeartbeat() : null;

        if (! $success) {
            Log::error('HTTP scheduler invocation failed.', ['exit_code' => $exitCode]);
        }

        $message = $success ? __('scheduler.started') : __('scheduler.failed');
        $status = $success ? Response::HTTP_OK : Response::HTTP_INTERNAL_SERVER_ERROR;

        if ($request->wantsJson() || $request->ajax() || $request->has('json')) {
            $cachePath = config('cache.stores.file.path');

            return response()->json([
                'status' => $success ? 'success' : 'error',
                'message' => $message,
                'heartbeat' => [
                    'success' => $heartbeat !== null,
                    'time' => $heartbeat,
                    'error' => $heartbeat === null ? __('scheduler.heartbeat_failed') : null,
                    'cache_driver' => config('cache.default'),
                    'storage_path' => storage_path(),
                    'cache_path' => $cachePath,
                    'is_writable' => is_string($cachePath) && is_writable($cachePath),
                ],
                'output' => $output,
            ], $status);
        }

        return response($message.PHP_EOL.$output, $status)->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    private function recordHeartbeat(): ?string
    {
        $time = now();
        $stored = false;

        foreach (array_unique([config('cache.default'), 'file']) as $store) {
            try {
                if (Cache::store($store)->put('scheduler_heartbeat', $time)) {
                    $stored = true;
                } else {
                    Log::error('Scheduler heartbeat could not be stored.', ['store' => $store]);
                }
            } catch (Throwable $exception) {
                Log::error('Scheduler heartbeat could not be stored.', [
                    'store' => $store,
                    'exception_type' => $exception::class,
                ]);
            }
        }

        return $stored ? $time->toDateTimeString() : null;
    }
}
