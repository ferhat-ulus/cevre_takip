<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import PlatformLayout from '@/layouts/PlatformLayout.vue';

defineOptions({ layout: PlatformLayout });
const props = defineProps({ facilities: Array, isCoordinator: Boolean, coordinatorAssigned: Boolean, consultants: Array, years: Array, selectedYear: Number });
const query = ref('');
const modal = ref(false);
const saving = ref(false);
const error = ref('');
const form = ref({ name: '', address: '', consultant_user_id: '' });
const visible = computed(() => props.facilities.filter(item => item.name.toLocaleLowerCase('tr-TR').includes(query.value.trim().toLocaleLowerCase('tr-TR'))));
async function createFacility() {
    error.value = '';
    saving.value = true;
    try {
        const response = await fetch('/api/tmgd/tesisler', { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' }, body: JSON.stringify(form.value) });
        const data = await response.json();
        if (!response.ok) throw new Error(data.message || Object.values(data.errors || {})[0]?.[0] || 'Tesis kaydedilemedi.');
        modal.value = false;
        router.visit(`/tmgd-takip/tesis/${data.id}`);
    } catch (e) { error.value = e.message; }
    finally { saving.value = false; }
}
</script>

<template>
    <Head title="TMGD Takip" />
    <div class="space-y-5">
        <section class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-[#1e293b]">
            <div><h1 class="text-xl font-extrabold text-slate-900 dark:text-white">TMGD Takip</h1><p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Tesis yükümlülükleri, ziyaret tarihleri ve işletme onayları.</p></div>
            <div class="flex flex-wrap gap-2">
                <select :value="selectedYear" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800" @change="router.get('/tmgd-takip', { year: $event.target.value }, { preserveState: true })"><option v-for="year in years" :key="year" :value="year">{{ year }} raporu</option></select>
                <a :href="`/tmgd-takip/rapor.pdf?year=${selectedYear}`" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold hover:bg-slate-50 dark:border-slate-600 dark:hover:bg-slate-700">PDF rapor</a>
                <button v-if="isCoordinator" class="rounded-lg bg-indigo-600 px-3 py-2 text-sm font-semibold text-white hover:bg-indigo-700" @click="modal = true">+ Tesis ekle</button>
            </div>
        </section>
        <p v-if="isCoordinator && !coordinatorAssigned" class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">TMGD koordinatörü henüz seçilmedi. Kullanıcılar ve Erişimler bölümünde bir kullanıcıya TMGD Takip erişimi verip rolünü “Koordinatör” olarak belirleyin.</p>
        <div class="flex items-center justify-between gap-3"><input v-model="query" type="search" placeholder="Tesis ara" class="w-full max-w-md rounded-lg border border-slate-300 bg-white px-3 py-2 dark:border-slate-600 dark:bg-slate-800 dark:text-white"><span class="text-xs text-slate-500">{{ visible.length }} tesis</span></div>
        <section v-if="visible.length" class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
            <Link v-for="facility in visible" :key="facility.id" :href="`/tmgd-takip/tesis/${facility.id}?year=${selectedYear}`" class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm transition hover:border-indigo-400 hover:shadow-md dark:border-slate-700 dark:bg-[#1e293b]">
                <div class="flex items-start justify-between gap-3"><h2 class="font-bold text-slate-900 dark:text-white">{{ facility.name }}</h2><span v-if="facility.pending_visit_count" class="shrink-0 rounded-full bg-amber-100 px-2 py-1 text-xs font-semibold text-amber-800 dark:bg-amber-500/15 dark:text-amber-300">{{ facility.pending_visit_count }} onay bekliyor</span></div>
                <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">Danışman: {{ facility.consultant || 'Atanmamış' }}</p><p class="mt-3 text-xs font-semibold text-indigo-600 dark:text-indigo-300">{{ facility.status }} · İncele →</p>
            </Link>
        </section>
        <div v-else class="rounded-xl border border-dashed border-slate-300 p-10 text-center text-sm text-slate-500 dark:border-slate-700">{{ isCoordinator ? 'Henüz TMGD tesisi eklenmemiş.' : 'Size atanmış TMGD tesisi bulunmuyor.' }}</div>
        <div v-if="modal" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4" @click.self="modal = false"><section class="w-full max-w-lg space-y-4 rounded-xl bg-white p-5 dark:bg-slate-800"><h2 class="text-lg font-bold dark:text-white">TMGD tesisi ekle</h2><label class="block text-sm">Tesis unvanı<input v-model="form.name" class="mt-1 w-full rounded-lg border p-2 dark:border-slate-600 dark:bg-slate-900"></label><label class="block text-sm">Adres (isteğe bağlı)<textarea v-model="form.address" rows="2" class="mt-1 w-full rounded-lg border p-2 dark:border-slate-600 dark:bg-slate-900" /></label><label class="block text-sm">Danışman<select v-model="form.consultant_user_id" class="mt-1 w-full rounded-lg border p-2 dark:border-slate-600 dark:bg-slate-900"><option value="">Seçin</option><option v-for="person in consultants" :key="person.id" :value="person.id">{{ person.name }}</option></select></label><p v-if="error" class="text-sm text-rose-600">{{ error }}</p><div class="flex justify-end gap-2"><button class="rounded-lg px-3 py-2" @click="modal = false">İptal</button><button class="rounded-lg bg-indigo-600 px-4 py-2 font-semibold text-white disabled:opacity-50" :disabled="saving" @click="createFacility">{{ saving ? 'Kaydediliyor…' : 'Kaydet' }}</button></div></section></div>
    </div>
</template>
