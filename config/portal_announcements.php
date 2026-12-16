<?php

return [
    'environment-invoice-lookup' => [
        'published' => true,
        'publishedAt' => '2026-12-16',
        'context' => 'portal',
        'title' => 'Fatura Bilgilerine erişim ve arama',
        'paragraphs' => [
            'Muhasebe tarafından portala yüklenen fatura bilgilerine Çevre Takip modülünün sol menüsündeki Fatura Bilgileri bölümünden ulaşabilirsiniz.',
            'Cari unvanı, VKN/TCKN veya fatura bilgilerini arama alanına yazmaya başlayın. En az iki karakter girdiğinizde eşleşen kayıtlar öneri olarak görünür; ilgili öneriye tıklayarak fatura satırlarını görüntüleyebilirsiniz.',
            'Farklı bir dönemin kayıtları için Dönemi değiştir seçeneğini kullanabilirsiniz.',
        ],
    ],
    'contaminated-sites-declaration' => [
        'published' => true,
        'publishedAt' => '2026-12-04',
        'context' => 'portal',
        'title' => 'Kirlenmiş Sahalar Bildirimi takibi',
        'paragraphs' => [
            'Tesis detayındaki Bildirim ve sistemler bölümüne Kirlenmiş Sahalar Bildirimi durumu eklendi.',
            'İlgili tesis için Yapıldı veya Yapılmadı seçimini yapıp tesis bilgilerini kaydedebilirsiniz. Bu bildirim için periyodik hatırlatma oluşturulmaz.',
        ],
    ],
    'calendar-visit-completion-and-deletion-results' => [
        'published' => true,
        'publishedAt' => '2026-12-04',
        'context' => 'portal',
        'title' => 'Takvim ziyaretlerinde tamamlandı durumu ve silme talebi sonucu',
        'paragraphs' => [
            'Bir ziyareti tamamlandı olarak işaretlemek için takvimde kaydı açıp Tamamlandı olarak işaretle düğmesini kullanabilirsiniz. Durum takvimde yeşil renkle gösterilir ve diğer takip hesaplarını değiştirmez.',
            'Silme talebiniz yönetici tarafından sonuçlandırıldığında karar takvim sayfasında gösterilir. Sonucu gördükten sonra Anladım düğmesiyle bildirimi kapatabilirsiniz; e-posta gönderilmez.',
        ],
    ],
    'wastewater-annual-verification' => [
        'published' => true,
        'publishedAt' => '2026-11-18',
        'context' => 'wastewater',
        'title' => 'OSB dışı tesislerde atıksu görüşü için yıllık doğrulama (Kanalizasyon ve Vidanjör)',
        'paragraphs' => [
            'Talep üzerine yenilenen atıksu görüşleri için Tesis Detayı → Atıksu Görüşü bölümünde Yıllık doğrulamayı aç seçeneğini kullanabilirsiniz.',
            'Görüşün hâlâ geçerli olduğunu kontrol ettikten sonra Geçerliliği doğrula düğmesine basın. Portal belge tarihini korur ve son doğrulamadan 11 ay sonra Genel Bakış’ta hatırlatır.',
            'Belge düzenli yenileme gerektiriyorsa Yenileme takibine dön düğmesini kullanın. OSB tesislerinde periyodik yenileme takibi devam eder.',
        ],
    ],
    'gfb-environmental-permit-tracking' => [
        'published' => true,
        'publishedAt' => '2026-11-18',
        'context' => 'portal',
        'title' => 'Çevre İzin/Lisans sürecinde GFB takibi',
        'paragraphs' => [
            'Tesis detaylarındaki Çevre İzin/Lisans başlık seçimine Geçici Faaliyet Belgesi (GFB) seçeneği eklendi.',
            'GFB seçildiğinde belge tarihi girilebilir. Sistem, Çevre İzin/Lisans başvurusunun son gününü GFB tarihinden 180 gün sonrası olarak hesaplar ve bu son tarihten 60 ve 30 gün önce uyarı verir. GFB’nin geçerlilik süresi de ekranda bir yıl olarak gösterilir.',
            'GFB süreci olan tesisler için bu seçenek kullanılmalıdır.',
        ],
    ],
    'environment-permit-license-topics' => [
        'published' => true,
        'publishedAt' => '2026-11-18',
        'context' => 'portal',
        'title' => 'Çevre İzin ve Lisans Konuları',
        'paragraphs' => [
            'Çevre İzin ve Lisans Yönetmeliği kapsamında olan tesislerin konuları tesis detay sayfasından seçilebiliyor. Kapsama giren tesislerin konuları bu kısımda seçilerek değişikliğin kaydedilmesi gerekmektedir.',
        ],
    ],
    'personal-work-planner' => [
        'published' => true,
        'publishedAt' => '2026-11-30',
        'context' => 'work-planner',
        'title' => 'Kişisel Çalışma Planım',
        'paragraphs' => [
            'Portal menüsündeki Kişisel → Çalışma Planım bölümünden kendi işlerinizi planlayabilir, planlarınızı düzenleyebilir ve tamamlanan işleri işaretleyebilirsiniz.',
            'Bu alan kişiye özeldir. Buradaki planlar resmi ziyaret takvimini, tesis atamalarını, yönetici onaylarını veya bakanlık aktarımını değiştirmez. Tesis adı eklenirse yalnızca kişisel not olarak kullanılır.',
            'Takvim atamaları için diğer takvim kullanılacaktır.',
        ],
        'emphasisParagraphs' => [2],
    ],
];
