# Muhasebe Modülü — Hazırlık ve Kapsam

## Amaç

Çevre yönetimi hizmeti verilen tesisler için sözleşme asgari ücret uygunluğunu, aylık vade tutarlarını ve tahsilatları takip etmek. İlk kullanım hedefi Ocak 2027'dir. Bu belge geliştirme öncesi kabul edilen kapsamı ve geçiş kurallarını sabitler.

## Modül ve erişim

- Modül adı: **Muhasebe**.
- Modül, mevcut Modül Seçimi ve kullanıcı/modül erişim altyapısına bağlanır.
- Başlangıçta erişim yöneticiyle sınırlı tutulur; çalışan erişimi daha sonra modül yetkisi üzerinden verilebilir.
- Hazırlık süresince mevcut çevre takip ve teklif verileri değiştirilmez.

## Çevre Takip ile ortak alan

- Muhasebe, tesis listesini Çevre Takip'teki aktif tesislerden alır; unvanı ekranda tesis kaydından gösterir.
- **Ortak ve eşitlenebilir tek alan çevre izin/lisans belgesi konularıdır.** Vergi dairesi ve vergi numarası muhasebeye aktarılmaz.
- Konu listesi izin ve lisans konularını ayrı türleriyle saklar. Muhasebe hesaplaması, onaylanmış konu anlık görüntüsünü kullanır.
- Çevre Takip'te konu değişikliği kaydedilince değişiklik muhasebeye bekleyen onay olarak bildirilir. Kabul edilene kadar muhasebenin onaylı konu anlık görüntüsü ve ona bağlı hesaplar değişmez.
- Muhasebeden başlatılan konu değişikliği Çevre Takip'e bekleyen onay olarak iletilir. Çevre Takip'te kabul edilince ortak tesis kaydı ve muhasebenin onaylı konu anlık görüntüsü aynı işlem içinde güncellenir.
- Her talep; önceki ve önerilen konu listesini, kaynak modülü, talep eden kullanıcı ve zaman bilgisini içerir. Kabul/ret, karar veren, karar zamanı ve ret açıklaması denetim geçmişinde saklanır.
- Aynı tesis için sonuçlanmamış konu değişikliği varken yeni bir değişiklik gönderilirse eski değer sessizce ezilmez; çakışma gösterilir ve son onaylı değer korunur.
- Onaylanan talebin uygulanması yeni bir karşı talep üretmez.

## Tarife ve geçiş

- Tarife, sözleşme dönemi ve tarife sürümüne bağlı hesaplanır; sonuç ve kullanılan girdiler kayıt anında saklanır.
- 2026 ve önceki dönemlerin mevcut sözleşme tutarları tarihsel kayıt olarak korunur. Yeni mevzuat hesabı **1 Ocak 2027 ve sonrasındaki dönemler** için kullanılır.
- 2027 net asgari ücret ve Bakanlık izin/lisans birim bedelleri resmen yayımlandığında, geçerlilik başlangıcı ve kaynak bilgisiyle ayrı tarife sürümü olarak girilir. Henüz yayımlanmamış değerlerle tahminî hesap yapılmaz.
- 6 Ekim 2026 tarihli değişikliğe göre hesap girdileri: EK-1 için net aylık asgari ücretin %75'i, EK-2 için %50'si; listelerde olmayan hizmet alan işletmeler için net aylık asgari ücretin %50'sinden az olamaz. Varsa her GFB/izin/lisans konusu için ilgili Bakanlık birim bedelinin %5'i ayrıca eklenir.
- Yasal asgari tutar ile tarafların fiilen anlaştığı aylık hizmet bedeli farklı alanlardır. Tarife kontrolü anlaşılan bedeli kendiliğinden değiştirmez; alt sınırın altında tutar varsa uyarı verir.
- KDV varsayılan oranı %20'dir. Asıl tutarlar KDV hariç saklanır; KDV ve KDV dâhil toplam ayrıca gösterilir. Her dönem kaydı kendi oranını saklar.

## Aylık vade ve tahsilat

- Her kayıt tesis, hizmet ayı, gün cinsinden vade süresi ve KDV hariç beklenen/anlaşılan tutarı içerir. Fatura kesim tarihi girildiğinde son ödeme tarihi otomatik hesaplanır; fatura kesilmediyse vade tarihi oluşmaz.
- Fatura kesilmiş olma bilgisi, fatura numarası ve tarihi isteğe bağlıdır; muhasebe takibi fatura oluşturulmadan da yapılabilir.
- Tahsilatlar tarih ve KDV hariç tutarla birden fazla parça halinde girilebilir. Not/açıklama isteğe bağlıdır.
- Liste ve özetler beklenen, tahsil edilen ve kalan KDV hariç tutarı; yanında KDV ve KDV dâhil karşılığını gösterir. Ay, vade durumu ve tesis bazında süzme/sıralama bulunur.
- Geçmiş dönem tutarları, tarife veya izin konusu güncellemeleriyle geriye dönük değişmez.

## Bölümler ve ÇDHS asgari hizmet hesabı

- Sol menüde dört hizmet bölümü bulunur: ÇDHS, ÇED-PTD, TMGD ve Proje. Her bölüm kendi tesis/ay vade kaydını tutar.
- ÇDHS alanında düzenli danışmanlık verilen tesis kullanıcı tarafından işaretlenir ve Ek-1, Ek-2 veya diğer kapsam seçilir.
- Ek-1 için net aylık asgari ücretin %75'i; Ek-2 ve diğerleri için %50'si esas alınır. Ek-1/Ek-2'de onaylı izin/lisans konularının ilgili döner sermaye birim fiyatının %5'i eklenir. Ekran asgari hizmet toplamını, KDV'yi ve KDV dâhil toplamı ayrı gösterir.
- Tarife yılı hizmet ayıyla eşleşmiyorsa tutar gösterilmez; yöneticiye eksik/yeni resmi tarife gerektiği belirtilir. Bakanlığın resmi listesi kaynak olarak kullanılır: [Döner Sermaye İşletmesi](https://donersermaye.csb.gov.tr/).
- Konu eşitleme talepleri ana fiyat tablosunu kalabalıklaştırmamak için ÇDHS alanında kapalı bir ayrıntı bölümü altında durur.

## Uygulama aşamaları

1. Modül girişi, erişim ve muhasebe veri yapıları.
2. Tesis listesi ve çevre izin/lisans konu değişikliği için çift yönlü onay kutusu.
3. Tarife sürümleri ve sözleşme asgari tutar kontrolü.
4. Aylık vade/tahsilat ekranı, dönem özeti ve geçmiş kayıtlar.
5. 2027 resmi tarife girdileri yayımlandığında ilk canlı hesapların doğrulanması.

## Resmî kaynak

- [Çevre Yönetimi Hizmetleri Hakkında Yönetmelikte Değişiklik Yapılmasına Dair Yönetmelik, 06.10.2026 tarihli ve 33392 sayılı Resmî Gazete](https://www.resmigazete.gov.tr/eskiler/2026/10/20261006-1-1.pdf)
