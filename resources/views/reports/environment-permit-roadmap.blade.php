<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 26px 30px; }
        body { font-family: DejaVu Sans, sans-serif; color: #172033; font-size: 10px; line-height: 1.45; }
        h1 { margin: 0 0 4px; font-size: 19px; color: #111827; }
        h2 { font-size: 13px; margin: 18px 0 8px; border-bottom: 1px solid #cbd5e1; padding-bottom: 5px; }
        h3 { margin: 0 0 4px; font-size: 11px; }
        .muted { color: #64748b; }
        .meta { margin-top: 14px; border-collapse: collapse; width: 100%; }
        .meta td { width: 50%; padding: 5px 8px; border: 1px solid #dbe2ea; vertical-align: top; }
        .label { font-size: 8px; color: #64748b; text-transform: uppercase; }
        .step { border: 1px solid #dbe2ea; border-radius: 6px; padding: 9px 10px; margin: 7px 0; page-break-inside: avoid; }
        .step table { width: 100%; border-collapse: collapse; margin-top: 5px; }
        .step td { padding: 3px 5px 3px 0; vertical-align: top; }
        .event { border-left: 2px solid #6366f1; padding: 3px 0 3px 8px; margin: 5px 0; }
        .footer { margin-top: 22px; border-top: 1px solid #cbd5e1; padding-top: 6px; font-size: 8px; color: #64748b; }
    </style>
</head>
<body>
    <h1>Çevre İzin ve Lisans Yol Haritası</h1>
    <div class="muted">{{ $process['facility_name'] }} · {{ $process['process_type_label'] }} · {{ $process['status_label'] }}</div>
    <table class="meta">
        <tr><td><div class="label">Adres</div>{{ $process['facility_address'] ?: '—' }}</td><td><div class="label">Ek kapsamı / konusu</div>{{ ['ek1' => 'Ek-1', 'ek2' => 'Ek-2', 'outside' => 'Kapsam dışı', 'undetermined' => 'Belirlenecek'][$process['answers']['scope'] ?? 'undetermined'] }} {{ $process['answers']['scope_item'] ?? '' }}</td></tr>
        <tr><td><div class="label">Yetkili</div>{{ $process['contact_name'] ?: '—' }} · {{ $process['contact_phone'] ?: '—' }} · {{ $process['contact_email'] ?: '—' }}</td><td><div class="label">Sorumlu</div>{{ $process['assignee'] ?: '—' }}</td></tr>
        <tr><td><div class="label">İzin belgesi bitişi</div>{{ $process['permit_expires_at'] ?: '—' }}</td><td><div class="label">GFB / Uygunluk yazısı</div>GFB: {{ $process['gfb_issued_at'] ?: '—' }} · Uygunluk: {{ $process['suitability_issued_at'] ?: '—' }}</td></tr>
    </table>
    <h2>Süreç adımları</h2>
    @foreach ($process['steps'] as $step)
        <div class="step">
            <h3>{{ $loop->iteration }}. {{ $step['title'] }}</h3>
            <div>{{ $step['description'] }}</div>
            <table><tr><td><b>Durum:</b> {{ ['not_started' => 'Başlanmadı', 'preparing' => 'Hazırlanıyor', 'submitted' => 'Başvuru yapıldı', 'under_review' => 'Kurum değerlendirmesinde', 'deficiency' => 'Eksiklik bildirildi', 'completed' => 'Tamamlandı'][$step['status']] ?? $step['status'] }}</td><td><b>Son tarih:</b> {{ $step['due_at'] ?: '—' }}</td><td><b>Sorumlu:</b> {{ $step['assignee'] ?: $process['assignee'] ?: '—' }}</td></tr></table>
            @if ($step['completed_at'])<div><b>Tamamlanma:</b> {{ $step['completed_at'] }}</div>@endif
            @if ($step['note'])<div><b>Not:</b> {{ $step['note'] }}</div>@endif
            @if (count($step['documents']))<div><b>Ekli belgeler:</b> {{ implode(', ', array_column($step['documents'], 'name')) }}</div>@endif
        </div>
    @endforeach
    <h2>İşlem geçmişi</h2>
    @forelse ($process['events'] as $event)
        <div class="event"><b>{{ $event['description'] }}</b><br><span class="muted">{{ $event['user'] }} · {{ $event['created_at'] }}</span></div>
    @empty
        <div class="muted">Henüz işlem kaydı yok.</div>
    @endforelse
    <div class="footer">Rapor oluşturulma zamanı: {{ $generatedAt }}. Son tarihler takvim günü esas alınarak takip edilir. Mevzuat değişiklikleri ve tesis özelindeki şartlar ayrıca kontrol edilmelidir.</div>
</body>
</html>
