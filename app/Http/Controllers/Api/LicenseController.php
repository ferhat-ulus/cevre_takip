<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Firm;
use App\Models\Config;
use App\Models\User;
use App\Services\ComplianceEngine;
use Carbon\Carbon;
use Inertia\Inertia;

class LicenseController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $today = Carbon::today();
        
        $cfgRow = Config::find('main');
        $cfg = array_merge(ComplianceEngine::DEFAULT_CFG, $cfgRow ? $cfgRow->v : []);

        $consultants = [];
        if ($user->role === 'admin') {
            $consultants = User::activeModuleConsultants('environment')->orderBy('name')->get(['id', 'name', 'username']);
        }

        // PERFORMANS: Veritabanı seviyesinde filtreleme
        $query = Firm::query()->with('consultant:id,name')->visibleTo($user);
        $firmsRaw = $query->get();
        $permitLabels = collect(config('environment_permit_catalog.permits', []))->pluck('label', 'key');
        $licenseLabels = collect(config('environment_permit_catalog.licenses', []))->pluck('label', 'key');

        $data = [];

        foreach ($firmsRaw as $firm) {
            $firmData = $firm->data;
            $firmData['consultant'] = $firm->consultantName();
            if (ComplianceEngine::isEngagementClosed($firmData)) {
                continue;
            }
            $firmData['id'] = $firm->id;
            
            $ev = ComplianceEngine::evaluateFirm($firmData, $today, $cfg);
            
            $izin = $ev['izin'] ?? [];
            $ilUygunluk = $ev['ilUygunluk'] ?? [];
            $profile = $firmData['profile'] ?? [];
            $permitItem = $firmData['items']['izin'] ?? [];
            $permitScopeGroup = match ($profile['izinKonusu'] ?? null) {
                'İZİN EK-1' => 'ek1',
                'İZİN EK-2' => 'ek2',
                'KAPSAMDIŞI' => 'outside',
                default => null,
            };
            // Kapsam grubu (Ek-1/Ek-2/Kapsam dışı) profil seçiminden gelir.
            // Belge varlığı ise durum etiketinden bağımsız olarak girilmiş tarihle belirlenir;
            // böylece Ek-2 kapsamındaki fakat izin durumu "muaf/kapsam dışı" olan tesis
            // Ek-2 sayacında kalır ve tarihi varsa belge var sayılır.
            $isGfb = ($profile['izinBelgeTuru'] ?? 'izin') === 'gfb';
            $permitDocumentDate = $isGfb
                ? ($profile['gfbTarihi'] ?? null)
                : ($permitItem['d'] ?? null);
            $topicLabels = static fn (array $keys, $labels): array => array_values(array_map(
                static fn ($key) => $labels->get($key, $key),
                array_filter($keys, 'is_string'),
            ));

            $states = [$izin['state'] ?? 'ok', $ilUygunluk['state'] ?? 'ok'];
            $worstState = 'ok';
            $ranks = ComplianceEngine::RANK;
            
            foreach ($states as $s) {
                if (isset($ranks[$s]) && $ranks[$s] < $ranks[$worstState]) {
                    $worstState = $s;
                }
            }

            $data[] = [
                'id' => $firm->id,
                'name' => $firmData['name'] ?? 'İsimsiz Tesis',
                'consultant' => $firm->consultantName(),
                'consultant_user_id' => $firm->consultant_user_id,
                'sector' => $firmData['sector'] ?? '-',
                'note' => $firmData['note'] ?? '',
                'permitScope' => $profile['izinKonusu'] ?? '',
                'permitScopeGroup' => $permitScopeGroup,
                'hasPermitDocument' => filled($permitDocumentDate),
                'permitDocumentDate' => $permitDocumentDate,
                'permitDocumentType' => $isGfb ? 'gfb' : 'permit',
                'permitStatusGroup' => ($izin['state'] ?? null) === 'muaf' ? 'outside' : 'not-outside',
                'permitTopics' => $topicLabels(is_array($profile['permitTopicKeys'] ?? null) ? $profile['permitTopicKeys'] : [], $permitLabels),
                'licenseTopics' => $topicLabels(is_array($profile['licenseTopicKeys'] ?? null) ? $profile['licenseTopicKeys'] : [], $licenseLabels),
                'izin' => $izin,
                'ilUygunluk' => $ilUygunluk,
                'overallState' => $worstState
            ];
        }

        usort($data, fn($a, $b) => strcasecmp($a['name'], $b['name']));

        return Inertia::render('IzinLisans', [
            'firms' => $data,
            'consultants' => $consultants,
            'isAdmin' => $user->role === 'admin'
        ]);
    }

}
