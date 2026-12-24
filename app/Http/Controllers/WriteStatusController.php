<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Inertia\Inertia;
use SplFileObject;

class WriteStatusController extends Controller
{
    public function show(Request $request, string $id)
    {
        abort_unless(Str::isUuid($id), 404);
        $status = Cache::store('file')->get('write-request:'.$request->user()->id.':'.$id);

        return response()->json($status ?? ['state' => 'unknown'])->header('Cache-Control', 'no-store');
    }

    public function slowWrites()
    {
        $rows = [];
        $files = glob(storage_path('logs/slow-writes-*.log')) ?: [];
        rsort($files);
        foreach (array_slice($files, 0, 14) as $file) {
            $lines = new SplFileObject($file, 'r');
            $lines->seek(PHP_INT_MAX);
            $last = $lines->key();
            for ($line = $last; $line >= max(0, $last - 500) && count($rows) < 200; $line--) {
                $lines->seek($line);
                $entry = json_decode($lines->current(), true);
                if (!is_array($entry) || !isset($entry['context']['duration_ms'])) continue;
                $rows[] = [
                    'time' => $entry['datetime'] ?? null,
                    'method' => $entry['context']['method'] ?? '',
                    'route' => $entry['context']['route'] ?? '',
                    'duration_ms' => $entry['context']['duration_ms'],
                ];
            }
            if (count($rows) >= 200) break;
        }

        return Inertia::render('KayitSureleri', ['rows' => $rows]);
    }
}
