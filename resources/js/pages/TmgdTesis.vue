<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import PlatformLayout from '@/layouts/PlatformLayout.vue';

defineOptions({ layout: PlatformLayout });
const props = defineProps({ facility: Object, obligations: Array, visits: Array, isCoordinator: Boolean, selectedYear: Number, years: Array, consultants: Array });
const entries = ref(Object.fromEntries(props.obligations.map(item => [item.key, { state: item.state || '', record_date: item.record_date || '', note: item.note || '' }])));
const saving = ref(false);
const notice = ref('');
const error = ref('');
const visitForm = ref({ visited_at: '', visit_note: '' });
const facilityForm = ref({ name: props.facility.name, address: props.facility.address || '', consultant_user_id: props.facility.consultant_user_id || '' });
const visitSaving = ref(false);
const confirmationEdits = ref({});
const statusText = value => ({ suitable: 'Uygun', unsuitable: 'Uygun değil', done: 'Tamamlandı', pending: 'Tamamlanmadı', overdue: 'Süresi geçti', late_confirmed: 'Süresinden sonra onaylandı', confirmed: 'Onaylandı', missing: 'Bilgi girilmedi', critical: '30 gün içinde yenilenecek', soon: '60 gün içinde yenilenecek', ok: 'Güncel' }[value] || value);
const statusClass = value => ({ overdue: 'bg-rose-100 text-rose-800 dark:bg-rose-500/15 dark:text-rose-300', late_confirmed: 'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300', critical: 'bg-rose-100 text-rose-800 dark:bg-rose-500/15 dark:text-rose-300', soon: 'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300', ok: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300', suitable: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300', unsuitable: 'bg-rose-100 text-rose-800 dark:bg-rose-500/15 dark:text-rose-300', done: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300' }[value] || 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-200');
async function send(url, method, body) {
    const response = await fetch(url, { method, headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' }, body: JSON.stringify(body) });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(data.message || Object.values(data.errors || {})[0]?.[0] || 'İşlem tamamlanamadı.');
    return data;
}
async function saveEntries() {
    saving.value = true; error.value = ''; notice.value = '';
    try { await send(`/api/tmgd/tesisler/${props.facility.id}/yukumlulukler`, 'PUT', { year: props.selectedYear, entries: entries.value }); notice.value = 'Yükümlülük bilgileri kaydedildi.'; router.reload({ only: ['obligations'] }); }
    catch (e) { error.value = e.message; } finally { saving.value = false; }
}
async function saveFacility() {
    error.value = ''; notice.value = '';
    try { await send(`/api/tmgd/tesisler/${props.facility.id}`, 'PUT', facilityForm.value); notice.value = 'Tesis ve danışman bilgisi güncellendi.'; router.reload({ only: ['facility'] }); }
    catch (e) { error.value = e.message; }
}
async function addVisit() {
    visitSaving.value = true; error.value = ''; notice.value = '';
    try { await send(`/api/tmgd/tesisler/${props.facility.id}/ziyaretler`, 'POST', visitForm.value); visitForm.value = { visited_at: '', visit_note: '' }; notice.value = 'Ziyaret kaydedildi. İşletme onayı için 15 günlük süre başladı.'; router.reload({ only: ['visits'] }); }
    catch (e) { error.value = e.message; } finally { visitSaving.value = false; }
}
function visitEdit(visit) { if (!confirmationEdits.value[visit.id]) confirmationEdits.value[visit.id] = { confirmation_status: visit.confirmation_status === 'overdue' ? 'pending' : visit.confirmation_status, confirming_contact: visit.confirming_contact || '', confirmation_note: visit.confirmation_note || '' }; return confirmationEdits.value[visit.id]; }
async function saveVisit(visit) {
    error.value = ''; notice.value = '';
    try { await send(`/api/tmgd/ziyaretler/${visit.id}/onay`, 'PATCH', visitEdit(visit)); notice.value = 'Ziyaret onay durumu kaydedildi.'; router.reload({ only: ['visits'] }); }
    catch (e) { error.value = e.message; }
}
const dateLabel = value => value ? new Intl.DateTimeFormat('tr-TR', { dateStyle: 'medium' }).format(new Date(`${value}T12:00:00`)) : '—';
</script>

<template>
    <Head :title="facility.name" />
    <div class="space-y-5">
        <div class="flex flex-wrap items-start justify-between gap-3"><div><Link href="/tmgd-takip" class="text-sm font-semibold text-indigo-600 dark:text-indigo-300">← TMGD tesisleri</Link><h1 class="mt-2 text-xl font-extrabold text-slate-900 dark:text-white">{{ facility.name }}</h1><p class="mt-1 text-sm text-slate-500">Danışman: {{ facility.consultant || 'Atanmamış' }}</p></div><select :value="selectedYear" class="rounded-lg border border-slate-300 bg-white px-3 py-2 dark:border-slate-600 dark:bg-slate-800" @change="router.get(`/tmgd-takip/tesis/${facility.id}`, { year: $event.target.value }, { preserveState: true })"><option v-for="year in years" :key="year" :value="year">{{ year }} raporu</option></select></div>
        <p v-if="notice" class="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800 dark:bg-emerald-500/10 dark:text-emerald-300">{{ notice }}</p><p v-if="error" class="rounded-lg bg-rose-50 p-3 text-sm text-rose-800 dark:bg-rose-500/10 dark:text-rose-300">{{ error }}</p>
        <section v-if="isCoordinator" class="grid gap-2 rounded-xl border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-[1fr_1fr_1fr_auto] dark:border-slate-700 dark:bg-[#1e293b]"><input v-model="facilityForm.name" aria-label="Tesis unvanı" class="rounded-lg border px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800"><input v-model="facilityForm.address" aria-label="Adres" placeholder="Adres (isteğe bağlı)" class="rounded-lg border px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800"><select v-model="facilityForm.consultant_user_id" aria-label="Danışman" class="rounded-lg border px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800"><option value="">Danışman seçin</option><option v-for="person in consultants" :key="person.id" :value="person.id">{{ person.name }}</option></select><button class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold dark:border-slate-600" @click="saveFacility">Atamayı kaydet</button></section>
        <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-[#1e293b]"><div class="mb-4"><h2 class="font-bold text-slate-900 dark:text-white">Yükümlülük kontrolü</h2><p class="text-xs text-slate-500">Tarih alanlarında son geçerlilik veya kayıt tarihini girin. Eğitim takibi iki yıllık, faaliyet raporu son günü 30 Nisan’dır.</p></div>
            <div class="space-y-3"><article v-for="item in obligations" :key="item.key" class="rounded-lg border border-slate-200 p-3 dark:border-slate-700"><div class="flex flex-wrap items-start justify-between gap-2"><div class="min-w-0 flex-1"><h3 class="text-sm font-semibold text-slate-900 dark:text-white">{{ item.label }}</h3><p class="mt-1 text-xs text-slate-500">{{ item.type === 'training' ? 'Son eğitim tarihi · 2 yıl sonra yenilenir' : item.type === 'annual' ? `${selectedYear} faaliyet raporu · son tarih 30 Nisan` : item.type === 'date' ? 'Geçerlilik bitiş tarihi' : 'Durum' }} <span v-if="item.due_date">· {{ dateLabel(item.due_date) }}</span></p></div><span :class="['rounded-full px-2 py-1 text-[11px] font-semibold', statusClass(item.status)]">{{ statusText(item.status) }}</span></div>
                <div class="mt-3 grid gap-2 sm:grid-cols-[minmax(150px,220px)_minmax(180px,1fr)]"><template v-if="item.type === 'suitability'"><select v-model="entries[item.key].state" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800"><option value="">Seçin</option><option value="suitable">Uygun</option><option value="unsuitable">Uygun değil</option></select></template><template v-else-if="item.type === 'annual'"><select v-model="entries[item.key].state" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800"><option value="pending">Tamamlanmadı</option><option value="done">Tamamlandı</option></select><input v-if="entries[item.key].state === 'done'" v-model="entries[item.key].record_date" type="date" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800"></template><input v-else v-model="entries[item.key].record_date" type="date" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800"><input v-model="entries[item.key].note" type="text" maxlength="500" placeholder="Not (isteğe bağlı)" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800"></div>
            </article></div><div class="mt-4 flex justify-end"><button class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50" :disabled="saving" @click="saveEntries">{{ saving ? 'Kaydediliyor…' : 'Kontrolleri kaydet' }}</button></div>
        </section>
        <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-[#1e293b]"><h2 class="font-bold text-slate-900 dark:text-white">Gerçekleşen ziyaretler</h2><p class="mt-1 text-xs text-slate-500">Ziyareti gerçekleştiği tarihte kaydedin. İşletme yetkilisi onayı için 15 gün süre tanınır.</p><form class="mt-4 grid gap-2 sm:grid-cols-[220px_1fr_auto]" @submit.prevent="addVisit"><input v-model="visitForm.visited_at" required type="date" :max="new Date().toISOString().slice(0,10)" class="rounded-lg border border-slate-300 bg-white px-3 py-2 dark:border-slate-600 dark:bg-slate-800"><input v-model="visitForm.visit_note" maxlength="1000" placeholder="Ziyaret notu (isteğe bağlı)" class="rounded-lg border border-slate-300 bg-white px-3 py-2 dark:border-slate-600 dark:bg-slate-800"><button class="rounded-lg bg-indigo-600 px-4 py-2 font-semibold text-white">Ziyareti ekle</button></form>
            <div v-if="visits.length" class="mt-4 space-y-3"><article v-for="visit in visits" :key="visit.id" class="rounded-lg border border-slate-200 p-3 dark:border-slate-700"><div class="flex flex-wrap justify-between gap-2"><div><p class="text-sm font-semibold dark:text-white">{{ dateLabel(visit.visited_at) }} <span class="font-normal text-slate-500">· {{ visit.advisor || 'Danışman' }}</span></p><p class="mt-1 text-xs text-slate-500">Onay son günü: {{ dateLabel(visit.confirmation_due) }} <span v-if="visit.visit_note">· {{ visit.visit_note }}</span></p></div><span :class="['h-fit rounded-full px-2 py-1 text-[11px] font-semibold', statusClass(visit.confirmation_status)]">{{ statusText(visit.confirmation_status) }}</span></div><div class="mt-3 grid gap-2 sm:grid-cols-3"><select v-model="visitEdit(visit).confirmation_status" class="rounded-lg border px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800"><option value="pending">Onay bekliyor</option><option value="confirmed">İşletme onayladı</option><option value="not_confirmed">Onay alınamadı / itiraz</option></select><input v-if="visitEdit(visit).confirmation_status === 'confirmed'" v-model="visitEdit(visit).confirming_contact" placeholder="Onay veren yetkili" class="rounded-lg border px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800"><input v-if="visitEdit(visit).confirmation_status === 'not_confirmed'" v-model="visitEdit(visit).confirmation_note" placeholder="Açıklama" class="rounded-lg border px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800"><button class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold dark:border-slate-600" @click="saveVisit(visit)">Onay durumunu kaydet</button></div><p v-if="visit.confirmation_date" class="mt-2 text-xs text-emerald-700 dark:text-emerald-300">{{ dateLabel(visit.confirmation_date) }} tarihinde {{ visit.confirming_contact }} tarafından onaylandı.</p><p v-if="visit.confirmation_note" class="mt-2 text-xs text-slate-500">Açıklama: {{ visit.confirmation_note }}</p></article></div><p v-else class="mt-4 text-sm text-slate-500">Henüz ziyaret kaydı yok.</p>
        </section>
    </div>
</template>
