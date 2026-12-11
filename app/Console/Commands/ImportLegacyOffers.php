<?php

namespace App\Console\Commands;

use App\Models\Firm;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

class ImportLegacyOffers extends Command
{
    private array $knownPersonNames = [];

    protected $signature = 'offers:import-legacy-xlsx
        {file : Path to the historical offer workbook}
        {--apply : Write validated rows to the database; without this, only show a preview}
        {--created-by= : Active admin user ID recorded as the importer}';

    protected $description = 'Preview or import historical offer rows from the legacy Excel workbook.';

    public function handle(): int
    {
        $file = (string) $this->argument('file');
        if (! is_file($file) || ! is_readable($file)) {
            $this->components->error('Excel dosyası okunamıyor.');

            return self::FAILURE;
        }

        $reader = IOFactory::createReaderForFile($file);
        $reader->setReadDataOnly(true);
        $reader->setReadFilter(new OfferWorkbookReadFilter);
        $spreadsheet = $reader->load($file);
        $this->knownPersonNames = User::query()->where('active', true)->pluck('name')
            ->map(fn (string $name) => $this->normalize($name))->flip()->all();
        $tags = array_values(array_diff(config('offer_tags', []), ['GELEN ARAMA VE TEKLİFLER']));
        // Keep the import identity stable when this workbook is later completed
        // with the currently missing rows. That lets a later run import only
        // new rows without duplicating rows already imported from this file.
        $workbookId = hash('sha256', mb_strtolower(pathinfo($file, PATHINFO_BASENAME)));
        $prepared = [];
        $skipped = ['missing_company' => 0, 'missing_date' => 0, 'missing_source' => 0, 'unrecognized_sheet' => 0];
        $statusCounts = [];
        $unparsedPrices = 0;
        $sourceCounts = [];
        $incompleteRows = [];
        $sheetNames = [];
        foreach ($spreadsheet->getSheetNames() as $sheetName) {
            $sheetNames[$this->normalize($sheetName)] = $sheetName;
        }
        $sheetStats = [];

        $sheetAliases = ['EK3 RAPORU' => 'TMGD EK3 RAPORU'];
        foreach ($tags as $tag) {
            $actualSheetName = $sheetNames[$this->normalize($tag)]
                ?? (isset($sheetAliases[$tag]) ? ($sheetNames[$this->normalize($sheetAliases[$tag])] ?? null) : null);
            if (! $actualSheetName) {
                continue;
            }

            $sheet = $spreadsheet->getSheetByName($actualSheetName);
            if (! $sheet) {
                continue;
            }

            $headers = $this->headerMap($sheet);
            $sheetStats[$tag] = ['Etiket' => $tag, 'Excel sekmesi' => $actualSheetName, 'Başlık satırı' => $headers['row'] ?? 'tanınmadı', 'Dolu satır' => 0, 'Aktarılacak' => 0, 'Firma eksik' => 0, 'Tarih eksik' => 0, 'Kaynak eksik' => 0];
            if (! isset($headers['company'], $headers['date'])) {
                $skipped['unrecognized_sheet']++;
                continue;
            }

            for ($row = $headers['row'] + 1; $row <= min($sheet->getHighestRow(), 2000); $row++) {
                $company = trim((string) $this->cell($sheet, $headers['company'], $row));
                $reference = isset($headers['reference']) ? trim((string) $this->cell($sheet, $headers['reference'], $row)) : '';
                if ($company === '' && $reference === '') {
                    continue;
                }
                $sheetStats[$tag]['Dolu satır']++;
                if ($company === '') {
                    $skipped['missing_company']++;
                    $sheetStats[$tag]['Firma eksik']++;
                    $incompleteRows[] = [$tag, $row, $reference, 'Firma adı eksik'];
                    continue;
                }

                $inquiryDate = $this->dateValue($this->cell($sheet, $headers['date'], $row));
                if (! $inquiryDate) {
                    $skipped['missing_date']++;
                    $sheetStats[$tag]['Tarih eksik']++;
                    $incompleteRows[] = [$tag, $row, $reference, 'Tarih eksik'];
                    continue;
                }

                $sourceRaw = isset($headers['source']) ? trim((string) $this->cell($sheet, $headers['source'], $row)) : '';
                if ($sourceRaw === '') {
                    $skipped['missing_source']++;
                    $sheetStats[$tag]['Kaynak eksik']++;
                    $incompleteRows[] = [$tag, $row, $reference, 'Ulaşım kaynağı eksik'];
                    continue;
                }
                $sheetStats[$tag]['Aktarılacak']++;

                [$sourceType, $sourceDetail] = $this->source($sourceRaw);
                $outcomeRaw = isset($headers['outcome']) ? (string) $this->cell($sheet, $headers['outcome'], $row) : '';
                $stageRaw = isset($headers['stage']) ? (string) $this->cell($sheet, $headers['stage'], $row) : '';
                $status = $this->status($outcomeRaw, $stageRaw);
                $statusCounts[$status] = ($statusCounts[$status] ?? 0) + 1;
                $sourceCounts[$sourceType] = ($sourceCounts[$sourceType] ?? 0) + 1;

                $rawPrice = isset($headers['price']) ? $this->cell($sheet, $headers['price'], $row) : null;
                $amount = $this->parseNetAmount($rawPrice);
                if ($rawPrice !== null && trim((string) $rawPrice) !== '' && $amount === null) {
                    $unparsedPrices++;
                }

                [$email, $phone] = $this->extractContact(isset($headers['contact']) ? (string) $this->cell($sheet, $headers['contact'], $row) : '');
                $note = $this->buildNote($actualSheetName, $tag, $reference, $sourceRaw, $outcomeRaw, $stageRaw, $headers, $sheet, $row, $rawPrice);
                $marker = sprintf('[legacy-xlsx:%s:%s:%d]', $workbookId, substr(hash('sha256', $tag), 0, 10), $row);

                $prepared[] = [
                    'source_key' => $marker,
                    'sheet' => $tag,
                    'row' => $row,
                    'reference' => $reference,
                    'customer_name' => Str::limit($company, 255, ''),
                    'customer_type' => ($this->isExistingCustomer($sourceRaw) || $this->isRenewal($outcomeRaw.' '.$stageRaw.' '.$sourceRaw)) ? 'existing' : 'prospect',
                    'firm_id' => null,
                    'tags' => [$tag],
                    'source_type' => $sourceType,
                    'source_detail' => $sourceDetail === '' ? null : Str::limit($sourceDetail, 255, ''),
                    'inquiry_date' => $inquiryDate,
                    'sent_date' => null,
                    'follow_up_date' => $status === 'bekleniyor' && isset($headers['follow'])
                        ? $this->dateValue($this->cell($sheet, $headers['follow'], $row))
                        : null,
                    'status' => $status,
                    'net_amount' => $amount,
                    'contact_email' => $email,
                    'contact_phone' => $phone,
                    'note' => Str::limit($note, 5000, ''),
                ];
            }
        }

        $firmMatches = $this->existingFirmMatches();
        foreach ($prepared as &$offer) {
            $matches = $firmMatches[$this->normalize($offer['customer_name'])] ?? [];
            if (count($matches) === 1) {
                $offer['firm_id'] = $matches[0]['id'];
                $offer['customer_type'] = 'existing';
            }
        }
        unset($offer);

        $existingOfferMatches = $this->existingOfferMatches($prepared);

        $this->table(
            ['Önizleme', 'Sayı'],
            [
                ['Aktarılabilir kayıt', count($prepared)],
                ['Firma adı eksik', $skipped['missing_company']],
                ['Tarih eksik', $skipped['missing_date']],
                ['Kaynak bilgisi eksik', $skipped['missing_source']],
                ['Etiketi/sütunları tanınmayan sekme', $skipped['unrecognized_sheet']],
                ['Eşleşen mevcut tesis', count(array_filter($prepared, fn (array $row) => $row['firm_id'] !== null))],
                ['Tutar alanına aktarılmayıp notta korunacak fiyat', $unparsedPrices],
                ['Mevcut teklifle aynı firma/konu/tarih olasılığı', count($existingOfferMatches)],
            ],
        );
        $this->line('Durumlar: '.json_encode($statusCounts, JSON_UNESCAPED_UNICODE));
        $this->line('Kaynak türleri: '.json_encode($sourceCounts, JSON_UNESCAPED_UNICODE));
        if ($this->option('verbose')) {
            $this->table(['Etiket', 'Excel sekmesi', 'Başlık satırı', 'Dolu satır', 'Aktarılacak', 'Firma eksik', 'Tarih eksik', 'Kaynak eksik'], array_values($sheetStats));
            if ($incompleteRows !== []) {
                $this->line('Eksik bilgiler nedeniyle içe alınmayan Excel satırları:');
                $this->table(['Etiket', 'Satır', 'Excel teklif no', 'Neden'], $incompleteRows);
            }
            if ($existingOfferMatches !== []) {
                $this->line('Portalda aynı firma, konu ve ilk temas tarihine sahip olası kayıtlar:');
                $this->table(['Etiket', 'Firma', 'İlk temas', 'Portal kayıt ID'], $existingOfferMatches);
            }
        }

        if (! $this->option('apply')) {
            $this->components->info('Önizleme yapıldı; veritabanına hiçbir kayıt yazılmadı.');

            return self::SUCCESS;
        }

        if ($existingOfferMatches !== []) {
            $this->components->warn('Aynı firma/konu/tarihe sahip mevcut kayıtlar bulundu. Excel satırları, kararlaştırıldığı gibi ayrı kayıt olarak aktarılacak; mevcut kayıtlar değiştirilmez.');
        }

        $createdBy = $this->option('created-by')
            ? User::query()->where('active', true)->where('role', 'admin')->find((int) $this->option('created-by'))
            : User::query()->where('active', true)->where('role', 'admin')->orderBy('id')->first();
        if (! $createdBy) {
            $this->components->error('Aktif yönetici bulunamadı. --created-by ile aktif yönetici kullanıcı ID’si verin.');

            return self::FAILURE;
        }

        $inserted = 0;
        $alreadyImported = 0;
        DB::transaction(function () use ($prepared, $createdBy, &$inserted, &$alreadyImported): void {
            $existingKeys = DB::table('offers')->whereNotNull('legacy_import_key')->pluck('legacy_import_key')->flip()->all();
            foreach ($prepared as $offer) {
                if (isset($existingKeys[$offer['source_key']])) {
                    $alreadyImported++;
                    continue;
                }
                $now = now();
                $offer['legacy_import_key'] = $offer['source_key'];
                $offer['tags'] = json_encode($offer['tags'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                unset($offer['source_key'], $offer['sheet'], $offer['row'], $offer['reference']);
                DB::table('offers')->insert($offer + [
                    'preparer_id' => null,
                    'created_by' => $createdBy->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $inserted++;
            }
        });

        $this->components->info("Aktarılan: {$inserted}; daha önce aktarılmış olduğu için atlanan: {$alreadyImported}.");

        return self::SUCCESS;
    }

    private function headerMap($sheet): array
    {
        $maxColumn = min(Coordinate::columnIndexFromString($sheet->getHighestColumn()), 25);
        for ($row = 1; $row <= min($sheet->getHighestRow(), 15); $row++) {
            $values = [];
            for ($column = 1; $column <= $maxColumn; $column++) {
                $values[$column] = $this->normalizeHeader((string) $this->cell($sheet, $column, $row));
            }
            $reference = null;
            foreach ($values as $column => $value) {
                if ($value === 'teklif no' || $value === 'sozlesme no') {
                    $reference = $column;
                    break;
                }
            }
            if (! $reference) {
                continue;
            }

            $map = ['row' => $row, 'reference' => $reference];
            foreach ($values as $column => $value) {
                if (in_array($value, ['firma', 'firma adi', 'firma ismi', 'firma unvani'], true)) {
                    $map['company'] ??= $column;
                } elseif ($value === 'tarih') {
                    $map['date'] ??= $column;
                } elseif (str_contains($value, 'istenen') || str_contains($value, 'istenilen') || str_contains($value, 'planlanan')) {
                    if (str_contains($value, 'arama')) {
                        $map['follow'] ??= $column;
                    }
                } elseif (str_contains($value, 'son arama')) {
                    $map['last_call'] ??= $column;
                } elseif (str_contains($value, 'teklif durumu')) {
                    $map['stage'] ??= $column;
                } elseif (str_contains($value, 'olumlu') || str_contains($value, 'olumsuz')) {
                    $map['outcome'] ??= $column;
                } elseif (str_starts_with($value, 'fiyat') || $value === 'toplam teklif') {
                    $map['price'] ??= $column;
                } elseif (str_starts_with($value, 'iletisim')) {
                    $map['contact'] ??= $column;
                } elseif (str_contains($value, 'internet') || str_contains($value, 'firma referansi') || str_contains($value, 'personel ismi')) {
                    $map['source'] ??= $column;
                } elseif (str_starts_with($value, 'aciklama') || str_contains($value, 'iptal sebebi')) {
                    $map['notes'][] = $column;
                }
            }

            return $map;
        }

        return [];
    }

    private function cell($sheet, int $column, int $row): mixed
    {
        return $sheet->getCell(Coordinate::stringFromColumnIndex($column).$row)->getValue();
    }

    private function normalizeHeader(string $value): string
    {
        $value = mb_strtolower(trim($value));

        return trim(preg_replace('/\s+/', ' ', Str::ascii($value, 'tr')));
    }

    private function normalize(string $value): string
    {
        $value = mb_strtolower(trim($value));

        return preg_replace('/[^a-z0-9]+/', '', Str::ascii($value, 'tr')) ?? '';
    }

    private function dateValue(mixed $value): ?string
    {
        try {
            if (is_numeric($value) && (float) $value > 20000 && (float) $value < 80000) {
                return ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
            }
            if ($value instanceof \DateTimeInterface) {
                return $value->format('Y-m-d');
            }
            $value = trim((string) $value);
            if ($value === '') {
                return null;
            }
            foreach (['d.m.Y', 'd/m/Y', 'd-m-Y', 'Y-m-d'] as $format) {
                $date = CarbonImmutable::createFromFormat('!'.$format, $value);
                if ($date && $date->format($format) === $value) {
                    return $date->toDateString();
                }
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }

    private function status(string $outcome, string $stage): string
    {
        $outcome = $this->normalizeHeader($outcome);
        $stage = $this->normalizeHeader($stage);
        if (str_contains($outcome, 'sozlesme yenileme') || str_contains($stage, 'sozlesme yenileme')) return 'sozlesme_yenileme';
        if (str_contains($outcome, 'olumlu')) return 'olumlu';
        if (str_contains($outcome, 'olumsuz')) return 'olumsuz';
        if (str_contains($outcome, 'iptal') || str_contains($outcome, 'ilgisiz')) return 'iptal';
        if (str_contains($outcome, 'degerlendirme') || str_contains($stage, 'degerlendirme') || str_contains($stage, 'gonderildi')) return 'bekleniyor';

        // Empty and nonstandard legacy states are retained as pending per the agreed import mapping.
        return 'bekleniyor';
    }

    private function isRenewal(string $raw): bool
    {
        return str_contains($this->normalizeHeader($raw), 'sozlesme yenileme');
    }

    private function source(string $raw): array
    {
        $normalized = $this->normalizeHeader($raw);
        if (str_contains($normalized, 'internet') || str_contains($normalized, 'google form') || str_contains($normalized, 'web sitesi')
            || str_contains($normalized, 'ekap')) {
            return ['web', $raw];
        }
        if (str_contains($normalized, 'mevcut firma') || str_contains($normalized, 'firma referansi') || str_contains($normalized, 'is birligi')
            || str_contains($normalized, 'mapeg') || str_contains($normalized, 'eximbank')
            || str_contains($normalized, 'tkyb')) {
            return ['business', $raw];
        }
        if (str_contains($normalized, 'mail') || str_contains($normalized, 'telefon') || str_contains($normalized, 'e-posta')) {
            return ['other', $raw];
        }
        if ($raw !== '' && (str_contains($normalized, 'bey') || str_contains($normalized, 'hanim') || isset($this->knownPersonNames[$this->normalize($raw)]))) {
            return ['person', $raw];
        }

        return ['other', $raw];
    }

    private function isExistingCustomer(string $raw): bool
    {
        return str_contains($this->normalizeHeader($raw), 'mevcut firma');
    }

    private function parseNetAmount(mixed $value): ?float
    {
        if ($value === null || trim((string) $value) === '') return null;
        if (is_numeric($value)) return round((float) $value, 2);
        $raw = trim((string) $value);
        $normalized = $this->normalizeHeader($raw);
        if (preg_match('/\$|€|\b(eur|usd|dolar|euro)\b/u', $normalized)) return null;
        if (preg_match('/\b(lokasyon|lokasyon|tesis|sefer|aylik|yillik|ay|yil)\b/u', $normalized)) return null;

        preg_match_all('/(?<![\pL\d])\d[\d.\s]*(?:,\d{1,2})?(?![\pL\d])/u', $raw, $matches);
        $numbers = array_values(array_filter(array_map('trim', $matches[0] ?? []), fn (string $number) => preg_match('/\d/', $number)));
        if (count($numbers) !== 1 || str_contains($raw, '/') || str_contains($raw, "\n")) return null;

        $number = preg_replace('/\s+/', '', $numbers[0]);
        if (str_contains($number, ',') && str_contains($number, '.')) {
            $number = str_replace('.', '', $number);
            $number = str_replace(',', '.', $number);
        } elseif (str_contains($number, ',')) {
            $decimalDigits = strlen(substr(strrchr($number, ','), 1));
            $number = $decimalDigits <= 2 ? str_replace(',', '.', $number) : str_replace(',', '', $number);
        } elseif (substr_count($number, '.') > 1) {
            $number = str_replace('.', '', $number);
        } elseif (preg_match('/\.\d{3}$/', $number)) {
            $number = str_replace('.', '', $number);
        }

        return is_numeric($number) ? round((float) $number, 2) : null;
    }

    private function extractContact(string $raw): array
    {
        preg_match('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/iu', $raw, $emailMatch);
        preg_match_all('/(?:\+?90[\s().-]*)?0?5\d{2}[\s().-]*\d{3}[\s.-]*\d{2}[\s.-]*\d{2}|(?:\+?90[\s().-]*)?5\d{2}[\s().-]*\d{3}[\s.-]*\d{2}[\s.-]*\d{2}/u', $raw, $phoneMatches);
        $phone = null;
        foreach ($phoneMatches[0] ?? [] as $candidate) {
            $digits = preg_replace('/\D/', '', $candidate);
            if (str_starts_with($digits, '90')) $digits = substr($digits, 2);
            if (strlen($digits) === 11 && str_starts_with($digits, '05')) $digits = substr($digits, 1);
            if (strlen($digits) === 10 && str_starts_with($digits, '5')) {
                $phone = sprintf('0%s %s %s %s', substr($digits, 0, 3), substr($digits, 3, 3), substr($digits, 6, 2), substr($digits, 8, 2));
                break;
            }
        }

        $email = isset($emailMatch[0]) ? mb_strtolower($emailMatch[0]) : null;

        return [$email, $phone];
    }

    private function buildNote(string $sheetName, string $tag, string $reference, string $sourceRaw, string $outcomeRaw, string $stageRaw, array $headers, $sheet, int $row, mixed $rawPrice): string
    {
        $lines = ['Excel sekmesi/satırı: '.$sheetName.' · '.$row, 'Portal etiketi: '.$tag];
        if ($reference !== '') $lines[] = 'Excel teklif no: '.$reference;
        $lines[] = 'Excel ulaşım kaynağı: '.$sourceRaw;
        $rawStatus = trim(implode(' / ', array_filter([trim($outcomeRaw), trim($stageRaw)])));
        if ($rawStatus !== '') $lines[] = 'Excel durum bilgisi: '.$rawStatus;
        if (isset($headers['last_call'])) {
            $lastCall = $this->dateValue($this->cell($sheet, $headers['last_call'], $row));
            if ($lastCall) $lines[] = 'Excel son arama tarihi: '.CarbonImmutable::parse($lastCall)->format('d.m.Y');
        }
        foreach ($headers['notes'] ?? [] as $column) {
            $text = trim((string) $this->cell($sheet, $column, $row));
            if ($text !== '') $lines[] = $text;
        }
        if ($rawPrice !== null && trim((string) $rawPrice) !== '' && $this->parseNetAmount($rawPrice) === null) {
            $lines[] = 'Excel fiyat bilgisi (ayrıştırılmadan korundu): '.trim((string) $rawPrice);
        }
        if (isset($headers['contact'])) {
            $contact = trim((string) $this->cell($sheet, $headers['contact'], $row));
            if ($contact !== '') $lines[] = 'Excel iletişim bilgisi: '.$contact;
        }

        return implode("\n", $lines);
    }

    private function existingFirmMatches(): array
    {
        $matches = [];
        foreach (Firm::query()->get(['id', 'data']) as $firm) {
            $name = trim((string) data_get($firm->data, 'name', ''));
            if ($name !== '') $matches[$this->normalize($name)][] = ['id' => $firm->id];
        }

        return $matches;
    }

    private function existingOfferMatches(array $prepared): array
    {
        if ($prepared === [] || ! Schema::hasTable('offers')) return [];
        $names = array_values(array_unique(array_column($prepared, 'customer_name')));
        $dates = array_column($prepared, 'inquiry_date');
        $firstDate = min($dates);
        $lastDate = max($dates);
        $existing = DB::table('offers')
            ->whereIn('customer_name', $names)
            ->whereBetween('inquiry_date', [$firstDate, $lastDate])
            ->get(['id', 'customer_name', 'inquiry_date', 'tags']);
        $existingKeys = [];
        foreach ($existing as $row) {
            $tags = is_array($row->tags) ? $row->tags : json_decode((string) $row->tags, true);
            foreach ((array) $tags as $tag) {
                $existingKeys[$this->offerSignature((string) $row->customer_name, (string) $row->inquiry_date, (string) $tag)][] = $row->id;
            }
        }

        $matches = [];
        foreach ($prepared as $offer) {
            foreach ($offer['tags'] as $tag) {
                $key = $this->offerSignature($offer['customer_name'], $offer['inquiry_date'], $tag);
                foreach ($existingKeys[$key] ?? [] as $id) {
                    $matches[] = [$tag, $offer['customer_name'], $offer['inquiry_date'], $id];
                }
            }
        }

        return $matches;
    }

    private function offerSignature(string $company, string $date, string $tag): string
    {
        return $this->normalize($company).'|'.$date.'|'.$this->normalize($tag);
    }
}

class OfferWorkbookReadFilter implements IReadFilter
{
    public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
    {
        return $row <= 2000 && Coordinate::columnIndexFromString($columnAddress) <= 25;
    }
}
