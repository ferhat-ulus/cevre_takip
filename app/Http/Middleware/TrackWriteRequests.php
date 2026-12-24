<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class TrackWriteRequests
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true) || !$request->user()) {
            return $next($request);
        }

        $started = hrtime(true);
        $id = $request->header('X-Write-Request-ID');
        $key = $id && Str::isUuid($id) ? 'write-request:'.$request->user()->id.':'.$id : null;
        $cache = Cache::store('file');

        if ($key && !$cache->add($key, ['state' => 'running'], 3600)) {
            return response()->json(['message' => 'Bu işlem daha önce gönderildi. Kaydı yenileyip durumunu kontrol edin.'], 409);
        }

        try {
            $response = $next($request);
            if ($key) {
                $cache->put($key, ['state' => 'responded', 'status' => $response->getStatusCode()], 3600);
            }
            return $response;
        } catch (Throwable $exception) {
            if ($key) {
                $cache->put($key, ['state' => 'unknown'], 3600);
            }
            throw $exception;
        } finally {
            $milliseconds = (int) ((hrtime(true) - $started) / 1_000_000);
            if ($milliseconds >= 3000) {
                try {
                    Log::channel('slow_writes')->warning('Slow write request', [
                        'method' => $request->method(),
                        'route' => $request->route()?->uri() ?? 'unknown',
                        'duration_ms' => $milliseconds,
                        'user_id' => $request->user()->id,
                    ]);
                } catch (Throwable) {
                    // Performance logging must not interrupt a write.
                }
            }
        }
    }
}
