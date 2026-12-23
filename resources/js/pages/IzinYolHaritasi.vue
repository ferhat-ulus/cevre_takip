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
    'gfb-docs': { type: 'info', title: 'GFB başvurusu · zorunlu belge listesi', text: 'Başvuruda Ek-3A ve Ek-3B’de belirtilen temel bilgi ve belgeler sunulur. Konu ve tesis özelliklerine bağlı ekler ayrıca değerlendirilir.', items: ['Ek-3A bilgi ve belgeleri', 'Ek-3B bilgi ve belgeleri', 'Tesisin tabi olduğu izin/lisans konularının doğru seçildiğinin kontrolü'], next: 'gfb-additional-check', nextLabel: 'Konuya bağlı ek belge kontrolüne geç' },
    'gfb-additional-check': { type: 'question', title: 'GFB aşamasında konuya bağlı ilave belge gerekiyor mu?', text: 'Ek-3A/Ek-3B’ye ek olarak bu aşamada istenen konuya özgü belge veya rapor var mı? Nihai izin/lisans aşamasındaki konu kontrolleri GFB sonrasında ayrıca sorulur.', yes: 'gfb-doc-list', no: 'gfb-submit' },
    'gfb-doc-list': { type: 'info', title: 'GFB dosyasında tamamlanacaklar', text: 'Başvuruya geçmeden eksikleri kapatın. Eksik veya yanlış izin konusu seçimi başvurunun iadesine ve sürecin uygunluk yazısı aşamasına dönmesine neden olabilir.', items: ['Ek-3A ve Ek-3B bilgi ve belgeleri', 'İzin/lisans konusu ve kapsam kontrolü', 'Konuya bağlı ölçüm, analiz ve raporlar'], next: 'gfb-submit', nextLabel: 'Başvuru adımına geç' },
    'gfb-submit': { type: 'info', title: 'GFB başvurusu ve kurum değerlendirmesi', text: 'Başvuruyu e-izin üzerinden gönderin. Kurum değerlendirmesini, bildirimleri ve eksikliklerin tamamlanma tarihlerini izleyin.', items: ['Başvuru gönderim tarihini ve başvuru kaydını saklayın.', 'Eksiklik bildirilirse tamamlayıp kuruma iletin.', 'GFB düzenlenme tarihiyle birlikte sonraki yasal süreleri takip edin.'], next: 'gfb-outcome', nextLabel: 'Başvuru sonucunu değerlendir' },
    'gfb-outcome': { type: 'question', title: 'GFB düzenlendi mi?', text: 'GFB düzenlenmediyse eksiklik veya kurum inceleme adımına dönün.', yes: 'final-docs', no: 'gfb-fix' },
    'gfb-fix': { type: 'info', title: 'GFB eksikliklerini giderin', text: 'Kurumun bildirdiği eksiklikleri tamamlayın, yanıt tarihini kaydedin ve değerlendirme sonucunu tekrar kontrol edin.', next: 'gfb-outcome', nextLabel: 'Sonucu yeniden kontrol et' },
    'final-docs': { type: 'info', title: 'İzin/lisans başvurusu · zorunlu belge listesi', text: 'Nihai başvuruda Ek-3C’de ilgili izin/lisans konusu için belirtilen bilgi, belge ve raporlar sunulur. Konuya bağlı ek gereklilikler bir sonraki adımda ayrı ayrı kontrol edilir.', items: ['İlgili konuya ait Ek-3C bilgi ve belgeleri', 'Başvurudaki izin/lisans konularının tesise uygun olduğunun kontrolü', 'GFB tarihinden itibaren 180 günlük başvuru süresinin ve bir yıllık GFB süresinin takibi'], next: 'final-additional-check', nextLabel: 'Kapsama bağlı ilave belgeleri kontrol et' },
    'final-additional-check': { type: 'question', title: 'Kapsama veya izin konusuna bağlı ilave belge gerekiyor mu?', text: 'Hava, atıksu, gürültü, derin deniz deşarjı ve lisans konularını ayrı ayrı kontrol edeceksiniz. Tesise uymayan dallarda Hayır seçin.', yes: 'air-check', no: 'final-submit' },
    'air-check': { type: 'question', title: 'Hava emisyonu konusu var mı?', text: 'Tesisin başvurusunda hava emisyonu konusu bulunup bulunmadığını kontrol edin.', yes: 'emission-docs', no: 'wastewater-check' },
    'emission-docs': { type: 'info', title: 'Hava emisyonu · ölçüm ve raporlar', text: 'Hava emisyonu konusu varsa izne esas ölçüm ve rapor gerekliliğini tesisin kaynaklarına ve başvuru koşullarına göre kontrol edin.', items: ['Gerekiyorsa yetkili laboratuvar izne esas emisyon ölçümü', 'Gerekiyorsa izne esas emisyon ölçüm raporu', 'Ek-1/Ek-2 ve ilgili hüküm bakımından Valilik Tespit Raporu (VTR) gerekliliği'], next: 'vtr-check', nextLabel: 'VTR gerekliliğini kontrol et' },
    'vtr-check': { type: 'question', title: 'Bu hava emisyonu başvurusu için VTR gerekiyor mu?', text: 'VTR, GFB ve İl Müdürlüğü Uygunluk Yazısı’ndan ayrı bir rapordur. Örneğin Bakanlık açıklamasında Sanayi Kaynaklı Hava Kirliliğinin Kontrolü Yönetmeliği 8(c) kapsamındaki bazı Ek-1/Ek-2 faaliyetleri için belirtilir; tesis ve hüküm bazında doğrulayın.', yes: 'vtr-docs', no: 'wastewater-check' },
    'vtr-docs': { type: 'info', title: 'Valilik Tespit Raporu (VTR)', text: 'Gereklilik doğrulandıysa Valilik/İl Müdürlüğü yerinde tespit sürecini tamamlatın ve raporu izin dosyasına ekleyin.', items: ['Yerinde tespit için istenen bilgi ve belgeleri hazırlayın.', 'Valilik Tespit Raporunu temin edin.', 'Raporu e-izin başvurusunda ilgili alana yükleyin.'], next: 'wastewater-check', nextLabel: 'Atıksu konusunu kontrol et' },
    'wastewater-check': { type: 'question', title: 'Atıksu deşarjı konusu var mı?', text: 'Kanal bağlantısı, alıcı ortama deşarj ve tesisin çevre izin başvuru konusunu dikkate alarak seçim yapın.', yes: 'wastewater-docs', no: 'noise-check' },
    'wastewater-docs': { type: 'info', title: 'Atıksu · analiz ve teknik belgeler', text: 'Deşarj türü ve yetkili idarenin koşullarına uygun analiz, teknik bilgi ve bağlantı/deşarj belgelerini tamamlayın.', items: ['Gerekiyorsa yetkili laboratuvar atıksu analizleri', 'Atıksu deşarjına ilişkin teknik bilgiler ve arıtma tesisi bilgileri', 'Kanal bağlantı/deşarj görüşü, proje onayı veya muafiyet; uygulanıyorsa'], next: 'noise-check', nextLabel: 'Gürültü konusunu kontrol et' },
    'noise-check': { type: 'question', title: 'Çevresel gürültü konusu var mı?', text: 'Tesisin çevresel gürültü izin kapsamı ve kaynak/konum koşullarını kontrol edin.', yes: 'acoustic-docs', no: 'deep-sea-check' },
    'acoustic-docs': { type: 'info', title: 'Gürültü · akustik rapor ve ölçüm', text: 'Çevresel gürültü konusu varsa başvuru şartlarına göre akustik rapor ve gerekli ölçümleri tamamlayın.', items: ['Gürültü kaynakları ve alıcı noktaların değerlendirilmesi', 'Gerekiyorsa yetkili kuruluşça çevresel gürültü ölçümü', 'Başvuruya uygun akustik rapor'], next: 'deep-sea-check', nextLabel: 'Derin deniz deşarjını kontrol et' },
    'deep-sea-check': { type: 'question', title: 'Derin deniz deşarjı konusu var mı?', text: 'Tesisin başvuru kapsamında derin deniz deşarjı bulunup bulunmadığını kontrol edin.', yes: 'deep-sea-docs', no: 'license-check' },
    'deep-sea-docs': { type: 'info', title: 'Derin deniz deşarjı · teknik belgeler', text: 'Deşarj projesi, alıcı ortam ve yetkili idare koşullarına göre istenen teknik belgeleri ve analizleri tamamlayın.', items: ['Gerekiyorsa derin deniz deşarjı proje/teknik bilgileri', 'Gerekiyorsa atıksu ve alıcı ortam analizleri', 'Yetkili idarenin istediği görüş, onay ve ekler'], next: 'license-check', nextLabel: 'Lisans teknik uygunluğunu kontrol et' },
    'license-check': { type: 'question', title: 'Başvuruda çevre lisansı konusu var mı?', text: 'Teknik Uygunluk Raporu her izin konusu için istenmez; çevre lisansı konusu ve ilgili rapor formatına göre kontrol edin.', yes: 'tur-check', no: 'topic-return' },
    'tur-check': { type: 'question', title: 'Seçilen lisans konusu için Teknik Uygunluk Raporu (TUR) gerekiyor mu?', text: 'İlgili lisans konusunun Bakanlıkça yayımlanan teknik uygunluk rapor formatını ve başvuru şartlarını kontrol edin.', yes: 'tur-docs', no: 'topic-return' },
    'tur-docs': { type: 'info', title: 'Teknik Uygunluk Raporu (TUR)', text: 'Lisans konusuna özel teknik uygunluk raporunu yayımlanmış formata göre hazırlayın ve başvuru dosyasına ekleyin.', items: ['Lisans konusuna ait güncel rapor formatını kullanın.', 'Tesisin proje, şartname ve teknik şartlarını raporda doğrulayın.', 'Raporu Ek-3C ve diğer lisans belgeleriyle birlikte sunun.'], next: 'topic-return', nextLabel: 'Başvuru dosyasına dön' },
    'topic-return': { type: 'route-return', title: 'Kapsama bağlı belge kontrolü tamamlandı', text: 'Seçtiğiniz konu dallarındaki gerekli ekleri tamamlayıp başvuru dosyasına dönün.' },
    'final-submit': { type: 'info', title: 'Nihai izin/lisans başvurusu', text: 'Başvuruyu e-izin üzerinden gönderin ve kurum incelemesini takip edin. Eksiklik bildirimlerini tarihleriyle kaydedip yanıtlayın.', items: ['GFB’den itibaren 180 günlük başvuru süresini kaçırmayın.', 'Belgenin GFB tarihinden itibaren bir yıl dolmadan alınmasını izleyin.', 'Yeni izin/lisans belgesinin düzenlenme ve bitiş tarihini kaydedin.'], next: 'final-outcome', nextLabel: 'Başvuru sonucunu kontrol et' },
    'final-outcome': { type: 'question', title: 'Nihai çevre izin/lisans belgesi alındı mı?', text: 'Belge alındıysa bitiş tarihine göre yenileme yoluna geçiş planlanır.', yes: 'complete', no: 'final-fix' },
    'final-fix': { type: 'info', title: 'Kurum eksikliklerini giderin', text: 'Bildirimdeki eksikleri tamamlayın, gerekli belgeleri kuruma iletin ve başvuru durumunu tekrar kontrol edin.', next: 'final-outcome', nextLabel: 'Sonucu yeniden kontrol et' },
    complete: { type: 'info', title: 'İzin/lisans süreci tamamlandı', text: 'Yeni belgenin koşullarını ve geçerlilik tarihini kaydedin. Belge bitişinden önce yenileme takvimi başlatılır.', items: ['Belge geçerliliği beş yıldır.', 'Yenileme başvurusu bitişten en az 180 gün önce yapılır.', 'İl Müdürlüğü Uygunluk Yazısı başvurusu, yenileme başvuru son tarihinden en az iki ay önce yapılır.'], finish: true },

    'renewal-suitability': { type: 'question', title: 'Yenileme başvurusu için uygun İl Müdürlüğü Uygunluk Yazısı var mı?', text: 'Belge yenileme için uygunluk yazısı, başvuruda kullanılabilecek kapsamda ve geçerlilikte olmalıdır.', yes: 'renewal-change', no: 'renewal-suitability-apply' },
    'renewal-suitability-apply': { type: 'info', title: 'Yenileme için uygunluk yazısı başvurusu', text: 'Uygunluk yazısı sürecini, yenileme son başvuru tarihinden en az iki ay önce başlatın.', items: ['Yerinde inceleme ve varsa düzeltici faaliyetleri izleyin.', 'Düzenlenen yazının kapsamını ve geçerliliğini kontrol edin.', 'Uygunluk yazısını yenileme dosyasına ekleyin.'], next: 'renewal-change', nextLabel: 'Yenileme değerlendirmesine geç' },
    'renewal-change': { type: 'question', title: 'Mevcut izin/lisans konularında proses veya çalışma koşulu değişti mi?', text: 'Değişiklik yoksa yenileme GFB süreci uygulanmadan yürütülebilir. Değişiklik varsa GFB gerekliliğini ayrıca belirleyin.', yes: 'renewal-gfb', no: 'renewal-docs' },
    'renewal-gfb': { type: 'question', title: 'Değişiklik nedeniyle GFB süreci gerekiyor mu?', text: 'Değişikliğin türü ve büyüklüğünü ilgili maddeye göre değerlendirin; emin olunmayan durumda yetkili idare görüşü alın.', yes: 'gfb-docs', no: 'renewal-docs' },
    'renewal-docs': { type: 'info', title: 'Yenileme · zorunlu belge listesi', text: 'Yenileme başvurusu Ek-3C’deki konuya özgü bilgi, belge ve raporlara ek olarak temel yenileme evraklarını içerir.', items: ['Ek-3C’de ilgili izin/lisans konusu için belirtilen bilgi, belge ve raporlar', 'İl Müdürlüğü Uygunluk Yazısı', 'İş akım şeması ve proses özeti', 'Kapasite raporu', 'ÇED Yönetmeliği kapsamındaki karar'], next: 'renewal-additional-check', nextLabel: 'Kapsama bağlı ilave belgeleri kontrol et' },
    'renewal-additional-check': { type: 'question', title: 'Yenileme kapsamına veya izin konusuna bağlı ilave belge gerekiyor mu?', text: 'Hava, atıksu, gürültü, derin deniz deşarjı ve lisans konularını ayrı ayrı kontrol edin. Tesise uymayan dallarda Hayır seçin.', yes: 'air-check', no: 'renewal-submit' },
    'renewal-checklist': { type: 'info', title: 'Yenileme dosyası kontrol listesi', text: 'Belge bitiş tarihine göre iki ayrı son tarihi planlayın: uygunluk yazısı ve yenileme başvurusu.', items: ['Ek-3C bilgi, belge ve raporları', 'İl Müdürlüğü Uygunluk Yazısı', 'İş akım şeması, proses özeti, kapasite raporu ve ÇED kararı', 'Gerekli ölçüm/analiz, VTR ve lisans konusu varsa TUR'], next: 'renewal-submit', nextLabel: 'Yenileme başvurusuna geç' },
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
                <aside class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-[#1e293b]"><h3 class="font-bold text-slate-900 dark:text-white">İzlenen yol</h3><p class="mt-1 text-[11px] text-slate-500">Yanıtlarınız yalnızca bu ekranda geçici olarak kullanılır.</p><ol class="mt-4 space-y-3"><li v-for="(item, index) in pathItems" :key="`${item.id}-${index}`" class="relative flex gap-2 text-xs"><span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-indigo-100 text-[10px] font-bold text-indigo-800 dark:bg-indigo-500/15 dark:text-indigo-200">{{ index + 1 }}</span><span class="pt-0.5 text-slate-700 dark:text-slate-300">{{ item.label }}</span></li></ol><div class="mt-5 rounded-lg bg-slate-50 p-3 text-[11px] leading-relaxed text-slate-600 dark:bg-slate-800 dark:text-slate-300"><b>Hesaplanan önemli tarihler</b><ul class="mt-1 list-inside list-disc"><li>Yenileme başvurusu: belge bitişinden en az 180 gün önce.</li><li>Uygunluk yazısı başvurusu: yenileme başvuru tarihinden en az 2 ay önce.</li><li>GFB sonrası nihai başvuru: 180 gün içinde; belge alma süresi 1 yıl.</li><li>Unvan/VKN güncellemesi: 90 takvim günü.</li></ul></div></aside>
            </div>
        </template>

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
