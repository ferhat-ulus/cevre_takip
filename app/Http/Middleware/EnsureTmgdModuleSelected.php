<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTmgdModuleSelected
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->session()->get('active_module') === 'tmgd', 403, 'Önce TMGD Takip modülünü seçin.');
        return $next($request);
    }
}
