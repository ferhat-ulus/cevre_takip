<?php

namespace App\Services;

use Carbon\Carbon;
use App\Models\Config;

class ComplianceEngine
{
    public const MONTHS_TR = ["Ocak", "Şubat", "Mart", "Nisan", "Mayıs", "Haziran", "Temmuz", "Ağustos", "Eylül", "Ekim", "Kasım", "Aralık"];

    public const OBLIGATIONS = [
        // --- ŞİRKET BELGELERİ ---
        ['k' => 'kapasite', 'n' => 'Kapasite Raporu', 's' => 'Kapasite', 'g' => 'Şirket Belgeleri', 'kind' => 'periodic', 'p' => 720, 'red' => 60, 'amber' => 90],
        ['k' => 'police', 'n' => 'Atık Poliçesi (Sigorta)', 's' => 'Atık poliçe', 'g' => 'Şirket Belgeleri', 'kind' => 'periodic', 'p' => 365, 'red' => 30, 'amber' => 60],

        // --- İZİN VE KAPASİTE ---
        ['k' => 'izin', 'n' => 'Çevre İzin/Lisans', 's' => 'Çevre izin', 'g' => 'İzin ve kapasite', 'kind' => 'periodic', 'p' => 1825, 'red' => 60, 'amber' => 90, 'ms' => [['l' => 'İzin yenileme başvurusu', 'lead' => 180, 'red' => 30, 'amber' => 60]]],
        ['k' => 'ilUygunluk', 'n' => 'İl Uygunluk (başvuru / yenileme)', 's' => 'İl uygunluk', 'g' => 'İzin ve kapasite', 'kind' => 'linked_izin', 'lead' => 270, 'p' => null, 'red' => 60, 'amber' => 90, 'dlabel' => 'Uygunluk yazısı tarihi', 'snlabel' => 'Başvuru tarihi', 'tglabel' => 'Hedef / son başvuru tarihi', 'labels' => ['tarih' => 'Uygunluk alındı (tarih)', 'muaf' => 'Gerekmiyor / kapsam dışı'], 'ask' => 'il uygunluk gerekli mi? başvuru yapıldı mı?', 'help' => 'Yenileme son tarihi çevre izin bitişinden 270 gün önce hesaplanır. İzin bitişinden önceki son bir yılda alınan güncel uygunluk yazısı gecikmeyi kapatır.'],
        ['k' => 'syd', 'n' => 'Sanayide Yeşil Dönüşüm (SYD)', 's' => 'SYD', 'g' => 'İzin ve kapasite', 'kind' => 'periodic', 'p' => 1825, 'red' => 60, 'amber' => 90, 'dlabel' => 'Belge geçerlilik tarihi', 'help' => 'Belge geçerlilik tarihi çevre izin bitiş tarihi ile aynıdır (Excel\'de =O3 formülü). Sınıf (A-F) veya Kapsam Dışı seçilir.'],

        // --- HAVA ---
        ['k' => 'izneEsasEmisyonOlcum', 'n' => 'İzne Esas Emisyon Ölçümü', 's' => 'İzne esas ölçüm', 'g' => 'Hava', 'kind' => 'once', 'p' => null, 'red' => null, 'amber' => null],
        ['k' => 'emisyonRapor', 'n' => 'İzne Esas Emisyon Raporu', 's' => 'İzne esas rapor', 'g' => 'Hava', 'kind' => 'once', 'p' => null, 'red' => null, 'amber' => null],
        ['k' => 'emisyonOlcum', 'n' => 'Teyit Emisyon Ölçümü', 's' => 'Teyit ölçüm', 'g' => 'Hava', 'kind' => 'periodic', 'p' => 720, 'red' => 60, 'amber' => 90, 'dlabel' => 'Son teyit ölçümü tarihi', 'help' => 'Teyit ölçümü 720 günde bir yapılır. Henüz teyit ölçümü yoksa periyot izne esas emisyon ölçüm tarihinden başlatılır.'],
        ['k' => 'emisyonTeyitRaporu', 'n' => 'Teyit Emisyon Raporu', 's' => 'Teyit raporu', 'g' => 'Hava', 'kind' => 'periodic', 'p' => 720, 'red' => 60, 'amber' => 90, 'dlabel' => 'Son teyit raporu tarihi', 'help' => 'Teyit raporu 720 günde bir yenilenir. Henüz teyit raporu yoksa periyot izne esas emisyon raporu tarihinden başlatılır.'],

        // --- SU ---
        ['k' => 'atiksuIzleme', 'n' => 'Atıksu İç İzleme', 's' => 'İç izleme', 'g' => 'Su', 'kind' => 'periodic', 'p' => 30, 'red' => 10, 'amber' => 20, 'help' => 'Excel\'de ayrı uyarı sütunu yok; ölçüm periyodu = 30 gün. Uyarı sistem içinde 10/20 gün olarak hesaplanır.'],
        ['k' => 'atiksuGorus', 'n' => 'Atıksu Görüşü', 's' => 'Atıksu görüşü', 'g' => 'Su', 'kind' => 'periodic', 'p' => null, 'pBy' => ['KANALİZASYON İDARESİ' => 1825, 'OSB' => 1095], 'red' => 90, 'amber' => 120],

        // --- ATIK ---
        ['k' => 'aracLisans', 'n' => 'Araç Atık Taşıma Lisansı', 's' => 'Araç lisans', 'g' => 'Atık', 'kind' => 'periodic', 'p' => 1825, 'red' => 90, 'amber' => 180],
        ['k' => 'eayp', 'n' => 'EAYP (Atık Yönetim Planı)', 's' => 'EAYP', 'g' => 'Atık', 'kind' => 'periodic', 'p' => 1095, 'red' => 90, 'amber' => 120],
        ['k' => 'tayp', 'n' => 'Tıbbi Atık Yönetim Planı', 's' => 'Tıbbi atık YP', 'g' => 'Atık', 'kind' => 'periodic', 'p' => 365, 'red' => 90, 'amber' => 120],
        ['k' => 'sifirAtik', 'n' => 'Sıfır Atık Belgesi', 's' => 'Sıfır atık', 'g' => 'Atık', 'kind' => 'periodic', 'p' => 1825, 'red' => 90, 'amber' => 120],
        ['k' => 'madenAtik', 'n' => 'Maden Atık Yönetim Planı', 's' => 'Maden atık', 'g' => 'Atık', 'kind' => 'periodic', 'p' => 1825, 'red' => 90, 'amber' => 120],
        ['k' => 'kutleDenge', 'n' => 'Kütle Denge Bildirimi', 's' => 'Kütle denge', 'g' => 'Atık', 'kind' => 'monthly_lag', 'p' => 60, 'red' => 60, 'amber' => 90, 'dlabel' => 'Son bildirilen ay', 'dtype' => 'month', 'help' => 'Aylık bildirilir; her ayın bildirimi ay sonundan itibaren en geç 60 gün içinde yapılabilir.'],

        // --- BİLDİRİM VE SİSTEMLER ---
        ['k' => 'bekra', 'n' => 'BEKRA', 's' => 'BEKRA', 'g' => 'Bildirim ve sistemler', 'kind' => 'periodic', 'p' => 365, 'red' => 30, 'amber' => 60],
        ['k' => 'ekomvet', 'n' => 'EKOMVET', 's' => 'EKOMVET', 'g' => 'Bildirim ve sistemler', 'kind' => 'periodic', 'p' => 180, 'red' => 60, 'amber' => 90, 'dlabel' => 'Son test/kayıt tarihi', 'help' => 'Tesis için 6 ay veya 1 yıl takip periyodu seçilebilir.'],
        ['k' => 'kirlenmisSaha', 'n' => 'Kirlenmiş Sahalar Bildirimi', 's' => 'Kirlenmiş saha bildirimi', 'g' => 'Bildirim ve sistemler', 'kind' => 'once', 'p' => null, 'red' => null, 'amber' => null, 'help' => 'Yapıldı/yapılmadı bilgisi tutulur; periyodik hatırlatma oluşturulmaz.'],
        ['k' => 'kstk', 'n' => 'KSTK', 's' => 'KSTK', 'g' => 'Bildirim ve sistemler', 'kind' => 'annual_fixed', 'fm' => 4, 'fd' => 30, 'p' => null, 'red' => null, 'amber' => null, 'dlabel' => 'Son beyan tarihi', 'help' => 'Her yıl 30 Nisan\'a kadar beyan edilir.'],
        ['k' => 'gekap', 'n' => 'GEKAP Beyanı', 's' => 'GEKAP', 'g' => 'Bildirim ve sistemler', 'kind' => 'periodic', 'p' => 90, 'red' => 30, 'amber' => 60],
        ['k' => 'moyden', 'n' => 'MOYDEN', 's' => 'MOYDEN', 'g' => 'Bildirim ve sistemler', 'kind' => 'periodic', 'p' => 1825, 'red' => 90, 'amber' => 120],

        // --- YÖNETİM SİSTEMİ ---
        ['k' => 'icTetkik', 'n' => 'İç Tetkik', 's' => 'İç tetkik', 'g' => 'Yönetim sistemi', 'kind' => 'periodic', 'p' => 365, 'red' => 30, 'amber' => 60],
        ['k' => 'egitim', 'n' => 'Eğitim', 's' => 'Eğitim', 'g' => 'Yönetim sistemi', 'kind' => 'periodic', 'p' => 365, 'red' => 30, 'amber' => 60],
    ];

    public const RANK = ["missing" => 0, "overdue" => 1, "crit" => 2, "soon" => 3, "noperiod" => 4, "not_done" => 5, "ok" => 6, "done" => 6, "muaf" => 7];
    public const STATE_L = ["overdue" => "Gecikmiş", "crit" => "Kritik", "soon" => "Yaklaşan", "ok" => "Güncel", "done" => "Yapıldı", "not_done" => "Yapılmadı", "missing" => "Veri Yok", "noperiod" => "Periyot Yok", "muaf" => "Kapsam Dışı"];
    public const DEFAULT_CFG = ['surecDays' => 90, 'staleDays' => 30, 'reviewDays' => 30, 'viewAll' => false, 'ob' => []];

    public static function getAll(): array
    {
        $request = request();
        $cacheKey = self::class . '.obligations';
        if ($request->attributes->has($cacheKey)) {
            return $request->attributes->get($cacheKey);
        }

        $customObligationsRow = Config::find('custom_obligations');
        $customList = $customObligationsRow ? $customObligationsRow->v : [];
        
        if (!is_array($customList)) {
            $customList = [];
        }

        $obligations = array_merge(self::OBLIGATIONS, $customList);
        $request->attributes->set($cacheKey, $obligations);

        return $obligations;
    }

    public static function clearObligationsCache(): void
    {
        request()->attributes->remove(self::class . '.obligations');
    }

    public static function keys(): array
    {
        return array_column(self::getAll(), 'k');
    }

    public static function obl(string $k): ?array
    {
        foreach (self::getAll() as $o) {
            if ($o['k'] === $k) return $o;
        }
        return null;
    }

    public static function isLegacyMissingValue(?string $value): bool
    {
        return is_string($value)
            && preg_match('/(?:^| )SUREC(?:TE|INDE)?$/D', self::normalizeLegacyValue($value)) === 1;
    }

    public static function isLegacyItemStatus(array $item): bool
    {
        $status = $item['s'] ?? null;
        $value = $item['v'] ?? null;

        return self::isLegacyMissingValue(is_string($status) ? $status : null)
            || ($status === 'secim' && self::isLegacyMissingValue(is_string($value) ? $value : null));
    }

    public static function canVerifyWastewaterAnnually(array $firm): bool
    {
        $institution = mb_strtoupper(trim($firm['profile']['atiksuKurum'] ?? ''), 'UTF-8');

        return in_array($institution, ['KANALİZASYON İDARESİ', 'ALICI ORTAM', 'VİDANJÖR'], true)
            && !self::isEngagementClosed($firm)
            && ($firm['items']['atiksuGorus']['s'] ?? null) === 'tarih'
            && self::pdate($firm['items']['atiksuGorus']['d'] ?? null) !== null;
    }

    public static function wastewaterVerification(array $firm, Carbon $today): ?array
    {
        $record = $firm['wastewaterVerification'] ?? [];
        if (!self::canVerifyWastewaterAnnually($firm) || empty($record['enabled'])) {
            return null;
        }

        $confirmed = ($record['documentDate'] ?? null) === $firm['items']['atiksuGorus']['d']
            ? self::pdate($record['confirmedAt'] ?? null)
            : null;
        $due = $confirmed?->copy()->addMonthsNoOverflow(12);
        $reminder = $confirmed?->copy()->addMonthsNoOverflow(11);

        return [
            'confirmedAt' => $confirmed?->toDateString(),
            'confirmedBy' => $confirmed ? ($record['confirmedBy'] ?? null) : null,
            'due' => $due?->toDateString(),
            'remind' => !$reminder || $today->gte($reminder),
            'label' => !$due ? 'İlk doğrulama bekleniyor' : ($today->gte($due)
                ? 'Yıllık doğrulama bekleniyor'
                : ($today->gte($reminder) ? 'Yıllık doğrulama yaklaşıyor' : 'Yıllık doğrulama güncel')),
        ];
    }

    public static function pdate(?string $s): ?Carbon
    {
        if (is_string($s)) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) {
                try { return Carbon::createFromFormat('Y-m-d', $s)->startOfDay(); } catch (\Exception $e) { return null; }
            }
            if (preg_match('/^\d{4}-\d{2}$/', $s)) {
                try { return Carbon::createFromFormat('Y-m', $s)->startOfDay(); } catch (\Exception $e) { return null; }
            }
        }
        return null;
    }

    public static function rule(array $cfg, string $k): array
    {
        $d = self::obl($k);
        $o = $cfg['ob'][$k] ?? [];
        $out = [];
        foreach (['p', 'red', 'amber', 'fm', 'fd', 'lead'] as $x) {
            $out[$x] = $d[$x] ?? null;
            if (isset($o[$x])) $out[$x] = $o[$x];
        }
        
        $out['pBy'] = $o['pBy'] ?? $d['pBy'] ?? null;
        $out['ms'] = $o['ms'] ?? $d['ms'] ?? null;
        
        return $out;
    }

    private static function st(?int $red, ?int $amber, $days): string
    {
        $red = $red ?? 30;
        $amber = $amber ?? 60;
        return $days < 0 ? 'overdue' : ($days <= $red ? 'crit' : ($days <= $amber ? 'soon' : 'ok'));
    }

    private static function base(string $k, array $it): array
    {
        return ['k' => $k, 'state' => 'missing', 'days' => null, 'due' => null, 'label' => '', 'flags' => [], 'tasks' => [], 'expiry' => null,
                'kind' => null, 'openDays' => null, 'lastUpdate' => $it['u'] ?? null, 'lastUpdateBy' => $it['ub'] ?? null];
    }

    public static function evaluate(array $firm, string $k, Carbon $today, array $cfg): array
    {
        $d = self::obl($k);
        $it = $firm['items'][$k] ?? [];
        $r = self::rule($cfg, $k);
        $out = self::base($k, $it);
        $s = $it['s'] ?? null;

        if ($k === 'kirlenmisSaha') {
            return match ($s) {
                'done' => array_replace($out, ['state' => 'done', 'label' => 'Kirlenmiş sahalar bildirimi yapıldı']),
                'not_done' => array_replace($out, ['state' => 'not_done', 'label' => 'Kirlenmiş sahalar bildirimi yapılmadı']),
                default => array_replace($out, ['label' => 'Bildirim durumu seçilmedi']),
            };
        }

        // GFB bilgileri Excel'deki mevcut izin kaydından ayrı tutulur.
        // Eski ve Excel'den gelen kayıtlar, tür seçilmediğinde mevcut izin hesabını kullanır.
        if ($k === 'izin' && ($firm['profile']['izinBelgeTuru'] ?? 'izin') === 'gfb') {
            $gfbDate = self::pdate($firm['profile']['gfbTarihi'] ?? null);
            if (!$gfbDate) {
                return array_replace($out, ['label' => 'Geçici Faaliyet Belgesi tarihi girilmemiş']);
            }

            $due = $gfbDate->copy()->addDays(180);
            $expiry = $gfbDate->copy()->addYear();
            $days = (int) $today->diffInDays($due, false);
            $state = self::st(30, 60, $days);
            $label = 'GFB sonrası Çevre İzin/Lisans başvuru son günü';
            return array_merge($out, [
                'due' => $due->toDateString(),
                'days' => $days,
                'state' => $state,
                'label' => $label,
                'expiry' => $expiry->toDateString(),
                'tasks' => [['l' => $label, 'due' => $due->toDateString(), 'days' => $days, 'state' => $state]],
            ]);
        }
        
        if (self::isLegacyItemStatus($it)) { $s = null; }
        if ($s === 'muaf') { $out['state'] = 'muaf'; return $out; }
        if ($k === 'atiksuGorus' && ($verification = self::wastewaterVerification($firm, $today))) {
            return array_replace($out, ['state' => 'ok', 'label' => $verification['label']]);
        }

        $kind = $d['kind'];
        if ($kind === 'linked_izin') { return self::evalLinkedIzin($firm, $d, $it, $out, $today, $cfg); }
        $baselineSources = [
            'emisyonOlcum' => 'izneEsasEmisyonOlcum',
            'emisyonTeyitRaporu' => 'emisyonRapor',
        ];
        $usesBaselineDate = false;
        if (isset($baselineSources[$k]) && $s !== 'tarih') {
            $baseline = $firm['items'][$baselineSources[$k]] ?? [];
            if (($baseline['s'] ?? null) === 'tarih') {
                $it = $baseline;
                $s = 'tarih';
                $usesBaselineDate = true;
            }
        }
        if ($s !== 'tarih') { return $out; }

        $last = self::pdate($it['d'] ?? null);
        if (!$last) { $out['flags'][] = "Tarih okunamadı"; return $out; }
        if (isset($baselineSources[$k])) {
            $out['basisDate'] = $last->toDateString();
            $out['basisSource'] = $usesBaselineDate ? $baselineSources[$k] : $k;
        }
        if ($last->greaterThan($today)) { $out['flags'][] = "Son yapılan tarih gelecekte"; }

        if ($kind === 'once') {
            $out['state'] = 'ok'; $out['label'] = 'Başvuru yapıldı'; return $out;
        }

        if ($kind === 'annual_fixed') {
            $fm = $r['fm'] ?? 4; $fd = $r['fd'] ?? 30;
            $dl = Carbon::create($today->year, $fm, 1)->endOfMonth();
            if ($last->year === $today->year) {
                $nxt = Carbon::create($today->year + 1, $fm, $fd);
                if ($last->greaterThan($dl)) { $out['flags'][] = "Beyan {$fd} ".self::MONTHS_TR[$fm-1]." süresinden sonra yapılmış"; }
            } else {
                $nxt = Carbon::create($today->year, $fm, $fd);
            }
            $days = (int) $today->diffInDays($nxt, false); 
            $out = array_merge($out, ['due' => $nxt->toDateString(), 'days' => $days, 'state' => self::st($r['red'], $r['amber'], $days), 'label' => "Yıllık beyan son günü ({$fd} ".self::MONTHS_TR[$fm-1].")"]);
            $out['tasks'] = [['l' => $out['label'], 'due' => $out['due'], 'days' => $days, 'state' => $out['state']]];
            return $out;
        }

        if ($kind === 'monthly_lag') {
            $lag = $r['p'] ?? 60;
            $ny = $last->month === 12 ? $last->year + 1 : $last->year;
            $nm = $last->month === 12 ? 1 : $last->month + 1;
            
            $due = Carbon::create($ny, $nm, 1)->endOfMonth()->addDays($lag)->startOfDay();
            $days = (int) $today->diffInDays($due, false); 
            
            $late = 0;
            $checkDate = $due->copy();
            while ($checkDate->lessThan($today) && $late < 120) {
                $late++;
                $checkDate->addMonth()->endOfMonth()->addDays($lag);
            }
            $label = self::MONTHS_TR[$nm-1]." {$ny} dönemi bildirimi";
            $out = array_merge($out, ['due' => $due->toDateString(), 'days' => $days, 'state' => self::st($r['red'], $r['amber'], $days), 'label' => $label]);
            if ($late >= 1) $out['flags'][] = "{$late} aylık bildirim gecikmiş";
            $out['tasks'] = [['l' => $label, 'due' => $out['due'], 'days' => $days, 'state' => $out['state']]];
            return $out;
        }

        $p = null;
        if ($k === 'ekomvet') {
            $p = ($firm['profile']['ekomvetPeriyot'] ?? '6_ay') === '1_yil' ? 365 : 180;
        } elseif (!empty($r['pBy'])) {
            $p = $r['pBy'][$firm['profile']['atiksuKurum'] ?? ''] ?? null;
        } else {
            $p = $r['p'];
        }
        
        if (!$p) {
            $out['state'] = 'noperiod';
            $out['label'] = $k === 'atiksuGorus' ? 'Atıksu kurumu/periyodu belirsiz' : 'Periyot tanımlı değil';
            return $out;
        }
        
        $defs = [];
        if (!empty($r['ms'])) {
            foreach ($r['ms'] as $m) {
                $defs[] = ['l' => $m['l'], 'due' => $last->copy()->addDays($p - $m['lead']), 'red' => $m['red'], 'amber' => $m['amber']];
            }
        } else {
            $defs[] = ['l' => $d['n'], 'due' => $last->copy()->addDays($p), 'red' => $r['red'], 'amber' => $r['amber']];
        }

        $tasks = [];
        foreach ($defs as $t) {
            $days = (int) $today->diffInDays($t['due'], false); 
            $tasks[] = ['l' => $t['l'], 'due' => $t['due']->toDateString(), 'days' => $days, 'state' => self::st($t['red'], $t['amber'], $days)];
        }
        
        usort($tasks, fn($a, $b) => [self::RANK[$a['state']], $a['days']] <=> [self::RANK[$b['state']], $b['days']]);
        $w = $tasks[0];
        $out = array_merge($out, ['state' => $w['state'], 'days' => $w['days'], 'due' => $w['due'], 'label' => $w['l'], 'tasks' => $tasks]);
        
        if (!empty($r['ms']) || isset($baselineSources[$k])) $out['expiry'] = $last->copy()->addDays($p)->toDateString();
        return $out;
    }

    private static function evalLinkedIzin(array $firm, array $d, array $it, array $out, Carbon $today, array $cfg): array
    {
        $iz = $firm['items']['izin'] ?? [];
        $permitScope = trim((string) ($firm['profile']['izinKonusu'] ?? ''));
        $waiverDate = ($iz['s'] ?? null) === 'muaf' ? self::pdate($iz['d'] ?? null) : null;
        if ($permitScope === 'KAPSAMDIŞI' && $waiverDate) {
            return array_replace($out, [
                'state' => 'muaf',
                'letterDate' => $waiverDate->toDateString(),
                'label' => 'Çevre izin kapsam dışı; İl Uygunluk takibi uygulanmaz',
                'tasks' => [],
            ]);
        }
        $izd = ($iz['s'] ?? null) === 'tarih' ? self::pdate($iz['d'] ?? null) : null;
        
        if ($izd) {
            $p = self::rule($cfg, 'izin')['p'] ?? 1825;
            $r = self::rule($cfg, 'ilUygunluk');
            $lead = $r['lead'] ?? $d['lead'] ?? 270;
            $expiry = $izd->copy()->addDays($p);
            $due = $expiry->copy()->subYearNoOverflow()->startOfDay();
            $letterDate = ($it['s'] ?? null) === 'tarih' ? self::pdate($it['d'] ?? null) : null;

            if ($letterDate && $letterDate->lessThanOrEqualTo($today) && $letterDate->greaterThanOrEqualTo($due)) {
                $label = 'İzin bitişinden önceki son bir yılda güncel İl Uygunluk yazısı alındı';

                return array_merge($out, [
                    'state' => 'ok',
                    'label' => $label,
                    'expiry' => $expiry->toDateString(),
                    'letterDate' => $letterDate->toDateString(),
                    'tasks' => [],
                ]);
            }

            $due = $expiry->copy()->subDays($lead);
            $days = (int) $today->diffInDays($due, false); 
            $label = "İl uygunluk yenileme başvurusu (izin bitişinden {$lead} gün önce)";
            $out = array_merge($out, ['due' => $due->toDateString(), 'days' => $days, 'state' => self::st($r['red'], $r['amber'], $days), 'label' => $label, 'expiry' => $expiry->toDateString()]);
            $out['tasks'] = [['l' => $label, 'due' => $out['due'], 'days' => $days, 'state' => $out['state']]];
            return $out;
        }
        if (($it['s'] ?? null) === 'tarih') {
            $out['state'] = 'noperiod';
            $out['label'] = 'Çevre izin tarihine bağlı; izin tarihi girilmemiş';
        }
        return $out;
    }

    public static function evaluateFirm(array $firm, Carbon $today, array $cfg): array
    {
        $ev = [];
        foreach (self::keys() as $k) {
            $ev[$k] = self::evaluate($firm, $k, $today, $cfg);
        }
        return $ev;
    }

    public static function issuesOf(array $firm, array $ev, Carbon $today, array $cfg): array
    {
        $out = [];
        $items = $firm['items'] ?? [];
        $p = $firm['profile'] ?? [];

        foreach (self::keys() as $k) {
            $e = $ev[$k]; $n = self::obl($k)['n']; $it = $items[$k] ?? [];
            if (self::isLegacyItemStatus($it)) $it['s'] = null;

            if ($e['state'] === 'missing') {
                if ($k === 'kirlenmisSaha') continue;
                if (empty($it['s'])) {
                    $ask = $k === 'kstk' ? 'kapsamda mı? Nisan beyanı yapıldı mı?' : (self::obl($k)['ask'] ?? 'kapsam dışı mı, tarih mi?');
                    $out[] = ['k' => $k, 't' => "{$n}: durum girilmemiş ({$ask})"];
                } else {
                    $out[] = ['k' => $k, 't' => "{$n}: ".(($e['flags'][0] ?? null) ?: 'tarih eksik')];
                }
            } elseif ($e['state'] === 'noperiod') {
                $out[] = ['k' => $k, 't' => "{$n}: {$e['label']}; son tarih hesaplanamıyor"];
            }

            if (($it['s'] ?? null) === 'tarih' && in_array('Son yapılan tarih gelecekte', $e['flags'])) {
                $out[] = ['k' => $k, 't' => "{$n}: son yapılan tarih gelecekte, yazım hatası olabilir"];
            }
        }

        foreach ([
            ['izneEsasEmisyonOlcum', 'emisyonRapor', 'İzne esas emisyon raporu tarihi, ölçüm tarihinden eski'],
            ['emisyonOlcum', 'emisyonTeyitRaporu', 'Teyit emisyon raporu tarihi, ölçüm tarihinden eski'],
        ] as [$measurementKey, $reportKey, $message]) {
            $measurement = $items[$measurementKey] ?? [];
            $report = $items[$reportKey] ?? [];
            $measurementDate = self::pdate($measurement['d'] ?? null);
            $reportDate = self::pdate($report['d'] ?? null);

            if (($measurement['s'] ?? null) === 'tarih' && ($report['s'] ?? null) === 'tarih' && $measurementDate && $reportDate && $reportDate->lessThan($measurementDate)) {
                $out[] = ['k' => $reportKey, 't' => $message];
            }
        }

        if (empty($p['atiksuTipi'])) $out[] = ['k' => '_p', 't' => 'Atıksu tipi girilmemiş'];
        if (empty($p['atiksuKurum'])) $out[] = ['k' => '_p', 't' => 'Atıksu görüş kurumu girilmemiş'];
        $cedKarari = $p['cedKarari'] ?? null;
        if (self::isLegacyMissingValue($cedKarari)) $cedKarari = null;
        if (empty($cedKarari)) {
            $out[] = ['k' => '_p', 't' => 'ÇED kararı girilmemiş'];
        } elseif (empty($p['cedTarihi'])) {
            $out[] = ['k' => '_p', 't' => 'ÇED görüş tarihi girilmemiş'];
        }

        $ik = $p['izinKonusu'] ?? '';
        if (!in_array($ik, ['İZİN EK-1', 'İZİN EK-2', 'KAPSAMDIŞI'], true)) {
            $out[] = ['k' => '_p', 't' => 'Çevre izin konusu girilmemiş'];
        }
        $iz = $items['izin']['s'] ?? null;
        
        if ($ik && strpos($ik, 'İZİN') !== false && strpos($ik, 'KAPSAMDIŞI') === false && $iz === 'muaf') {
            $out[] = ['k' => 'izin', 't' => "İzin konusu “{$ik}” ama izin durumu kapsam dışı; hangisi doğru?"];
        }
        if (strpos($ik, 'KAPSAMDIŞI') !== false && $iz === 'tarih') {
            $out[] = ['k' => 'izin', 't' => "İzin konusu “{$ik}” ama izin tarihi girilmiş"];
        }
        if (strpos($ik, 'KAPSAMDIŞI') !== false && !$iz) {
            $out[] = ['k' => 'izin', 't' => 'İzin konusu kapsam dışı, izin durumu boş'];
        }
        if (empty($firm['consultant'])) $out[] = ['k' => '_p', 't' => 'Danışman atanmamış'];
        
        return $out;
    }

    public static function isEngagementClosed(array $firm): bool
    {
        return in_array($firm['status'] ?? 'aktif', ['sonlandi', 'arsiv'], true);
    }

    private static function normalizeLegacyValue(string $value): string
    {
        $value = str_replace(['Ü', 'ü', 'Ç', 'ç'], ['U', 'u', 'C', 'c'], trim($value));

        return trim(preg_replace('/[^A-Z0-9]+/', ' ', str_replace('İ', 'I', mb_strtoupper($value, 'UTF-8'))));
    }

    public static function taskList(array $firms, array $evs, bool $includeInactive = false): array
    {
        $rows = [];
        foreach ($firms as $f) {
            if (self::isEngagementClosed($f) || (($f['status'] ?? null) === 'askida' && !$includeInactive)) continue;
            foreach (self::keys() as $k) {
                $e = $evs[$f['id']][$k];
                if (in_array($e['state'], ['ok', 'muaf', 'done', 'not_done'])) continue;
                $rows[] = [$f, $k, $e];
            }
        }
        
        usort($rows, function($a, $b) {
            $rankA = self::RANK[$a[2]['state']]; $rankB = self::RANK[$b[2]['state']];
            if ($rankA !== $rankB) return $rankA <=> $rankB;
            $daysA = $a[2]['days'] ?? 10**9; $daysB = $b[2]['days'] ?? 10**9;
            if ($daysA !== $daysB) return $daysA <=> $daysB;
            return strcmp($a[0]['name'], $b[0]['name']);
        });
        
        return $rows;
    }
}
