# Çevre Takip ve Atık Takip Portalı

Ulus Çevre'nin çevre danışmanlığı yaptığı tesisleri, mevzuat yükümlülüklerini, ziyaret takvimini, atık taşıma kayıtlarını, teklif süreçlerini, TMGD yükümlülüklerini ve muhasebe takibini yürütmek için kullanılan web uygulamasıdır. Uygulama **Çevre Takip**, **Atık Takip**, **Teklif Takip**, **TMGD Takip** ve **Muhasebe** modüllerini ayrı çalışma alanları olarak sunar.

Canlı ortam kurulumu ve dağıtım adımları için [DEPLOYMENT.md](DEPLOYMENT.md) dosyasına bakın.

## Modüller

### Çevre Takip

- Genel bakışta gecikmiş, kritik ve yaklaşan yükümlülükleri görüntüleme.
- Tesis kayıtları, danışman atamaları, arşiv ve tesis değişiklik geçmişi.
- Mevzuat takvimi, tesis ziyaretleri, yönetici onayları ve görsel raporlar.
- Çevre izin/lisans, GFB, ÇED, atıksu görüşü ve diğer belge takibi.
- Excel içe/dışa aktarma, duyurular, kullanıcı yönetimi, sistem ayarları ve yedekler.
- **Fatura Bilgileri** sayfasında Muhasebe tarafından yüklenen aylık fatura listeleri aranabilir. Danışman/tesis atamasına göre filtre uygulanmaz; cari unvan veya vergi numarasıyla arama tüm aktarılan satırlarda yapılır.
- Fatura listesi ilk açılışta satırları göstermez; kayıtlar arama yapıldıktan sonra listelenir. Masaüstünde özgün altı sütunuyla (Cari Kart Adı, TCKN/VKN, Açıklama, Evrak Tarihi, Seri No, Sıra No), telefonda ise aynı alanları daha kompakt kartlarla gösterir. Dönem filtresi varsayılan olarak önceki ayı açar ve başka aylara geçiş sağlar.
- Fatura listesi Muhasebe modülünün kendi menüsünden de açılır; Muhasebe içindeki yükleme kutusu başka bir modüle yönlendirme yapmaz. Muhasebe kenar menüsündeki bağlantılar daha kompakt aralıklarla gösterilir.
- Fatura aramasında iki veya daha fazla karakter yazılınca dönem içindeki eşleşmeler öneri olarak açılır; öneri seçildiğinde ilgili cari kartın kayıtları listelenir. Masaüstü tablosu sayfa genişliğine uyum sağlar ve uzun metinleri hücre içinde alt satıra böler.
- **İzin Yol Haritası**, Çevre Takip yan menüsündeki genel ve etkileşimli süreç şemasıdır. Herhangi bir firma veya kişi bilgisi girilmez; yanıtlar saklanmaz ve yeni işletme/süreç kaydı oluşturulmaz.
- İlk başvuru, yenileme, faaliyet/proses değişikliği ve unvan/vergi numarası güncellemesi akışları; Ek-1/Ek-2 kapsamı, uygunluk yazısı, GFB, ölçüm/rapor ve nihai başvuru hakkında Evet/Hayır kararlarıyla ilerler. Kullanıcı yalnızca ilgili akış kolundaki başvuru ve belge açıklamalarını görür.
- Şema; GFB sonrası 180 günlük başvuru ve bir yıllık belge süresini, yenileme için 180 gün ve uygunluk yazısı için iki ay öncesi kuralını, unvan/vergi numarası güncellemesinde 90 takvim günlük süreyi genel bilgi olarak gösterir. Yanıtlar yalnızca açık oturumda ekranda tutulur ve sayfa yenilendiğinde silinir. Yazdır/PDF çıktısı ekrandaki genel şemadan alınabilir.

### Atık Takip

- Atık üreticisi ve atık işleme tesisi kayıtları.
- Atık taşıma kayıtları ve taşıma geçmişi.
- Yöneticiler taşıma listesindeki MOTAT satırlarının plakasını satır içinden değiştirebilir; her değişiklik kullanıcı ve tarih bilgisiyle kayıt geçmişine yazılır.
- Taşıma listesinde haftalık (Pazartesi–Pazar), aylık ve tüm kayıtlar filtreleri.
- Haftalık yapılacak taşımalarda kayıtları güne göre daraltılabilir biçimde görüntüleme; her gün için farklı tesis sayısı ve atık çeşitliliğini özetleme.
- Araç istatistiklerini aylık ve yıllık inceleme; her iki görünümde de hedefleri takip etme.
- İstatistik ekranıyla sınırlı kullanıcı rolü.

### Teklif Takip

- Yeni müşteri adayı veya mevcut tesis için teklif kaydı; tesis aramasıyla mevcut kaydı seçme.
- Teklif konusu için Excel sayfa adlarına dayalı çoklu etiket seçimi ve web sitesi, kişi, işletme veya diğer ulaşım kaynağı.
- İlk temas, teklif gönderim ve sonraki takip tarihleri; teklif gönderiminden yedi gün sonrası için otomatik takip tarihi önerisi.
- Teklif kaydedildiğinde unvan, konu etiketleri, fiyatlandırma, ulaşım şekli, tekliflendiren kişi ve teklif tarihini içeren teklif kartı gösterilir.
- Tekliflerde isteğe bağlı not alanı bulunur; liste not içeriğinde aranabilir.
- Bekleniyor, olumlu, olumsuz ve iptal durumları; olumlu sonuçta unvan, vergi, iletişim ve adres bilgilerinin tamamlanması zorunludur.
- KDV hariç fiyat üzerinden kayıt, sabit %20 KDV ve KDV dâhil toplam gösterimi. Fiyat ve fiyat geçmişi başlangıçta gizlidir; kullanıcı istediğinde açabilir.
- ÇDHS etiketi seçildiğinde, 2026 net asgari ücretinin Ek-1 için %75'i; Ek-2 ve diğer kapsamlar için %50'si taban alınır. Ek-1/Ek-2 tesislerinde seçilen izin ve lisans konularının 2026 net Bakanlık bedellerinin her biri üzerinden ayrıca %5 hesaplanır. Önerilen asgari tutar gösterilir, daha düşük tutar kaydedilmez; hesap özeti teklif kaydında saklanır. Bu özel hesap yalnızca ÇDHS etiketi içindir ve diğer teklif konularına uygulanmaz.
- Haftalık gönderilen teklifler, bugün/geciken takipler ve filtrelenebilir tüm teklifler; fiyat değişiklik geçmişi.
- Teklif listesi; tesis/unvan, etiket, kaynak, müşteri türü, sorumlu, durum, tarih aralığı ve fiyat aralığına göre filtrelenebilir; konu, tarihler, fiyat ve diğer alanlarda sıralanabilir.
- Olumlu sonuçlanan yeni müşteri adayları tesis kaydına dönüştürülür. Mevcut tesis teklifinde cari ve iletişim bilgileri tesis profiline aktarılır; unvan yalnızca açıkça seçildiğinde değiştirilir.
- Modül seçimi ve erişim rolleri, Çevre Takip ve Atık Takip çalışma alanlarından ayrı tutulur.

### TMGD Takip

- TMGD tesisleri, adres/unvan, sözleşme ve çalışma tarihleri, danışman ataması ve yükümlülük kayıtları Çevre Takip tesis verilerinden ayrı tutulur. Çalışma bitiş tarihi girildiğinde kayıt arşive geçer; aktif ve arşiv listeleri ayrıdır.
- TMGD danışmanları yalnızca kendilerine atanmış tesisleri görür; koordinatör tüm TMGD tesislerini görür ve atamaları yönetir. Tek koordinatör, Kullanıcılar ve Erişimler ekranından seçilir; sistem yöneticileri tüm modüllerde yönetici erişimine sahiptir.
- TMFB geçerlilik tarihi, iki yıllık eğitim yenileme periyodu ve 30 Nisan son tarihli yıllık faaliyet raporu izlenir. Faaliyet raporunun e-Devlet bildirim ve onay tarihleri ayrı kaydedilir. Yıllık rapor dönemleri, tesisin çalışmaya başlama yılı ile içinde bulunulan yıl arasından seçilir. Tarihe 60 gün ve 30 gün kala uyarı durumu gösterilir.
- Tehlikeli Madde Tespit Raporu, taşımacılık zinciri yükümlülükleri, Güvenlik Planı, İşletme Denetim Genelgesi evrakları ve e-Devlet raporları “Uygun / Uygun değil” olarak işaretlenebilir. Her konu için not tutulur.
- Gerçekleşen ziyaret, gerçekleşme tarihinden sonra kaydedilir. İşletme yetkilisi onayı için 15 günlük süre izlenir; onay, onay veren yetkili adı ve gerekiyorsa açıklamayla kaydedilir. E-posta gönderilmez.
- Ziyaret onaylayan kişi adı yazılırken, erişilebilir TMGD tesislerindeki önceki onay kayıtlarından en az üç karakter sonrası eşleşen isim önerileri gösterilir.
- Koordinatör, seçilen TMGD tesislerini gerekçe yazarak başka bir danışmana devredebilir; devir işlem geçmişine kaydedilir. Sistem yöneticisi TMGD koordinatörüyle aynı yönetim yetkilerine sahiptir.
- TMGD PDF raporunda her tesis kendi sayfasında yer alır; yükümlülükler, notlar ve son ziyaretler gösterilir.

### Muhasebe

- Sol menüde ÇDHS, ÇED-PTD, TMGD ve Proje çalışma bölümleri bulunur. Aylık vade/fatura ve tahsilat kayıtları tesis + hizmet ayı + bölüm anahtarıyla ayrı tutulur.
- ÇDHS bölümünde düzenli danışmanlık verilen tesisler işaretlenir ve Ek-1/Ek-2/diğer kapsamı seçilir. Net asgari ücret, Muhasebe'de seçilmiş izin/lisans konularının Bakanlık birim bedellerinin %5'i, KDV ve KDV dâhil toplam ayrı gösterilir.
- Çevre Takip'teki aktif tesisler muhasebe ekranında listelenir; ortak veri olarak yalnızca çevre izin ve lisans belgesi konuları kullanılır. Vergi dairesi ve vergi numarası aktarılmaz.
- Muhasebedeki izin/lisans konuları Muhasebe içinde doğrudan kaydedilir; onay kuyruğu ve modüller arası otomatik eşitleme kullanılmaz. Çevre Takip ve Muhasebe konu seçimleri birbirinden bağımsızdır; Çevre Takip verileri başlangıçta muhasebe kaydı oluşurken kopyalanabilir, sonraki değişiklikler otomatik taşınmaz.
- Tesis ve hizmet ayı başına KDV hariç aylık vade tutarı, gün cinsinden vade süresi ve isteğe bağlı fatura bilgisi kaydedilebilir. Fatura kesim tarihiyle son ödeme tarihi otomatik hesaplanır; tahsilatlar kısmi girişleri destekler.
- Tahsilat ve vade ekranlarında KDV hariç asıl tutarlar gösterilir; KDV ve KDV dâhil toplam %20 oran üzerinden ayrıca hesaplanır ve her vade kaydında oran saklanır.
- Asgari tarife tutarı ile fiilî sözleşme tutarı ayrı tutulur. 2026 ve önceki dönemlerin tutarları korunur; yeni yönetmelik dönemi 1 Ocak 2027'den başlar. 2027 resmi tarife girdileri yayımlandıktan sonra dönem sürümü eklenir.
- Muhasebe modülü varsayılan olarak yönetici erişimindedir. Çalışanlara erişim kullanıcı/modül yetkilerinden ayrıca verilebilir.
- Muhasebe > Genel Bakış ekranından `.xlsx` veya `.xls` fatura listesi, fatura dönemi seçilerek Çevre Takip'e aktarılır. Başlıklar Cari Kart Adı, TCKN/VKN, Açıklama, Evrak Tarihi, Seri No ve Sıra No olmalıdır. Cari unvanlar çevre tesisleriyle otomatik eşleştirilmez; aynı şirketin şube ve iş satırları Excel'deki ad ve açıklamayla korunur.
- Yüklenen Excel dosyası saklanmaz; yalnızca altı sütundaki satırlar ve seçilen fatura dönemi veritabanına yazılır. Aynı döneme tekrar aktarım yapılırsa mevcut dönem listesi, kullanıcı yenilemeyi ayrıca onayladıktan sonra yeni dosyayla değiştirilir. Tekrar yükleme kopya satır oluşturmaz.
- Fatura Bilgileri sayfasında dönem ve serbest metin araması bulunur; arama unvan, TCKN/VKN, açıklama, evrak tarihi, seri ve sıra numarasında çalışır. Liste sayfalanır; danışman ayrımı uygulanmaz.

## Güncel iş akışları

### Tesis ve belge bilgileri

- Tesisin ekranda görünen adı Türkçe yazım ve okunabilirlik gözetilerek biçimlendirilir. Bu yalnızca görüntüleme katmanında yapılır; Excel'den gelen ve veri tabanında tutulan ad değiştirilmez. Böylece mevcut kaynak değer korunurken arayüzde boşluklar ve yaygın şirket unvanları tutarlı gösterilir.
- İzin ve lisans konuları tesis detayında ayrı, çoklu seçim listelerinde tutulur. Konular katalogdan gelir; tesisin seçimi düzenlenebilir ve GFB'den izin sürecine aktarılabilir.
- Çevre izin/lisans başlığı altında belge türü seçilebilir: GFB veya Çevre İzin/Lisans. Eski kayıtların bilgileri korunur.
- GFB, ilk kez izin/lisans alacak tesislere özgü, tekrarlanmayan belge olarak izlenir. Başvuru son günü GFB başlangıcından 180 gün sonrası kabul edilir; uyarılar son tarihten 60 ve 30 gün önce hesaplanır.
- İzin konularının ve lisans konularının ekrandaki seçenekleri katalog üzerinden yönetilir. 2026 belge bedeli kataloğu ayrı yapılandırmadadır; tesis detayındaki konu seçimleriyle aynı katalog yapısını paylaşır.
- ÇED kararlarında “ÇED GEREKLİ DEĞİLDİR” seçeneği bulunur.
- Atıksu görüşünde OSB dışındaki tesisler için isteğe bağlı yıllık geçerlilik doğrulaması vardır. OSB tesislerinde olağan yenileme takibi sürer.
- ÇİLY Ek Kapsamı bilgisi, izin/lisans kapsamından bağımsız tesis detay alanıdır.

### Ziyaret takvimi

- Ziyaretler tesis, danışman, tarih ve not bilgileriyle kaydedilir; tesis adı yazılarak arama/öneri listesinden seçim yapılabilir.
- Takvimde not içeren ziyaretler görsel olarak ayırt edilir. Yönetici takviminde ay ve hafta görünümleri bulunur; seçilen ay ve görünüm kullanıcı özelinde hatırlanır, veriler yenilenirken takvim görünümü sıfırlanmaz.
- Bakanlık sistemine aktarım durumu her ziyaret için “aktarılacak”, “aktarıldı” veya önceki aktarım sonrası kayıt değişmişse “güncel hali aktarılmalı” olarak izlenebilir. Liste üzerinden kaydı açmadan durum güncellenebilir.
- Danışman için aynı güne ikinci ziyaret ataması yönetici onayına ve açıklama notuna bağlıdır.
- Aylık ziyaret sınırı ek kapsamı Ek-1 olan tesislerde iki, diğer veya kapsamı belirtilmemiş tesislerde bir ziyarettir. Sınırın aşılması için açıklama ve yönetici onayı gerekir; onaylanana kadar ziyaret takvime eklenmez. Yönetici doğrudan istisna uygulayabilir.
- Ayın 20'sinden itibaren ana sayfada takip eden ayın ziyaret planı hatırlatması gösterilir. Danışmana kendi aktif tesislerinden henüz ziyaret kaydı girilmemiş olanlar; yöneticiye ise tüm danışmanların eksik tesis sayıları sunulur. Toplam sayıya tıklanınca tüm eksik tesisler, yönetici görünümünde danışman adına veya danışman sayısına tıklanınca o danışmanın eksik tesisleri açılır. Tesis için takip eden ayda ilgili danışmana en az bir ziyaret girildiğinde o tesis hatırlatma listesinden çıkar.
- Kayıtlı bir ziyaretin silinmesi danışman tarafından zorunlu bir gerekçeyle talep edilir; yönetici gerekçeyi takvim ekranındaki talep kartında görüp onaylayabilir veya reddedebilir. Silme ve aylık sınır istisnası süreçlerinde e-posta gönderilmez; talepler uygulamadaki yönetici takviminde gösterilir.

### Duyurular ve doğrulamalar

- Önemli kullanıcı değişiklikleri duyuru olarak yayımlanabilir. Duyurular ana sayfada ve ilgili sayfada görünür; ayrıntı açılıp kapatılabilir.
- Duyurularda yayımlanma tarihi ve kullanıcı duyuruyu onayladıysa onay tarihi gösterilir. Kullanıcı “Okudum, anladım” ile okuduğunu kaydeder.

### Son arayüz ve takip güncellemeleri

- Atık Takip taşıma kayıtları telefonda tam genişlikte kartlarla gösterilir. Tesis adları satıra yayılır, tarih ve kod alanları düzenli yerleşir. Masaüstünde tablo görünümü sürer.
- “Gerçekleşmedi” işlemi portalın kendi onay penceresini açar. Tesis, tarih ve atık kodu gösterilir; kullanıcı vazgeçebilir veya işlemi onaylayabilir. Kayıt aktif listeden çıkarılarak gerçekleşmedi olarak işaretlenir.
- Emisyon ekranında kapsam dışı seçilen ölçüm ve rapor alanlarında eksik tarih uyarısı gösterilmez. Veri Yok durumunda uyarı sürer. Teyit alanlarında kapsam dışı için tarih ve sonraki tarih gösterimi gizlenir.
- TMGD Güvenlik Planı için Uygun, Uygun değil ve Muaf seçenekleri bulunur. Muaf seçimi tesis detayında, görsel raporda ve PDF raporunda gösterilir.
- Kayıt işlemlerinde bekleme göstergesi ve tekrar gönderim koruması bulunur. 15 saniyeyi aşan işlemlerde durum kontrolü sunulur. Bağlantı kesildiğinde sonuç kontrol edilene kadar aynı işlem yeniden gönderilmez. Yönetici, Kayıt Süreleri ekranında üç saniyeyi aşan işlemlerin sürelerini görebilir. Kayıt içerikleri performans günlüğüne yazılmaz.

## Mimari ve veri yapısı

- **Sunucu:** PHP 8.3+, Laravel 13.
- **Arayüz:** Vue 3, Inertia.js, Tailwind CSS 4 ve Vite Plus.
- **Veritabanı:** Yerel geliştirmede SQLite; canlı ortamda yapılandırmaya göre MySQL/MariaDB.
- **Başlıca paketler:** Laravel Fortify, PhpSpreadsheet, DomPDF ve Spatie Laravel Backup.
- **Grafikler ve raporlar:** Chart.js, Vue Chart.js ve PDF/görsel dışa aktarma araçları.

Tesisin esnek profil verilerinin önemli bir kısmı firms tablosundaki data JSON alanında tutulur. Ziyaretler, kullanıcılar, onay talepleri ve günlük işlem kayıtları ayrı modeller/tablolardadır. Tesis profilindeki izin/lisans konu seçimleri profile.permitTopicKeys ve profile.licenseTopicKeys alanlarıyla saklanır. Teklif kayıtları offers, fiyat değişiklik geçmişi offer_price_histories tablolarında tutulur; konu etiketleri config/offer_tags.php kataloğundan alınır. TMGD tesisi, yükümlülük kaydı ve gerçekleşen ziyaretler sırasıyla tmgd_facilities, tmgd_obligation_entries ve tmgd_visits tablolarında tutulur.
Muhasebe vade kayıtları accounting_receivables ve accounting_payments tablolarında; Muhasebe içinde yönetilen izin/lisans konu seçimi accounting_firm_topics tablosunda tutulur. Çevre Takip'te aranan dönemsel fatura satırları environment_invoice_imports ve environment_invoice_records tablolarında tutulur; her dönem için tek güncel aktarım bulunur. Kaynak Excel dosyası uygulama depolamasına alınmaz. Eski konu değişikliği talepleri accounting_topic_sync_requests tablosunda tarihsel olarak kalabilir; etkin onay akışında kullanılmaz.

Mevzuat yükümlülüklerinin hesaplanması app/Services/ComplianceEngine.php içindedir. Varsayılan ve dinamik yükümlülükleri birlikte almak için ComplianceEngine::getAll() kullanılmalıdır.

API uçları oturum ve Inertia davranışlarıyla uyum için routes/web.php içinde tanımlanmıştır. Kullanıcıya ve yöneticiye özel sayfalar oturum/rol kontrolleriyle korunur. Kullanıcı hesapları yönetici tarafından oluşturulur; genel kayıt ve parola sıfırlama akışları açık değildir.

## Yedekleme ve dağıtım

- Yedekleme Spatie Laravel Backup ile yapılır. Zamanlanmış görevler her gün 02.00'de yalnızca veritabanını, Pazar günü 02.15'te tam yedeği çalıştırır; temizleme günlük 01.30'da, yedek denetimi günlük 02.30'da çalışır. Sunucunun Laravel scheduler'ı çalışır durumda olmalıdır.
- Canlı dağıtım betiği veritabanı yedeği alır, önceki ön yüz derlemesini korur, dağıtım paketini uygular, yapılandırma/rota/görünüm önbelleklerini temizler ve portalın HTTP yanıtını kontrol eder.
- Fatura Bilgileri özelliği 16 Aralık 2026 tarihinde canlıya aktarılmıştır. Dağıtım öncesi veritabanı yedeği alınmış, `2026_12_16_090000_create_environment_invoice_information_tables` migration'ı uygulanmış ve portal HTTP 200 yanıtıyla doğrulanmıştır. Kasım 2026 Excel dosyası bu dağıtım sırasında aktarılmamıştır; muhasebe kullanıcısı dosyayı Muhasebe > Genel Bakış ekranından yükler.
- Fatura Bilgilerine Çevre Takip sol menüsünden erişim ve arama adımlarını açıklayan duyuru 16 Aralık 2026 tarihinde yayınlanmıştır.
- Canlıya aktarım için PowerShell betiği scripts/deploy-live.ps1, sunucu tarafındaki uygulama betiği scripts/deploy-live-remote.sh kullanılır. Sunucuya erişim anahtarı, yedek hedefi ve diğer gizli değerler depoda tutulmamalı; yerel yapılandırmada kalmalıdır.
- Dağıtım adımlarının, yedek geri yükleme yaklaşımının ve sunucu ön koşullarının ayrıntısı [DEPLOYMENT.md](DEPLOYMENT.md) içinde yer alır.

## Yerel geliştirme

Ön koşullar: PHP 8.3 ve Composer; Node.js/NPM ve Vite Plus. Proje kökünde bağımlılıkları kurun, .env.example dosyasını .env olarak kopyalayıp uygulama anahtarı oluşturun, veritabanı ayarlarını yapın ve migration'ları çalıştırın. Ardından geliştirme sunucusunu ve ön yüz derleyicisini başlatın.

Önemli Composer/NPM komutları:

- composer install — PHP bağımlılıklarını kurar.
- php artisan migrate — veritabanı şemasını günceller.
- npm install — ön yüz bağımlılıklarını kurar.
- npm run dev — yerel arayüz geliştirme sunucusunu başlatır.
- npm run build — canlıya alınabilir ön yüz çıktısını üretir.
- php artisan app:create-admin — ilk yönetici hesabını etkileşimli ve geçici parola ile oluşturur.

Canlı veritabanında migration çalıştırırken dağıtım kılavuzunu izleyin; migrate:fresh mevcut verileri siler ve canlıda kullanılmamalıdır.

## İlgili dosyalar

- DEPLOYMENT.md — canlı sunucu kurulumu ve dağıtımı.
- routes/web.php, routes/console.php — web rotaları ve zamanlanmış işler.
- app/Services/ComplianceEngine.php — mevzuat yükümlülük motoru.
- config/environment_permit_catalog.php — izin/lisans konu ve ücret kataloğu.
- config/cdhs_pricing.php, app/Services/CdhsPricingCalculator.php — ÇDHS teklifinde kullanılan ücret oranları ve asgari tutar hesabı.
- config/portal_announcements.php — uygulama duyuruları.
- config/offer_tags.php — Teklif Takip konu etiketleri.
- scripts/deploy-live.ps1, scripts/deploy-live-remote.sh — canlı dağıtım yardımcıları.
