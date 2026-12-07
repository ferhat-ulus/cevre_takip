<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 28px 34px; }
        body { font-family: DejaVu Sans, sans-serif; color: #172033; font-size: 10px; }
        h1 { font-size: 19px; margin: 0 0 5px; }
        h2 { font-size: 13px; margin: 18px 0 7px; border-bottom: 1px solid #cbd5e1; padding-bottom: 5px; }
        .muted { color: #64748b; }
        .facility { page-break-after: always; }
        .facility:last-child { page-break-after: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #cbd5e1; text-align: left; padding: 6px; vertical-align: top; }
        th { background: #eef2f7; }
        .label { width: 38%; font-weight: bold; }
        .note { white-space: pre-wrap; }
    </style>
</head>
<body>
@forelse($facilities as $facility)
    <section class="facility">
        <h1>TMGD Takip Raporu</h1>
        <div class="muted">Rapor dönemi: {{ $year }} · Oluşturulma: {{ $generatedAt->format('d.m.Y H:i') }}</div>
        <h2>{{ $facility['name'] }}</h2>
        <div><strong>Danışman:</strong> {{ $facility['consultant'] ?: 'Atanmamış' }}</div>
        @if($facility['address']) <div><strong>Adres:</strong> {{ $facility['address'] }}</div> @endif
        <div><strong>Sözleşme tarihi:</strong> {{ $facility['contract_date'] ?: '—' }} · <strong>Çalışma dönemi:</strong> {{ $facility['started_at'] ?: '—' }} – {{ $facility['ended_at'] ?: 'Devam ediyor' }}</div>
        <h2>Yükümlülükler</h2>
        <table><thead><tr><th class="label">Kontrol konusu</th><th>Durum / tarih</th><th>Not</th></tr></thead><tbody>
        @foreach($facility['obligations'] as $item)
            <tr><td class="label">{{ $item['label'] }}</td><td>{{ $item['state'] }}@if($item['date'] !== '—')<br>{{ $item['date'] }}@endif</td><td class="note">{{ $item['note'] }}</td></tr>
        @endforeach
        </tbody></table>
        <h2>Eğitim kayıtları</h2>
        @if(count($facility['trainings']))
            <table><thead><tr><th>Eğitim</th><th>Verildiği tarih</th><th>Yenileme tarihi</th><th>Durum</th><th>Not</th></tr></thead><tbody>
            @foreach($facility['trainings'] as $training)
                <tr><td>{{ $training['label'] }}</td><td>{{ $training['trained_at'] ? \Carbon\CarbonImmutable::parse($training['trained_at'])->format('d.m.Y') : '—' }}</td><td>{{ $training['due_date'] ? \Carbon\CarbonImmutable::parse($training['due_date'])->format('d.m.Y') : '—' }}</td><td>{{ ['overdue' => 'Süresi geçti', 'critical' => '30 gün içinde yenilenecek', 'soon' => '60 gün içinde yenilenecek', 'ok' => 'Güncel'][$training['status']] ?? $training['status'] }}</td><td class="note">{{ $training['note'] ?: '—' }}</td></tr>
            @endforeach
            </tbody></table>
        @else <div class="muted">Eğitim kaydı yok.</div> @endif
        <h2>Son ziyaretler</h2>
        @if(count($facility['visits']))
            <table><thead><tr><th>Ziyaret tarihi</th><th>Danışman</th><th>İşletme onayı</th><th>Not</th></tr></thead><tbody>
            @foreach($facility['visits'] as $visit)
                <tr><td>{{ \Carbon\CarbonImmutable::parse($visit['visited_at'])->format('d.m.Y') }}</td><td>{{ $visit['advisor'] ?: '—' }}</td><td>{{ ['pending' => 'Onay bekliyor', 'overdue' => 'Onay süresi geçti', 'confirmed' => 'Onaylandı', 'late_confirmed' => 'Süresinden sonra onaylandı', 'not_confirmed' => 'Onay alınamadı / itiraz'][ $visit['confirmation_status']] ?? $visit['confirmation_status'] }}@if($visit['confirming_contact'])<br>{{ $visit['confirming_contact'] }}@endif</td><td>{{ $visit['visit_note'] ?: $visit['confirmation_note'] ?: '—' }}</td></tr>
            @endforeach
            </tbody></table>
        @else <div class="muted">Ziyaret kaydı yok.</div> @endif
    </section>
@empty
    <h1>TMGD Takip Raporu</h1><p>Raporlanacak tesis bulunamadı.</p>
@endforelse
</body>
</html>
