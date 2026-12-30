<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppModule;
use App\Models\EnvironmentInvoiceImport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

class EnvironmentInvoiceController extends Controller
{
    public function index(Request $request)
    {
        $period = (string) $request->query('period', now('Europe/Istanbul')->subMonth()->format('Y-m'));
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) {
            $period = now('Europe/Istanbul')->subMonth()->format('Y-m');
        }

        $import = EnvironmentInvoiceImport::query()->whereDate('period_month', $period.'-01')->first();
        $query = $import?->records()->orderBy('current_account_name')->orderBy('document_date')->orderBy('id');
        $search = trim((string) $request->query('q', ''));
        if ($query && $search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($builder) use ($like) {
                $builder->where('current_account_name', 'like', $like)
                    ->orWhere('tax_id', 'like', $like)
                    ->orWhere('description', 'like', $like)
                    ->orWhere('series_no', 'like', $like)
                    ->orWhere('sequence_no', 'like', $like)
                    ->orWhereDate('document_date', 'like', $like);
            });
        }

        $suggestionRequest = $request->boolean('suggestions');
        $suggestions = $query && $suggestionRequest && mb_strlen($search) >= 2
            ? (clone $query)->limit(8)->get()->map(fn ($record) => [
                'id' => $record->id,
                'current_account_name' => $record->current_account_name,
                'tax_id' => $record->tax_id,
                'description' => $record->description,
                'document_date' => $record->document_date?->format('Y-m-d'),
                'series_no' => $record->series_no,
                'sequence_no' => $record->sequence_no,
            ])->values()
            : [];
        $hasSearched = $search !== '' && !$suggestionRequest;
        $records = $query && $hasSearched ? $query->paginate(30)->withQueryString() : null;
        $periods = EnvironmentInvoiceImport::query()->orderByDesc('period_month')->pluck('period_month')
            ->map(fn ($date) => CarbonImmutable::parse($date)->format('Y-m'))->values();
        $accountingModule = AppModule::query()->where('key', 'accounting')->first();
        $accountingRole = $accountingModule
            ? $request->user()->moduleAccesses()->where('module_id', $accountingModule->id)->value('role')
            : null;

        $isAccounting = $request->routeIs('accounting.environment-invoices.index');

        return Inertia::render($isAccounting ? 'MuhasebeFaturaBilgileri' : 'FaturaBilgileri', [
            'period' => $period,
            'search' => $search,
            'hasSearched' => $hasSearched,
            'suggestionQuery' => $suggestionRequest ? $search : '',
            'suggestions' => $suggestions,
            'periods' => $periods,
            'importInfo' => $import ? [
                'period' => $period,
                'row_count' => $import->row_count,
                'uploaded_at' => $import->updated_at?->toIso8601String(),
            ] : null,
            'records' => $records ? [
                'data' => $records->getCollection()->map(fn ($record) => [
                    'id' => $record->id,
                    'current_account_name' => $record->current_account_name,
                    'tax_id' => $record->tax_id,
                    'description' => $record->description,
                    'document_date' => $record->document_date?->format('Y-m-d'),
                    'series_no' => $record->series_no,
                    'sequence_no' => $record->sequence_no,
                ])->values(),
                'current_page' => $records->currentPage(),
                'last_page' => $records->lastPage(),
                'total' => $records->total(),
                'links' => $records->linkCollection()->toArray(),
            ] : ['data' => [], 'current_page' => 1, 'last_page' => 1, 'total' => 0, 'links' => []],
            'canUpload' => $request->user()->role === 'admin' || $accountingRole === AppModule::ROLE_ADVISOR,
        ]);
    }

    public function import(Request $request)
    {
        $values = $request->validate([
            'period' => ['required', 'date_format:Y-m'],
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:10240'],
            'replace_period' => ['nullable', 'boolean'],
        ], [
            'period.required' => 'Fatura dönemi sunucuya ulaşmadı. Dönemi seçip tekrar deneyin.',
            'period.date_format' => 'Fatura dönemi geçersiz. Ay ve yıl seçin.',
            'file.required' => 'Excel dosyası sunucuya ulaşmadı. Dosyayı yeniden seçip tekrar deneyin.',
            'file.uploaded' => 'Excel yüklenemedi. Dosya boyutunu kontrol edip tekrar deneyin.',
            'file.file' => 'Geçerli bir Excel dosyası seçin.',
            'file.mimes' => 'Yalnızca .xlsx veya .xls dosyaları yüklenebilir.',
            'file.max' => 'Excel dosyası en fazla 10 MB olabilir.',
            'replace_period.boolean' => 'Dönemi yenileme seçimi geçersiz. Tekrar deneyin.',
        ]);

        try {
            $rows = $this->readRows($request->file('file')->getPathname());
        } catch (Throwable $exception) {
            throw ValidationException::withMessages([
                'file' => 'Excel okunamadı: '.$exception->getMessage(),
            ]);
        }

        if ($rows === []) {
            throw ValidationException::withMessages(['file' => 'Excel içinde aktarılabilir fatura kaydı bulunamadı.']);
        }

        $periodDate = CarbonImmutable::createFromFormat('!Y-m', $values['period'])->startOfMonth()->toDateString();
        if (EnvironmentInvoiceImport::query()->whereDate('period_month', $periodDate)->exists() && empty($values['replace_period'])) {
            throw ValidationException::withMessages([
                'replace_period' => 'Bu dönem için daha önce liste yüklenmiş. Yenilemek istiyorsanız önceki listenin yeni dosyayla değiştirileceğini onaylayın.',
            ]);
        }

        DB::transaction(function () use ($values, $rows, $request, $periodDate) {
            $import = EnvironmentInvoiceImport::query()->firstOrNew(['period_month' => $periodDate]);
            if ($import->exists) {
                $import->records()->delete();
            }
            $import->uploaded_by = $request->user()->id;
            $import->row_count = count($rows);
            $import->save();

            foreach (array_chunk($rows, 200) as $chunk) {
                $import->records()->createMany($chunk);
            }
        });

        return redirect()->route('accounting.index', ['section' => 'overview'])
            ->with('success', count($rows).' fatura satırı portala aktarıldı. Excel dosyası saklanmadı.');
    }

    /** @return array<int, array<string, string|null>> */
    private function readRows(string $path): array
    {
        $spreadsheet = IOFactory::load($path);
        try {
            $sheet = $spreadsheet->getSheet(0);
            $headerRow = null;
            $columns = [];
            $aliases = [
                'current_account_name' => ['cari kart adi', 'cari adi'],
                'tax_id' => ['tckn vkn', 'tckn vkn no', 'vergi kimlik numarasi'],
                'description' => ['aciklama'],
                'document_date' => ['evrak tarihi', 'belge tarihi'],
                'series_no' => ['seri no', 'seri numarasi'],
                'sequence_no' => ['sira no', 'sira numarasi'],
            ];

            for ($row = 1; $row <= min(15, $sheet->getHighestDataRow()); $row++) {
                $candidate = [];
                foreach ($aliases as $field => $names) {
                    foreach (range(1, max(1, Coordinate::columnIndexFromString($sheet->getHighestDataColumn()))) as $column) {
                        $header = $this->normalizeHeader((string) $sheet->getCell(Coordinate::stringFromColumnIndex($column).$row)->getFormattedValue());
                        if (in_array($header, $names, true)) {
                            $candidate[$field] = $column;
                            break;
                        }
                    }
                }
                if (count($candidate) === count($aliases)) {
                    $headerRow = $row;
                    $columns = $candidate;
                    break;
                }
            }

            if ($headerRow === null) {
                throw new \RuntimeException('Beklenen altı sütun başlığı bulunamadı. Cari Kart Adı, TCKN/VKN, Açıklama, Evrak Tarihi, Seri No ve Sıra No başlıkları olmalı.');
            }

            $rows = [];
            for ($row = $headerRow + 1; $row <= $sheet->getHighestDataRow(); $row++) {
                $value = fn (string $field) => trim((string) $sheet->getCell(Coordinate::stringFromColumnIndex($columns[$field]).$row)->getFormattedValue());
                $name = $value('current_account_name');
                if ($name === '') {
                    continue;
                }
                $documentDate = $this->parseDate($sheet->getCell(Coordinate::stringFromColumnIndex($columns['document_date']).$row)->getValue(), $value('document_date'));
                if ($documentDate === null) {
                    throw new \RuntimeException($row.'. satırdaki Evrak Tarihi boş veya geçersiz.');
                }
                $rows[] = [
                    'current_account_name' => Str::limit($name, 500, ''),
                    'tax_id' => $value('tax_id') !== '' ? Str::limit($value('tax_id'), 32, '') : null,
                    'description' => $value('description') !== '' ? $value('description') : null,
                    'document_date' => $documentDate,
                    'series_no' => $value('series_no') !== '' ? Str::limit($value('series_no'), 30, '') : null,
                    'sequence_no' => $value('sequence_no') !== '' ? Str::limit($value('sequence_no'), 50, '') : null,
                ];
            }

            return $rows;
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    private function normalizeHeader(string $value): string
    {
        $value = mb_strtolower(trim($value), 'UTF-8');
        $value = strtr($value, ['ı' => 'i', 'İ' => 'i', 'ş' => 's', 'ğ' => 'g', 'ü' => 'u', 'ö' => 'o', 'ç' => 'c']);
        return preg_replace('/[^a-z0-9]+/', ' ', $value) ? trim(preg_replace('/[^a-z0-9]+/', ' ', $value)) : '';
    }

    private function parseDate(mixed $raw, string $formatted): ?string
    {
        if (is_numeric($raw)) {
            try {
                return CarbonImmutable::instance(ExcelDate::excelToDateTimeObject((float) $raw))->toDateString();
            } catch (Throwable) {
                return null;
            }
        }
        foreach (['d/m/Y', 'd.m.Y', 'Y-m-d', 'd/m/y', 'd.m.y'] as $format) {
            try {
                return CarbonImmutable::createFromFormat('!'.$format, trim($formatted))->toDateString();
            } catch (Throwable) {
                // Continue with the other date formats.
            }
        }
        try {
            return CarbonImmutable::parse($formatted)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }
}
