<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import PlatformLayout from '@/layouts/PlatformLayout.vue';
import NameChangeConfirmation from '@/components/NameChangeConfirmation.vue';

defineOptions({ layout: PlatformLayout });
const props = defineProps({ facilities: Array, isCoordinator: Boolean, coordinatorAssigned: Boolean, consultants: Array, handoverSources: Array, years: Array, selectedYear: Number, selectedStatus: String, activeCount: Number, archivedCount: Number, handoverHistory: Array, missingEdevletCount: Number, missingEdevletVisits: Array, nameChangeRequests: { type: Array, default: () => [] } });
const consultantFilter = ref('all');
const modal = ref(false);
const saving = ref(false);
const error = ref('');
const form = ref({ name: '', address: '', consultant_user_id: '', contract_date: '', started_at: '' });
const handoverModal = ref(false);
const handoverSaving = ref(false);
const handoverError = ref('');
const handoverForm = ref({ from_user_id: '', to_user_id: '', facility_ids: [], reason: '' });
const reviewingNameChangeId = ref(null);
const pendingNameChange = ref(null);
const nameChangeError = ref('');
const sourceFacilities = computed(() => props.facilities.filter(item => String(item.consultant_user_id || '') === String(handoverForm.value.from_user_id)));
const visible = computed(() => props.facilities.filter(item => consultantFilter.value === 'all'
    || (consultantFilter.value === 'unassigned' ? !item.consultant_user_id : String(item.consultant_user_id || '') === consultantFilter.value)));
const formatDateTime = value => value ? new Intl.DateTimeFormat('tr-TR', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value)) : '—';
const yearForFacility = facility => facility.started_at
    ? Math.min(Number(props.years.at(-1) || props.selectedYear), Math.max(Number(props.selectedYear), Number(String(facility.started_at).slice(0, 4))))
    : props.selectedYear;
async function createFacility() {
    error.value = '';
    saving.value = true;
    try {
        const response = await fetch('/api/tmgd/tesisler', { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' }, body: JSON.stringify(form.value) });
        const data = await response.json();
        if (!response.ok) throw new Error(data.message || Object.values(data.errors || {})[0]?.[0] || 'Tesis kaydedilemedi.');
        modal.value = false;
        form.value = { name: '', address: '', consultant_user_id: '', contract_date: '', started_at: '' };
        router.visit(`/tmgd-takip/tesis/${data.id}`);
    } catch (e) { error.value = e.message; }
    finally { saving.value = false; }
}
function openHandover() { handoverForm.value = { from_user_id: '', to_user_id: '', facility_ids: [], reason: '' }; handoverError.value = ''; handoverModal.value = true; }
function toggleFacility(id) { handoverForm.value.facility_ids = handoverForm.value.facility_ids.includes(id) ? handoverForm.value.facility_ids.filter(value => value !== id) : [...handoverForm.value.facility_ids, id]; }
async function submitHandover() {
    handoverError.value = ''; handoverSaving.value = true;
    try {
        const response = await fetch('/api/tmgd/danisman-devri', { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' }, body: JSON.stringify({ ...handoverForm.value, from_user_id: Number(handoverForm.value.from_user_id), to_user_id: handoverForm.value.to_user_id ? Number(handoverForm.value.to_user_id) : null }) });
        const data = await response.json();
        if (!response.ok) throw new Error(data.message || Object.values(data.errors || {})[0]?.[0] || 'Devir tamamlanamadı.');
        handoverModal.value = false; router.visit('/tmgd-takip');
    } catch (e) { handoverError.value = e.message; } finally { handoverSaving.value = false; }
}
function decideNameChange(change, decision) {
    nameChangeError.value = '';
    pendingNameChange.value = { change, decision };
}
async function confirmNameChange() {
    if (!pendingNameChange.value || reviewingNameChangeId.value !== null) return;
    const { change, decision } = pendingNameChange.value;
    reviewingNameChangeId.value = change.id;
    try {
        const response = await fetch(`/api/tmgd/unvan-talepleri/${change.id}/${decision}`, { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' } });
        const data = await response.json();
        if (!response.ok) throw new Error(data.message || data.error || 'Talep sonuçlandırılamadı.');
        pendingNameChange.value = null;
        router.reload({ only: ['facilities', 'nameChangeRequests'] });
    } catch (e) { nameChangeError.value = e.message; } finally { reviewingNameChangeId.value = null; }
}
</script>

<template>
    <Head title="TMGD Takip" />
    <NameChangeConfirmation :pending="pendingNameChange" :busy="reviewingNameChangeId !== null" :error="nameChangeError"
                            @cancel="pendingNameChange = null" @confirm="confirmNameChange" />
    <div class="space-y-5">
        <section class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-[#1e293b]">
            <div><h1 class="text-xl font-extrabold text-slate-900 dark:text-white">TMGD Takip</h1><p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Tesis yükümlülükleri, ziyaret tarihleri ve işletme onayları.</p></div>
            <div class="flex flex-wrap gap-2">
                <select :value="selectedYear" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800" @change="router.get('/tmgd-takip', { status: selectedStatus, year: $event.target.value }, { preserveState: true })"><option v-for="year in years" :key="year" :value="year">{{ year }} raporu</option></select>
                <a :href="`/tmgd-takip/rapor.pdf?year=${selectedYear}`" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold hover:bg-slate-50 dark:border-slate-600 dark:hover:bg-slate-700">PDF rapor</a>
                <Link href="/tmgd-takip/takvim" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold hover:bg-slate-50 dark:border-slate-600 dark:hover:bg-slate-700">Ziyaret takvimi</Link>
                <button v-if="isCoordinator && selectedStatus === 'active'" class="rounded-lg border border-indigo-300 px-3 py-2 text-sm font-semibold text-indigo-700 dark:border-indigo-500/40 dark:text-indigo-300" @click="openHandover">Danışman devri</button>
                <button v-if="isCoordinator" class="rounded-lg bg-indigo-600 px-3 py-2 text-sm font-semibold text-white hover:bg-indigo-700" @click="modal = true">+ Tesis ekle</button>
            </div>
        </section>
        <p v-if="isCoordinator && !coordinatorAssigned" class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">TMGD koordinatörü henüz seçilmedi. Kullanıcılar ve Erişimler bölümünde bir kullanıcıya TMGD Takip erişimi verip rolünü “Koordinatör” olarak belirleyin.</p>
        <section v-if="isCoordinator && nameChangeRequests.length" class="rounded-xl border border-amber-300 bg-amber-50 p-4 dark:border-amber-700 dark:bg-amber-950/30"><div class="mb-3 flex items-center justify-between gap-3"><h2 class="font-bold text-amber-900 dark:text-amber-200">TMGD tesis unvanı değişikliği onayları</h2><span class="rounded-full bg-amber-200 px-2.5 py-1 text-xs font-bold text-amber-900 dark:bg-amber-900 dark:text-amber-200">{{ nameChangeRequests.length }} bekleyen</span></div><div class="space-y-2"><article v-for="change in nameChangeRequests" :key="change.id" class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-200 bg-white p-3 dark:border-amber-800 dark:bg-slate-900/60"><div class="min-w-0 text-sm"><p class="font-semibold text-slate-800 dark:text-slate-100">{{ change.current_name }} <span class="text-slate-400">→</span> {{ change.proposed_name }}</p><p class="mt-1 text-xs text-slate-500">Talep eden: {{ change.requester }}<span v-if="change.reason"> · {{ change.reason }}</span></p></div><div class="flex gap-2"><button :disabled="reviewingNameChangeId === change.id" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white disabled:opacity-50" @click="decideNameChange(change, 'approve')">Onayla</button><button :disabled="reviewingNameChangeId === change.id" class="rounded-lg bg-rose-600 px-3 py-1.5 text-xs font-semibold text-white disabled:opacity-50" @click="decideNameChange(change, 'reject')">Reddet</button></div></article></div></section>
        <section v-if="missingEdevletCount" class="rounded-xl border border-amber-300 bg-amber-50 p-4 dark:border-amber-700 dark:bg-amber-500/10"><h2 class="font-bold text-amber-900 dark:text-amber-200">e-Devlet bildirimi yapılmamış ziyaretler · {{ missingEdevletCount }}</h2><p class="mt-1 text-xs text-amber-800 dark:text-amber-300">İşaretlenmeyen ziyaretler aşağıda listeleniyor. Bu ana ekranda yalnızca size atanmış tesisler gösterilir.</p><div class="mt-3 grid gap-2 md:grid-cols-2"><Link v-for="visit in missingEdevletVisits" :key="visit.id" :href="`/tmgd-takip/tesis/${visit.facility_id}`" class="flex flex-wrap justify-between gap-2 rounded-lg border border-amber-200 bg-white px-3 py-2 text-sm hover:bg-amber-100 dark:border-amber-800 dark:bg-slate-900/50 dark:hover:bg-slate-800"><span class="font-semibold text-slate-800 dark:text-slate-100">{{ visit.facility }}</span><span class="text-amber-800 dark:text-amber-200">{{ new Intl.DateTimeFormat('tr-TR', { dateStyle: 'medium' }).format(new Date(`${visit.visited_at}T12:00:00`)) }} · {{ visit.advisor || 'Danışman' }}</span></Link></div><p v-if="missingEdevletCount > missingEdevletVisits.length" class="mt-2 text-xs text-amber-800 dark:text-amber-300">Son 12 kayıt gösteriliyor.</p></section>
        <div class="flex flex-wrap gap-2"><Link :href="`/tmgd-takip?status=active&year=${selectedYear}`" :class="['rounded-lg px-3 py-2 text-sm font-semibold', selectedStatus === 'active' ? 'bg-indigo-600 text-white' : 'border border-slate-300 dark:border-slate-600']">Aktif tesisler · {{ activeCount }}</Link><Link :href="`/tmgd-takip?status=archived&year=${selectedYear}`" :class="['rounded-lg px-3 py-2 text-sm font-semibold', selectedStatus === 'archived' ? 'bg-indigo-600 text-white' : 'border border-slate-300 dark:border-slate-600']">Arşiv · {{ archivedCount }}</Link></div>
        <details v-if="isCoordinator && handoverHistory?.length" class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-[#1e293b]"><summary class="cursor-pointer text-sm font-semibold dark:text-white">Son danışman devirleri ({{ handoverHistory.length }})</summary><div class="mt-3 space-y-2"><div v-for="item in handoverHistory" :key="item.id" class="rounded-lg bg-slate-50 p-3 dark:bg-slate-800"><p class="text-xs text-slate-500">{{ item.actor }} · {{ formatDateTime(item.created_at) }}</p><p class="mt-1 text-sm dark:text-slate-200">{{ item.description }}</p></div></div></details>
        <section class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3 shadow-sm dark:border-slate-700 dark:bg-[#1e293b]">
            <div><h2 class="text-sm font-bold text-slate-900 dark:text-white">Genel bakış</h2><p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{{ visible.length }} tesis gösteriliyor</p></div>
            <label v-if="isCoordinator" class="flex items-center gap-2 text-sm text-slate-600 dark:text-slate-300"><span>Danışman</span><select v-model="consultantFilter" class="min-w-44 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white"><option value="all">Tüm danışmanlar</option><option v-for="person in consultants" :key="person.id" :value="String(person.id)">{{ person.name }}</option><option value="unassigned">Atanmamış</option></select></label>
        </section>
        <section v-if="visible.length" class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
            <Link v-for="facility in visible" :key="facility.id" :href="`/tmgd-takip/tesis/${facility.id}?year=${yearForFacility(facility)}`" class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm transition hover:border-indigo-400 hover:shadow-md dark:border-slate-700 dark:bg-[#1e293b]">
                <div class="flex items-start justify-between gap-3"><div><p class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">Tesis unvanı</p><h2 class="mt-0.5 font-bold text-slate-900 dark:text-white">{{ facility.name }}</h2></div><span v-if="facility.pending_visit_count" class="shrink-0 rounded-full bg-amber-100 px-2 py-1 text-xs font-semibold text-amber-800 dark:bg-amber-500/15 dark:text-amber-300">{{ facility.pending_visit_count }} onay bekliyor</span></div>
                <p class="mt-3 text-[10px] font-semibold uppercase tracking-wide text-slate-500">Tesis adresi</p><p class="text-xs text-slate-600 dark:text-slate-300">{{ facility.address || 'Adres eklenmemiş' }}</p><p class="mt-2 text-xs text-slate-500 dark:text-slate-400">Danışman: {{ facility.consultant || 'Atanmamış' }}</p><p class="mt-3 text-xs font-semibold text-indigo-600 dark:text-indigo-300">{{ facility.status }} · İncele →</p>
            </Link>
        </section>
        <div v-else class="rounded-xl border border-dashed border-slate-300 p-10 text-center text-sm text-slate-500 dark:border-slate-700">{{ facilities.length ? 'Bu danışman filtresinde tesis yok.' : (isCoordinator ? 'Henüz TMGD tesisi eklenmemiş.' : 'Size atanmış TMGD tesisi bulunmuyor.') }}</div>
        <div v-if="modal" class="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-slate-950/60 p-4" @click.self="modal = false"><section class="my-auto w-full max-w-lg space-y-4 rounded-xl bg-white p-5 dark:bg-slate-800"><h2 class="text-lg font-bold dark:text-white">TMGD tesisi ekle</h2><label class="block text-sm">Tesis unvanı<input v-model="form.name" class="mt-1 w-full rounded-lg border p-2 dark:border-slate-600 dark:bg-slate-900"></label><label class="block text-sm">Tesis adresi (isteğe bağlı)<textarea v-model="form.address" rows="2" class="mt-1 w-full rounded-lg border p-2 dark:border-slate-600 dark:bg-slate-900" /></label><div class="grid gap-3 sm:grid-cols-2"><label class="block text-sm">Sözleşme tarihi<input v-model="form.contract_date" type="date" class="mt-1 w-full rounded-lg border p-2 dark:border-slate-600 dark:bg-slate-900"></label><label class="block text-sm">Çalışmaya başlama tarihi<input v-model="form.started_at" type="date" class="mt-1 w-full rounded-lg border p-2 dark:border-slate-600 dark:bg-slate-900"></label></div><label class="block text-sm">Sorumlu danışman<select v-model="form.consultant_user_id" class="mt-1 w-full rounded-lg border p-2 dark:border-slate-600 dark:bg-slate-900"><option value="">Seçin</option><option v-for="person in consultants" :key="person.id" :value="person.id">{{ person.name }}</option></select></label><p v-if="error" class="text-sm text-rose-600">{{ error }}</p><div class="flex justify-end gap-2"><button class="rounded-lg px-3 py-2" @click="modal = false">İptal</button><button class="rounded-lg bg-indigo-600 px-4 py-2 font-semibold text-white disabled:opacity-50" :disabled="saving" @click="createFacility">{{ saving ? 'Kaydediliyor…' : 'Kaydet' }}</button></div></section></div>
        <div v-if="handoverModal" class="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-slate-950/60 p-4" @click.self="handoverModal = false"><section class="my-auto w-full max-w-2xl space-y-4 rounded-xl bg-white p-5 dark:bg-slate-800"><h2 class="text-lg font-bold dark:text-white">TMGD danışman devri</h2><p class="text-sm text-slate-500">Aktif tesisleri yeni danışmana aktarın. Devir gerekçesi işlem geçmişine kaydedilir.</p><div class="grid gap-3 sm:grid-cols-2"><label class="text-sm">Mevcut danışman<select v-model="handoverForm.from_user_id" @change="handoverForm.facility_ids = []" class="mt-1 w-full rounded-lg border p-2 dark:border-slate-600 dark:bg-slate-900"><option value="">Seçin</option><option v-for="person in handoverSources" :key="person.id" :value="person.id">{{ person.name }}{{ person.active ? '' : ' (Pasif hesap)' }}</option></select></label><label class="text-sm">Yeni danışman<select v-model="handoverForm.to_user_id" class="mt-1 w-full rounded-lg border p-2 dark:border-slate-600 dark:bg-slate-900"><option value="">Atanmamış bırak</option><option v-for="person in consultants.filter(p => String(p.id) !== String(handoverForm.from_user_id))" :key="person.id" :value="person.id">{{ person.name }}</option></select></label></div><div><p class="mb-2 text-sm font-semibold dark:text-slate-200">Devredilecek tesisler</p><div class="max-h-52 space-y-1 overflow-y-auto rounded-lg border p-2 dark:border-slate-700"><label v-for="facility in sourceFacilities" :key="facility.id" class="flex cursor-pointer items-start gap-2 rounded px-2 py-1.5 hover:bg-slate-50 dark:hover:bg-slate-700"><input type="checkbox" :checked="handoverForm.facility_ids.includes(facility.id)" class="mt-1" @change="toggleFacility(facility.id)"><span class="text-sm dark:text-slate-200">{{ facility.name }} <span class="block text-xs text-slate-500">{{ facility.address || 'Adres eklenmemiş' }}</span></span></label><p v-if="handoverForm.from_user_id && !sourceFacilities.length" class="p-2 text-sm text-slate-500">Bu danışmana atanmış aktif tesis bulunamadı.</p><p v-if="!handoverForm.from_user_id" class="p-2 text-sm text-slate-500">Önce mevcut danışmanı seçin.</p></div></div><label class="block text-sm">Devir gerekçesi<textarea v-model="handoverForm.reason" rows="3" maxlength="500" placeholder="Devir nedeni" class="mt-1 w-full rounded-lg border p-2 dark:border-slate-600 dark:bg-slate-900" /></label><p v-if="handoverError" class="text-sm text-rose-600">{{ handoverError }}</p><div class="flex justify-end gap-2"><button class="rounded-lg px-3 py-2" @click="handoverModal = false">İptal</button><button class="rounded-lg bg-indigo-600 px-4 py-2 font-semibold text-white disabled:opacity-50" :disabled="handoverSaving || !handoverForm.facility_ids.length || !handoverForm.reason.trim()" @click="submitHandover">{{ handoverSaving ? 'Aktarılıyor…' : 'Seçili tesisleri devret' }}</button></div></section></div>
    </div>
</template>
