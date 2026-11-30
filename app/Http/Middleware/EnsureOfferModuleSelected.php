<?php

namespace App\Http\Middleware;

use App\Models\AppModule;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureOfferModuleSelected
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(AppModule::where('key', 'offers')->where('is_active', true)->exists(), 404);
        if ($request->session()->get('active_module') !== 'offers') {
            if ($request->expectsJson()) return response()->json(['message' => 'Önce Teklif Takip modülünü seçin.'], 403);
            return redirect()->route('modules.index');
        }

        return $next($request);
    }
}
