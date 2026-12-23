<script setup>
import { computed, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const selectedRoute = ref('');
const currentNode = ref('');
const history = ref([]);
const nodes = {
    scope: { type: 'question', title: 'Faaliyet Ek-1 veya Ek-2 kapsamında mı?', text: 'Çevre İzin ve Lisans Yönetmeliği ek listesine, faaliyet tanımına ve kapasite koşullarına göre kapsamı belirleyin.', yes: 'scope-kind', no: 'outside' },
    'scope-kind': { type: 'choice', title: 'Hangi ek kapsamında?', text: 'Faaliyet ve kapasiteye uygun olan eki seçin. Birden fazla ihtimal varsa başvuru öncesi kapsamı doğrulayın.', options: [{ label: 'Ek-1', value: 'Ek-1' }, { label: 'Ek-2', value: 'Ek-2' }] },
    outside: { type: 'info', title: 'Kapsam dışı değerlendirmesi', text: 'İşletmenin kapsam dışı olduğuna ilişkin değerlendirmeyi ve gerekiyorsa yetkili idare görüşünü dosyalayın. Ek-1/Ek-2 izin başvuru akışı burada sonlanır.', items: ['Faaliyet tanımı ve kapasiteyi belgeleyin.', 'Gerekli görülüyorsa kapsam dışı görüş yazısını alın.', 'Çevre mevzuatından doğan diğer yükümlülükleri ayrıca kontrol edin.'], finish: true },

    'current-document': { type: 'question', title: 'Geçerli çevre izin veya izin ve lisans belgesi var mı?', text: 'Geçici Faaliyet Belgesi (GFB), nihai izin belgesinden ayrı değerlendirilir.', yes: 'existing-route', no: 'suitability' },
    'existing-route': { type: 'route-choice', title: 'İlk başvuru akışı burada durur', text: 'Geçerli belge bulunan işletmeler için yenileme, değişiklik veya unvan/vergi numarası güncelleme akışlarından uygun olanı seçin.' },
    suitability: { type: 'question', title: 'Geçerli İl Müdürlüğü Uygunluk Yazısı var mı?', text: 'Yazının tarihini, kapsamını ve geçerliliğini kontrol edin. Uygunluk yazısı, GFB ve Valilik Tespit Raporu (VTR) birbirinden ayrı belgelerdir.', yes: 'gfb-docs', no: 'suitability-apply' },
    'suitability-apply': { type: 'info', title: 'İl Müdürlüğü Uygunluk Yazısı başvurusu', text: 'Fiziki şartlar ve başvuru kapsamı kontrol edilip e-izin üzerinden başvuru yapılır. Yerinde inceleme ve varsa eksiklikler takip edilir.', items: ['Faaliyet, proses, kapasite ve izin/lisans konularını kontrol edin.', 'Sıfır Atık belgesi veya geçerli muafiyet durumunu inceleyin.', 'Olumsuz incelemede düzeltici işlemleri tamamlayıp yeniden ilerleyin.'], next: 'gfb-docs', nextLabel: 'GFB aşamasına geç' },
    'gfb-docs': { type: 'info', title: 'GFB başvurusu · Ek-3A formu ve Ek-3B belgeleri', text: 'Ek-3A Geçici Faaliyet Belgesi Başvuru Formudur. Ek-3B’deki ortak belgeler her başvuru dosyasında; özel belgeler ise başvuru konusu ve tesise göre sunulur.', items: ['ÇED Olumlu veya ÇED Gerekli Değildir kararı; ÇED’e tabi olmayan tesislerde kapsam dışı yazısı', 'Ticaret Sicil Gazetesi', 'Kapasite raporu; yerine geçen yetkili belge veya kapasite raporundan muafiyet belgesi', 'İş akım şeması ve proses özeti: hammadde kabulü, ünitelerdeki işlemler, vaziyet planı, atık kodları ve emisyon kaynakları', 'Taahhütname', 'Hava emisyonu, atıksu deşarjı ve derin deniz deşarjı konularında Ek-3B’de belirtilen İl Müdürlüğü Uygunluk Yazısı', 'Lisans başvurusunda konuya göre acil durum/müdahale planı (İtfaiye Müdürlüğü belgesi dâhil), İl Müdürlüğü Uygunluk Yazısı, Sanayi Sicil Belgesi ve ilgili tesise özel belgeler'], next: 'gfb-submit', nextLabel: 'GFB başvurusuna geç' },
    'gfb-submit': { type: 'info', title: 'GFB başvurusu ve kurum değerlendirmesi', text: 'Başvuruyu e-izin üzerinden gönderin. Kurum değerlendirmesini, bildirimleri ve eksikliklerin tamamlanma tarihlerini izleyin.', items: ['Başvuru gönderim tarihini ve başvuru kaydını saklayın.', 'Eksiklik bildirilirse tamamlayıp kuruma iletin.', 'GFB düzenlenme tarihiyle birlikte sonraki yasal süreleri takip edin.'], next: 'gfb-outcome', nextLabel: 'Başvuru sonucunu değerlendir' },
    'gfb-outcome': { type: 'question', title: 'GFB düzenlendi mi?', text: 'GFB düzenlenmediyse eksiklik veya kurum inceleme adımına dönün.', yes: 'final-docs', no: 'gfb-fix' },
    'gfb-fix': { type: 'info', title: 'GFB eksikliklerini giderin', text: 'Kurumun bildirdiği eksiklikleri tamamlayın, yanıt tarihini kaydedin ve değerlendirme sonucunu tekrar kontrol edin.', next: 'gfb-outcome', nextLabel: 'Sonucu yeniden kontrol et' },
    'final-docs': { type: 'info', title: 'İzin/lisans başvurusu · Ek-3C belgeleri', text: 'Ek-3C, çevre izin veya çevre izin ve lisans sürecinin tamamlanması aşamasında sunulacak konu bazlı bilgi, belge ve raporları listeler. Başvurudaki her konu için kendi satırındaki belgeler sunulur.', items: ['Hava Emisyonu: Emisyon Ölçüm Raporu', 'Gürültü Kontrolü: Akustik Rapor', 'Atıksu Deşarjı: Atıksu Deşarjı Teknik Bilgiler Listesi ve tesisin yapım tarihine göre Atıksu Arıtma Tesisi Proje Onayı veya muafiyet belgesi', 'Derin Deniz Deşarjı: Derin Deniz Deşarjı Teknik Bilgiler Listesi ve Derin Deniz Deşarjı Proje Onayı', 'Lisans konuları: faaliyet türüne göre Teknik Uygunluk Raporu, onaylı deneme yakması planı/sonuç raporu, izleme raporları veya özel kurum onayları'], next: 'air-check', nextLabel: 'Konu bazlı zorunlu ölçümleri ve raporları kontrol et' },
    'air-check': { type: 'question', title: 'Hava emisyonu konusu var mı?', text: 'Tesisin başvurusunda hava emisyonu konusu bulunup bulunmadığını kontrol edin.', yes: 'emission-docs', no: 'wastewater-check' },
    'emission-docs': { type: 'info', title: 'Hava emisyonu · zorunlu ölçüm ve raporlar', text: 'Hava emisyonu konusu bulunan tesiste bu belgeler başvuru dosyasına eklenir.', items: ['Yetkili laboratuvar tarafından izne esas emisyon ölçümü', 'Ek-3C: Emisyon Ölçüm Raporu', 'Valilik Tespit Raporu (VTR)'], next: 'wastewater-check', nextLabel: 'Atıksu konusunu kontrol et' },
    'wastewater-check': { type: 'question', title: 'Atıksu deşarjı konusu var mı?', text: 'Kanal bağlantısı, alıcı ortama deşarj ve tesisin çevre izin başvuru konusunu dikkate alarak seçim yapın.', yes: 'wastewater-docs', no: 'noise-check' },
    'wastewater-docs': { type: 'info', title: 'Atıksu · zorunlu analiz ve belgeler', text: 'Atıksu deşarjı konusu bulunan tesiste atıksu analizi ve Ek-3C belgeleri sunulur.', items: ['Atıksu ölçümü ve analizi', 'Ek-3C: Atıksu Deşarjı Teknik Bilgiler Listesi', 'Atıksu Arıtma Tesisi Proje Onayı; 27/4/2004 sonrası inşaatı başlayan tesislerde veya önceki tesisler için muafiyet belgesi', 'Tehlikeli madde atıksu deşarjı varsa: Tehlikeli Madde Atıksu Deşarjı Teknik Bilgiler Listesi'], next: 'noise-check', nextLabel: 'Gürültü konusunu kontrol et' },
    'noise-check': { type: 'question', title: 'Çevresel gürültü konusu var mı?', text: 'Tesisin çevresel gürültü izin kapsamı ve kaynak/konum koşullarını kontrol edin.', yes: 'acoustic-docs', no: 'deep-sea-check' },
    'acoustic-docs': { type: 'info', title: 'Gürültü · zorunlu akustik ölçüm ve rapor', text: 'Gürültü konusu bulunan tesiste akustik ölçüm yapılır ve Ek-3C’de istenen raporla birlikte sunulur.', items: ['Çevresel gürültü kaynaklarının değerlendirilmesi', 'Akustik ölçüm', 'Ek-3C: Akustik Rapor'], next: 'deep-sea-check', nextLabel: 'Derin deniz deşarjını kontrol et' },
    'deep-sea-check': { type: 'question', title: 'Derin deniz deşarjı konusu var mı?', text: 'Tesisin başvuru kapsamında derin deniz deşarjı bulunup bulunmadığını kontrol edin.', yes: 'deep-sea-docs', no: 'license-check' },
    'deep-sea-docs': { type: 'info', title: 'Derin deniz deşarjı · zorunlu ölçümler ve belgeler', text: 'Derin deniz deşarjı konusu bulunan tesiste sediment ve atıksu ölçümleri ile Ek-3C belgeleri başvuru dosyasına eklenir.', items: ['Sediment ölçümü ve analizleri', 'Atıksu ölçümü ve analizleri', 'Ek-3C: Derin Deniz Deşarjı Teknik Bilgiler Listesi', 'Ek-3C: Derin Deniz Deşarjı Proje Onayı'], next: 'license-check', nextLabel: 'Lisans teknik uygunluğunu kontrol et' },
    'license-check': { type: 'question', title: 'Başvuruda çevre lisansı konusu var mı?', text: 'Teknik Uygunluk Raporu her izin konusu için istenmez; çevre lisansı konusu ve ilgili rapor formatına göre kontrol edin.', yes: 'tur-check', no: 'topic-return' },
    'tur-check': { type: 'question', title: 'Seçilen lisans konusu için Teknik Uygunluk Raporu (TUR) gerekiyor mu?', text: 'İlgili lisans konusunun Bakanlıkça yayımlanan teknik uygunluk rapor formatını ve başvuru şartlarını kontrol edin.', yes: 'tur-docs', no: 'topic-return' },
    'tur-docs': { type: 'info', title: 'Lisans konusuna göre Ek-3C belgeleri', text: 'Teknik Uygunluk Raporu ve diğer özel belgeler yalnızca ilgili lisans faaliyet türünün Ek-3C satırında istenir.', items: ['Geri kazanım (tehlikeli/tehlikesiz atık, atık yağ, bitkisel atık yağ, pil-akü, ÖTL, ambalaj ve maden atığı): Teknik Uygunluk Raporu', 'Atık yağ: ayrıca EPDK Madeni Yağ Lisansı', 'Atık yakma/birlikte yakma: Onaylı Deneme Yakması Planı ve Deneme Yakması Sonuç Raporu', 'Düzenli depolama: İzleme Raporları', 'Tehlikeli atık ara depolama ve tıbbi atık sterilizasyon: Teknik Uygunluk Raporu', 'Ambalaj atığı toplama-ayırma: Ambalaj Atığı Veri Giriş Sistemi İl Müdürlüğü Onay Yazısı', 'Tanker temizleme, hurda metal/ÖTA işleme, ÖTA geçici depolama, AEEE işleme ve PCB arındırma: Teknik Uygunluk Raporu', 'Gemi geri dönüşümü: ISO 30000 ve TS EN ISO 14001 belgeleri', 'Atık kabul tesisi: Faaliyet Raporu'], next: 'topic-return', nextLabel: 'Başvuru dosyasına dön' },
    'topic-return': { type: 'route-return', title: 'Kapsama bağlı belge kontrolü tamamlandı', text: 'Seçtiğiniz konu dallarındaki gerekli ekleri tamamlayıp başvuru dosyasına dönün.' },
    'final-submit': { type: 'info', title: 'Nihai izin/lisans başvurusu', text: 'Başvuruyu e-izin üzerinden gönderin ve kurum incelemesini takip edin. Eksiklik bildirimlerini tarihleriyle kaydedip yanıtlayın.', items: ['GFB’den itibaren 180 günlük başvuru süresini kaçırmayın.', 'Belgenin GFB tarihinden itibaren bir yıl dolmadan alınmasını izleyin.', 'Yeni izin/lisans belgesinin düzenlenme ve bitiş tarihini kaydedin.'], next: 'final-outcome', nextLabel: 'Başvuru sonucunu kontrol et' },
    'final-outcome': { type: 'question', title: 'Nihai çevre izin/lisans belgesi alındı mı?', text: 'Belge alındıysa bitiş tarihine göre yenileme yoluna geçiş planlanır.', yes: 'complete', no: 'final-fix' },
    'final-fix': { type: 'info', title: 'Kurum eksikliklerini giderin', text: 'Bildirimdeki eksikleri tamamlayın, gerekli belgeleri kuruma iletin ve başvuru durumunu tekrar kontrol edin.', next: 'final-outcome', nextLabel: 'Sonucu yeniden kontrol et' },
    complete: { type: 'info', title: 'İzin/lisans süreci tamamlandı', text: 'Yeni belgenin koşullarını ve geçerlilik tarihini kaydedin. Belge bitişinden önce yenileme takvimi başlatılır.', items: ['Belge geçerliliği beş yıldır.', 'Yenileme başvurusu bitişten en az 180 gün önce yapılır.', 'İl Müdürlüğü Uygunluk Yazısı başvurusu, yenileme başvuru son tarihinden en az iki ay önce yapılır.'], finish: true },

    'renewal-suitability': { type: 'question', title: 'Yenileme başvurusu için uygun İl Müdürlüğü Uygunluk Yazısı var mı?', text: 'Belge yenileme için uygunluk yazısı, başvuruda kullanılabilecek kapsamda ve geçerlilikte olmalıdır.', yes: 'renewal-change', no: 'renewal-suitability-apply' },
    'renewal-suitability-apply': { type: 'info', title: 'Yenileme için uygunluk yazısı başvurusu', text: 'Uygunluk yazısı sürecini, yenileme son başvuru tarihinden en az iki ay önce başlatın.', items: ['Yerinde inceleme ve varsa düzeltici faaliyetleri izleyin.', 'Düzenlenen yazının kapsamını ve geçerliliğini kontrol edin.', 'Uygunluk yazısını yenileme dosyasına ekleyin.'], next: 'renewal-change', nextLabel: 'Yenileme değerlendirmesine geç' },
    'renewal-change': { type: 'question', title: 'Mevcut izin/lisans konularında proses veya çalışma koşulu değişti mi?', text: 'Değişiklik yoksa yenileme GFB süreci uygulanmadan yürütülebilir. Değişiklik varsa GFB gerekliliğini ayrıca belirleyin.', yes: 'renewal-gfb', no: 'renewal-docs' },
    'renewal-gfb': { type: 'question', title: 'Değişiklik nedeniyle GFB süreci gerekiyor mu?', text: 'Değişikliğin türü ve büyüklüğünü ilgili maddeye göre değerlendirin; emin olunmayan durumda yetkili idare görüşü alın.', yes: 'gfb-docs', no: 'renewal-docs' },
    'renewal-docs': { type: 'info', title: 'Yenileme · zorunlu belge listesi', text: 'Yenileme başvurusu Ek-3C’deki konuya özgü bilgi, belge ve raporlara ek olarak temel yenileme evraklarını içerir. Başvuruda bulunan konuların zorunlu ölçüm ve raporları da ayrıca tamamlanır.', items: ['Ek-3C’de ilgili izin/lisans konusu için belirtilen bilgi, belge ve raporlar', 'İl Müdürlüğü Uygunluk Yazısı', 'İş akım şeması ve proses özeti', 'Kapasite raporu', 'ÇED Yönetmeliği kapsamındaki karar'], next: 'air-check', nextLabel: 'Konu bazlı zorunlu belgeleri kontrol et' },
    'renewal-submit': { type: 'info', title: 'Yenileme başvurusu ve süreleri', text: 'Yenileme başvurusu, mevcut belgenin bitişinden en az 180 takvim günü önce yapılmalıdır. Uygunluk yazısı başvurusu bu sürenin en az iki ay öncesindedir.', items: ['Proses değişikliği yoksa çevre izin/lisans yenilemesinde GFB aşaması uygulanmaz.', 'Değişiklik varsa GFB gerekliliğini ayrıca kontrol edin.', 'Kurum değerlendirmesi ve eksiklik yanıtlarını izleyin.'], next: 'renewal-outcome', nextLabel: 'Yenileme sonucunu kontrol et' },
    'renewal-outcome': { type: 'question', title: 'Yeni izin/lisans belgesi düzenlendi mi?', text: 'Belge düzenlendiyse yeni bitiş tarihini esas alarak sonraki yenileme dönemini planlayın.', yes: 'complete', no: 'renewal-fix' },
    'renewal-fix': { type: 'info', title: 'Yenileme eksikliklerini giderin', text: 'Kurumun bildirdiği eksikleri tamamlayıp yanıtlayın ve değerlendirme durumunu tekrar kontrol edin.', next: 'renewal-outcome', nextLabel: 'Sonucu yeniden kontrol et' },

    'change-happened': { type: 'question', title: 'Faaliyet yeri, konusu, yakıtı, kapasitesi veya prosesi değişti mi?', text: 'İzin belgesini etkileyebilecek değişiklikleri mevcut belgenin geçerlilik süresinden bağımsız olarak değerlendirin.', yes: 'change-gfb', no: 'no-change' },
    'change-gfb': { type: 'question', title: 'Bu değişiklik GFB sürecinden yeniden başlamayı gerektiriyor mu?', text: 'Değişikliğin niteliğine göre GFB gerekip gerekmediği belirlenmelidir.', yes: 'gfb-docs', no: 'change-application' },
    'change-application': { type: 'info', title: 'Değişikliğe bağlı yenileme başvurusu', text: 'GFB gerektirmeyen değişikliğe bağlı yenileme süreci değişikliği takiben 90 takvim günü içinde başlatılır.', items: ['İl uygunluk yazısı ve Ek-3C belgelerini kontrol edin.', 'Kapasite, proses ve ÇED kararındaki güncellemeleri ekleyin.', 'Başvuru ve kurum değerlendirme tarihlerini izleyin.'], next: 'change-outcome', nextLabel: 'Başvuru sonucuna geç' },
    'change-outcome': { type: 'question', title: 'Değişiklik başvurusu sonuçlandı mı?', text: 'Eksiklik varsa giderme ve yanıt sürecine dönün.', yes: 'complete', no: 'change-fix' },
    'change-fix': { type: 'info', title: 'Değişiklik başvurusu eksikleri', text: 'Kurum bildirimlerini tamamlayın ve başvurunun sonucunu tekrar kontrol edin.', next: 'change-outcome', nextLabel: 'Sonucu yeniden kontrol et' },
    'no-change': { type: 'info', title: 'Bu başlıkta işlem gerekmiyor', text: 'Yanıtlarınıza göre bu süreç kolunda yeni başvuru görünmüyor. Diğer izin/lisans, bildirim ve süre yükümlülüklerini ayrıca kontrol edin.', finish: true },

    'title-changed': { type: 'question', title: 'İşletmenin unvanı veya vergi numarası değişti mi?', text: 'Bu güncelleme normal yenileme ve ilk GFB başvurusundan ayrı takip edilir.', yes: 'title-update', no: 'no-change' },
    'title-update': { type: 'info', title: 'Unvan / vergi numarası güncellemesi', text: 'Ticaret sicili değişiklik tarihini esas alarak 90 takvim günlük başvuru süresini takip edin.', items: ['Yeni unvan veya vergi numarası bilgisini doğrulayın.', 'Ticaret sicilindeki değişiklik belgesini ve ilgili başvuru evrakını hazırlayın.', 'Güncelleme başvurusunu yapıp yeni belge kaydını kontrol edin.'], finish: true },
};

const routes = {
    initial: { title: 'İlk izin / lisans başvurusu', start: 'scope', stages: ['Kapsam', 'Uygunluk yazısı', 'GFB', 'Ölçüm ve raporlar', 'Nihai izin/lisans'] },
    renewal: { title: 'İzin / lisans yenileme', start: 'scope', stages: ['Kapsam', 'Uygunluk yazısı', 'Değişiklik kontrolü', 'Yenileme dosyası', 'Kurum değerlendirmesi'] },
    change: { title: 'Faaliyet / proses değişikliği', start: 'scope', stages: ['Kapsam', 'Değişiklik kontrolü', 'GFB kararı', 'Başvuru ve değerlendirme'] },
    title: { title: 'Unvan / vergi numarası güncellemesi', start: 'title-changed', stages: ['Değişiklik kontrolü', '90 günlük başvuru', 'Belge güncelleme'] },
};

const route = computed(() => routes[selectedRoute.value] || null);
const node = computed(() => nodes[currentNode.value] || null);
const currentLabel = computed(() => node.value?.title || 'Başlangıç');
const stepNumber = computed(() => history.value.length + 1);
const scopeChoice = ref('');
const pathItems = computed(() => [...history.value.map((item) => item.id), currentNode.value].map((id) => ({ id, label: nodes[id]?.title || '' })).filter((item) => item.label));

function start(key) {
    selectedRoute.value = key;
    history.value = [];
    scopeChoice.value = '';
    currentNode.value = routes[key].start;
}
function move(to) {
    if (!to) return;
    history.value.push({ id: currentNode.value, scopeChoice: scopeChoice.value });
    currentNode.value = to;
}
function answer(choice) {
    const next = node.value?.[choice];
    move(next);
}
function chooseScope(scope) {
    scopeChoice.value = scope;
    move(selectedRoute.value === 'initial' ? 'current-document' : selectedRoute.value === 'renewal' ? 'renewal-suitability' : 'change-happened');
}
function back() {
    if (!history.value.length) { selectedRoute.value = ''; currentNode.value = ''; return; }
    const previous = history.value.pop();
    currentNode.value = previous.id;
    scopeChoice.value = previous.scopeChoice;
}
function restart() { selectedRoute.value = ''; currentNode.value = ''; history.value = []; scopeChoice.value = ''; }
function printGuide() { window.print(); }
</script>

<template>
    <Head title="Çevre İzin ve Lisans Yol Haritası" />
    <div class="space-y-4">
        <header class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-[#1e293b]">
            <div><h1 class="text-xl font-extrabold text-slate-900 dark:text-white">Çevre İzin ve Lisans Yol Haritası</h1><p class="mt-1 max-w-3xl text-xs text-slate-500 dark:text-slate-400">Genel süreç şeması. Firma/kişi bilgisi girilmez, kayıt oluşturulmaz ve yanıtlar kaydedilmez.</p></div>
            <div class="flex gap-2"><button v-if="route" class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold hover:bg-slate-50 dark:border-slate-600 dark:hover:bg-slate-800" @click="printGuide">Yazdır / PDF</button><button v-if="route" class="rounded-lg border border-rose-300 px-3 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-50 dark:border-rose-500/40 dark:text-rose-300 dark:hover:bg-rose-500/10" @click="restart">Sıfırla</button></div>
        </header>

        <section v-if="!route" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-[#1e293b]">
            <div class="max-w-3xl"><p class="text-xs font-bold uppercase tracking-wider text-indigo-600 dark:text-indigo-300">Etkileşimli karar ağacı</p><h2 class="mt-1 text-lg font-extrabold text-slate-900 dark:text-white">Hangi sürecin akışını incelemek istiyorsunuz?</h2><p class="mt-2 text-sm text-slate-600 dark:text-slate-300">Bir akış seçin, ekrandaki sorulara Evet/Hayır yanıtları verin. Her adımda yapılacak başvuru, hazırlanacak belgeler ve süreler açıklanır.</p></div>
            <div class="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <button v-for="(item, key) in routes" :key="key" class="group rounded-xl border border-slate-200 bg-slate-50 p-4 text-left transition hover:border-indigo-400 hover:bg-indigo-50 dark:border-slate-700 dark:bg-slate-800/60 dark:hover:border-indigo-500 dark:hover:bg-indigo-500/10" @click="start(key)"><span class="flex h-9 w-9 items-center justify-center rounded-lg bg-indigo-100 text-lg font-bold text-indigo-700 dark:bg-indigo-500/15 dark:text-indigo-300">{{ key === 'initial' ? '1' : key === 'renewal' ? '2' : key === 'change' ? '3' : '4' }}</span><span class="mt-3 block text-sm font-bold text-slate-900 dark:text-white">{{ item.title }}</span><span class="mt-1 block text-xs text-slate-500">{{ item.stages.join(' → ') }}</span></button>
            </div>
        </section>

        <template v-else>
            <section class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-[#1e293b]"><div class="flex flex-wrap items-center justify-between gap-2"><div><p class="text-[10px] font-bold uppercase tracking-wider text-indigo-600 dark:text-indigo-300">Seçili akış</p><h2 class="font-extrabold text-slate-900 dark:text-white">{{ route.title }}</h2></div><button class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold dark:border-slate-600" @click="restart">Başka akış seç</button></div><div class="mt-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-5"><div v-for="(stage, index) in route.stages" :key="stage" :class="['flex items-center gap-2 rounded-lg px-3 py-2 text-xs font-semibold', index < Math.min(history.length, route.stages.length) ? 'bg-indigo-100 text-indigo-900 dark:bg-indigo-500/15 dark:text-indigo-200' : 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400']"><span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-white/70 text-[10px]">{{ index + 1 }}</span><span>{{ stage }}</span></div></div></section>

            <div class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_300px]">
                <main class="min-w-0 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-[#1e293b]">
                    <div class="flex flex-wrap items-center justify-between gap-2"><span class="text-xs font-bold uppercase tracking-wide text-slate-500">Adım {{ stepNumber }}</span><span v-if="scopeChoice" class="rounded-full bg-indigo-100 px-2.5 py-1 text-[10px] font-bold text-indigo-800 dark:bg-indigo-500/15 dark:text-indigo-200">{{ scopeChoice }} seçildi (yalnızca bu oturumda)</span></div>
                    <h2 class="mt-2 text-xl font-extrabold text-slate-900 dark:text-white">{{ node.title }}</h2><p class="mt-2 max-w-4xl text-sm leading-relaxed text-slate-600 dark:text-slate-300">{{ node.text }}</p>
                    <div v-if="node.type === 'question'" class="mt-6 grid gap-3 sm:grid-cols-2"><button class="rounded-xl border-2 border-emerald-300 bg-emerald-50 px-5 py-4 text-left transition hover:bg-emerald-100 dark:border-emerald-500/40 dark:bg-emerald-500/10 dark:hover:bg-emerald-500/20" @click="answer('yes')"><span class="block text-lg font-extrabold text-emerald-800 dark:text-emerald-300">Evet</span><span class="mt-1 block text-xs text-emerald-800/70 dark:text-emerald-200/70">Evet kolundaki aşamaya ilerle</span></button><button class="rounded-xl border-2 border-amber-300 bg-amber-50 px-5 py-4 text-left transition hover:bg-amber-100 dark:border-amber-500/40 dark:bg-amber-500/10 dark:hover:bg-amber-500/20" @click="answer('no')"><span class="block text-lg font-extrabold text-amber-800 dark:text-amber-300">Hayır</span><span class="mt-1 block text-xs text-amber-800/70 dark:text-amber-200/70">Hayır kolundaki aşamaya ilerle</span></button></div>
                    <div v-else-if="node.type === 'choice'" class="mt-6 grid gap-3 sm:grid-cols-2"><button v-for="option in node.options" :key="option.value" class="rounded-xl border-2 border-indigo-200 bg-indigo-50 px-5 py-4 text-left font-extrabold text-indigo-900 hover:border-indigo-400 dark:border-indigo-500/30 dark:bg-indigo-500/10 dark:text-indigo-200" @click="chooseScope(option.value)">{{ option.label }} kapsamında</button></div>
                    <div v-else-if="node.type === 'info'" class="mt-5"><ul v-if="node.items?.length" class="space-y-2 rounded-xl bg-slate-50 p-4 dark:bg-slate-800/70"><li v-for="item in node.items" :key="item" class="flex gap-2 text-sm text-slate-700 dark:text-slate-200"><span class="mt-0.5 text-indigo-600">•</span><span>{{ item }}</span></li></ul><div v-if="node.next" class="mt-4"><button class="rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-indigo-700" @click="move(node.next)">{{ node.nextLabel || 'Sonraki aşama' }} →</button></div><div v-else-if="node.finish" class="mt-4"><button class="rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-bold text-white" @click="restart">Başka bir akış seç</button></div></div>
                    <div v-else-if="node.type === 'route-choice'" class="mt-5 grid gap-2 sm:grid-cols-3"><button class="rounded-lg border border-indigo-200 bg-indigo-50 p-3 text-left text-sm font-bold text-indigo-900 dark:border-indigo-500/30 dark:bg-indigo-500/10 dark:text-indigo-200" @click="start('renewal')">Yenileme akışını aç →</button><button class="rounded-lg border border-indigo-200 bg-indigo-50 p-3 text-left text-sm font-bold text-indigo-900 dark:border-indigo-500/30 dark:bg-indigo-500/10 dark:text-indigo-200" @click="start('change')">Değişiklik akışını aç →</button><button class="rounded-lg border border-indigo-200 bg-indigo-50 p-3 text-left text-sm font-bold text-indigo-900 dark:border-indigo-500/30 dark:bg-indigo-500/10 dark:text-indigo-200" @click="start('title')">Unvan/VKN güncellemesini aç →</button></div>
                    <div v-else-if="node.type === 'route-return'" class="mt-5"><button class="rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-indigo-700" @click="move(selectedRoute === 'renewal' ? 'renewal-submit' : 'final-submit')">{{ selectedRoute === 'renewal' ? 'Yenileme başvurusuna dön' : 'Nihai başvuruya dön' }} →</button></div>
                    <div v-if="history.length" class="mt-5 border-t border-slate-200 pt-3 dark:border-slate-700"><button class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold hover:bg-slate-50 dark:border-slate-600 dark:hover:bg-slate-800" @click="back">← Önceki adıma dön</button></div>
                    <div class="mt-6 border-t border-slate-200 pt-3 text-[11px] text-slate-500 dark:border-slate-700">Bu akış genel bilgilendirme içindir. Tesis özelindeki kapsam ve güncel mevzuat hükümleri başvuru öncesinde ayrıca değerlendirilmelidir.</div>
                </main>
                <aside class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-[#1e293b]"><h3 class="font-bold text-slate-900 dark:text-white">İzlenen yol</h3><p class="mt-1 text-[11px] text-slate-500">Yanıtlarınız yalnızca bu ekranda geçici olarak kullanılır.</p><ol class="mt-4 space-y-3"><li v-for="(item, index) in pathItems" :key="`${item.id}-${index}`" class="relative flex gap-2 text-xs"><span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-indigo-100 text-[10px] font-bold text-indigo-800 dark:bg-indigo-500/15 dark:text-indigo-200">{{ index + 1 }}</span><span class="pt-0.5 text-slate-700 dark:text-slate-300">{{ item.label }}</span></li></ol><div class="mt-5 rounded-lg bg-slate-50 p-3 text-[11px] leading-relaxed text-slate-600 dark:bg-slate-800 dark:text-slate-300"><b>Hesaplanan önemli tarihler</b><ul class="mt-1 list-inside list-disc"><li>Yenileme başvurusu: belge bitişinden en az 180 gün önce.</li><li>Uygunluk yazısı başvurusu: yenileme başvuru tarihinden en az 2 ay önce.</li><li>GFB sonrası nihai başvuru: 180 gün içinde; belge alma süresi 1 yıl.</li><li>Unvan/VKN güncellemesi: 90 takvim günü.</li></ul></div><details class="mt-4 rounded-lg border border-slate-200 bg-white text-xs dark:border-slate-700 dark:bg-slate-800/70"><summary class="cursor-pointer select-none px-3 py-2.5 font-bold text-slate-800 marker:text-indigo-500 dark:text-slate-100">Ek-3A başvuru formunda istenenler</summary><div class="border-t border-slate-200 px-3 py-2.5 dark:border-slate-700"><ul class="list-inside list-disc space-y-1.5 text-slate-600 dark:text-slate-300"><li>Tesis/faaliyet adı, adresi, telefon, faks, web ve e-posta bilgileri</li><li>İl, ilçe, ada/parsel/pafta ve koordinat bilgileri</li><li>Vergi dairesi/numarası, SGK iş yeri sicil numarası, kayıtlı olunan oda ve oda numarası</li><li>Tesis sahibinin/yetkilisinin ve genel müdürünün T.C. kimlik numarası</li><li>NACE kodu, üretim konusu ve yıllık üretim kapasitesi</li><li>Toplam/kapalı alan, vardiya ve çalışan sayısı, günlük/yıllık çalışma süresi ve çalışma şekli</li><li>Tesisin bulunduğu bölge ve ÇED kararı/kapsam durumu</li></ul></div></details></aside>
            </div>
        </template>

        <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-[#1e293b] sm:p-5">
            <div class="flex flex-wrap items-end justify-between gap-2">
                <div><p class="text-[10px] font-bold uppercase tracking-wider text-indigo-600 dark:text-indigo-300">Genel görünüm</p><h2 class="mt-1 text-lg font-extrabold text-slate-900 dark:text-white">İzin ve lisans süreci · şema</h2></div>
                <p class="max-w-xl text-xs text-slate-500 dark:text-slate-400">Konuya bağlı dallar yalnızca ilgili izin/lisans konusu varsa izlenir.</p>
            </div>

            <div class="mt-4 space-y-4">
                <div class="rounded-xl border border-indigo-200 bg-indigo-50/70 p-3 dark:border-indigo-500/30 dark:bg-indigo-500/5 sm:p-4">
                    <h3 class="text-sm font-bold text-indigo-950 dark:text-indigo-200">İlk başvuru</h3>
                    <div class="mt-3 flex flex-col items-stretch gap-2 sm:flex-row sm:flex-wrap sm:items-center">
                        <div v-for="(step, index) in ['Kapsam ve izin konuları', 'İl Müdürlüğü Uygunluk Yazısı', 'Ek-3A formu + Ek-3B belgeleri', 'GFB başvurusu ve sonucu', 'Ek-3C konu belgeleri']" :key="step" class="flex min-w-0 items-center gap-2">
                            <div class="min-w-0 flex-1 rounded-lg border border-indigo-200 bg-white px-3 py-2 text-xs font-semibold text-slate-800 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100"><span class="mr-1.5 inline-flex h-5 w-5 items-center justify-center rounded-full bg-indigo-100 text-[10px] font-bold text-indigo-800 dark:bg-indigo-500/20 dark:text-indigo-200">{{ index + 1 }}</span>{{ step }}</div>
                            <span v-if="index < 4" class="hidden text-indigo-500 sm:inline" aria-hidden="true">→</span>
                            <span v-if="index < 4" class="text-center text-indigo-500 sm:hidden" aria-hidden="true">↓</span>
                        </div>
                        <div class="rounded-lg border border-emerald-300 bg-emerald-50 px-3 py-2 text-xs font-bold text-emerald-900 dark:border-emerald-500/40 dark:bg-emerald-500/10 dark:text-emerald-200">E-izin başvurusu → izin/lisans belgesi</div>
                    </div>
                    <div class="mt-3 border-t border-indigo-200 pt-3 dark:border-indigo-500/20">
                        <p class="mb-2 text-[10px] font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400">Ek-3C konu dalları</p>
                        <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-5">
                            <div class="rounded-lg border border-slate-200 bg-white p-2.5 text-xs dark:border-slate-700 dark:bg-slate-800"><b class="text-slate-900 dark:text-white">Hava emisyonu</b><p class="mt-1 text-slate-600 dark:text-slate-300">Emisyon ölçümü + rapor + VTR</p></div>
                            <div class="rounded-lg border border-slate-200 bg-white p-2.5 text-xs dark:border-slate-700 dark:bg-slate-800"><b class="text-slate-900 dark:text-white">Atıksu</b><p class="mt-1 text-slate-600 dark:text-slate-300">Atıksu analizi + teknik bilgiler + proje onayı/muafiyet</p></div>
                            <div class="rounded-lg border border-slate-200 bg-white p-2.5 text-xs dark:border-slate-700 dark:bg-slate-800"><b class="text-slate-900 dark:text-white">Gürültü</b><p class="mt-1 text-slate-600 dark:text-slate-300">Akustik ölçüm + akustik rapor</p></div>
                            <div class="rounded-lg border border-slate-200 bg-white p-2.5 text-xs dark:border-slate-700 dark:bg-slate-800"><b class="text-slate-900 dark:text-white">Derin deniz deşarjı</b><p class="mt-1 text-slate-600 dark:text-slate-300">Sediment + atıksu ölçümü + teknik bilgiler + proje onayı</p></div>
                            <div class="rounded-lg border border-slate-200 bg-white p-2.5 text-xs dark:border-slate-700 dark:bg-slate-800"><b class="text-slate-900 dark:text-white">Çevre lisansı</b><p class="mt-1 text-slate-600 dark:text-slate-300">Lisans faaliyet türüne özel Ek-3C rapor ve onayları</p></div>
                        </div>
                    </div>
                </div>

                <div class="rounded-xl border border-emerald-200 bg-emerald-50/60 p-3 dark:border-emerald-500/25 dark:bg-emerald-500/5 sm:p-4">
                    <h3 class="text-sm font-bold text-emerald-950 dark:text-emerald-200">Belge yenileme</h3>
                    <div class="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                        <div class="rounded-lg border border-emerald-200 bg-white p-2.5 text-xs dark:border-slate-700 dark:bg-slate-800"><b class="text-slate-900 dark:text-white">1 · Süreyi planla</b><p class="mt-1 text-slate-600 dark:text-slate-300">Bitişten en az 180 gün önce başvur; uygunluk yazısı için daha önce takvim oluştur.</p></div>
                        <div class="rounded-lg border border-emerald-200 bg-white p-2.5 text-xs dark:border-slate-700 dark:bg-slate-800"><b class="text-slate-900 dark:text-white">2 · Yenileme dosyası</b><p class="mt-1 text-slate-600 dark:text-slate-300">Ek-3C + İl Müdürlüğü Uygunluk Yazısı + iş akım şeması/proses özeti + kapasite raporu + ÇED kararı.</p></div>
                        <div class="rounded-lg border border-emerald-200 bg-white p-2.5 text-xs dark:border-slate-700 dark:bg-slate-800"><b class="text-slate-900 dark:text-white">3 · Konu dallarını kontrol et</b><p class="mt-1 text-slate-600 dark:text-slate-300">Hava, atıksu, gürültü, derin deniz deşarjı ve lisans için gereken ölçüm/raporları tamamla.</p></div>
                        <div class="rounded-lg border border-emerald-300 bg-emerald-50 p-2.5 text-xs dark:border-emerald-500/40 dark:bg-emerald-500/10"><b class="text-emerald-950 dark:text-emerald-200">4 · Başvur ve sonucu izle</b><p class="mt-1 text-emerald-900/80 dark:text-emerald-100/80">E-izin üzerinden yenileme başvurusu → kurum değerlendirmesi → yeni belge.</p></div>
                    </div>
                    <p class="mt-3 text-[11px] text-slate-600 dark:text-slate-400">Yeni izin/lisans konusu eklenmesi veya mevzuatta belirtilen bazı değişikliklerde süreç GFB aşamasından yeniden başlatılabilir.</p>
                </div>
            </div>
        </section>

        <p class="rounded-lg bg-amber-50 p-3 text-xs text-amber-900 dark:bg-amber-500/10 dark:text-amber-200">Mevzuattaki süre, başvuru koşulu ve belge listeleri değişebilir. Bu şema genel yol göstermeye yöneliktir; kesin başvuru öncesi güncel mevzuat ve idare duyuruları kontrol edilmelidir.</p>
    </div>
</template>

<style>
@media print {
    aside, header button, button { display: none !important; }
    body, main, main > div { background: #fff !important; color: #111827 !important; overflow: visible !important; }
    section { break-inside: avoid; box-shadow: none !important; }
}
</style>
