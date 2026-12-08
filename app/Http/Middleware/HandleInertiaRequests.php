<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $user = $request->user();
        $moduleAccesses = $user?->moduleAccesses()->with('module:id,key')->get()
            ->mapWithKeys(fn ($access) => [$access->module->key => $access->role])->all() ?? [];
        $accountingTopicApprovals = 0;
        if ($user && Schema::hasTable('accounting_topic_sync_requests')) {
            $pendingTopics = DB::table('accounting_topic_sync_requests')->where('status', 'pending');
            if ($user->role === 'admin') {
                $pendingTopics->whereIn('target_module', ['environment', 'accounting']);
            } else {
                $pendingTopics->where('target_module', 'accounting');
            }
            if ($user->role !== 'admin' && empty($moduleAccesses['accounting'])) $pendingTopics->whereRaw('1 = 0');
            $accountingTopicApprovals = $pendingTopics->count();
        }

        return array_merge(parent::share($request), [
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username,
                    'email' => $user->email,
                    // Rolü zorla küçük harfe çevirerek gönderiyoruz
                    'role' => strtolower(trim($user->role)),
                    'active' => (bool) $user->active,
                    'module_accesses' => $moduleAccesses,
                ] : null,
            ],
            'flash' => [
                'error' => fn () => $request->session()->get('error'),
                'success' => fn () => $request->session()->get('success'),
            ],
            'features' => [
                'workPlanner' => (bool) config('work_planner.enabled'),
                'accountingTopicApprovals' => $accountingTopicApprovals,
            ],
        ]);
    }
}
