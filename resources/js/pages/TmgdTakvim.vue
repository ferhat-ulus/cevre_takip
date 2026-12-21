<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import PlatformLayout from '@/layouts/PlatformLayout.vue';

defineOptions({ layout: PlatformLayout });
const props = defineProps({ month: String, monthLabel: String, visits: Array, isCoordinator: Boolean });
const notice = ref('');
const error = ref('');
const firstDay = computed(() => new Date(`${props.month}-01T12:00:00`));
const daysInMonth = computed(() => new Date(firstDay.value.getFullYear(), firstDay.value.getMonth() + 1, 0).getDate());
const leadingDays = computed(() => (firstDay.value.getDay() + 6) % 7);
const cells = computed(() => [
    ...Array.from({ length: leadingDays.value }, (_, index) => ({ key: `empty-${index}`, empty: true })),
    ...Array.from({ length: daysInMonth.value }, (_, index) => ({ key: `${props.month}-${index + 1}`, day: index + 1, date: `${props.month}-${String(index + 1).padStart(2, '0')}` })),
]);
const grouped = computed(() => (props.visits || []).reduce((map, visit) => {
    (map[visit.visited_at] ||= []).push(visit);
    return map;
}, {}));
const shiftMonth = delta => {
    const date = new Date(`${props.month}-01T12:00:00`);
    date.setMonth(date.getMonth() + delta);
    router.get('/tmgd-takip/takvim', { month: `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}` }, { preserveScroll: true });
};
const dateLabel = value => value ? new Intl.DateTimeFormat('tr-TR', { dateStyle: 'medium' }).format(new Date(`${value}T12:00:00`)) : '—';
async function toggleEdevlet(visit, checked) {
    error.value = ''; notice.value = '';
    const response = await fetch(`/api/tmgd/ziyaretler/${visit.id}`, {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
        body: JSON.stringify({ visited_at: visit.visited_at, visit_note: visit.visit_note || '', edevlet_same_day: checked, edevlet_notified_at: checked ? visit.visited_at : null }),
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) { error.value = data.message || 'Bildirim durumu kaydedilemedi.'; return; }
    notice.value = data.approval_required ? 'Geçmiş ay kaydındaki değişiklik koordinatör onayına gönderildi.' : (checked ? 'e-Devlet bildirimi yapıldı olarak kaydedildi.' : 'e-Devlet bildirimi yapılmadı olarak işaretlendi.');
    router.reload({ only: ['visits'] });
}
async function saveEdevletDate(visit, date) {
    error.value = ''; notice.value = '';
    const response = await fetch(`/api/tmgd/ziyaretler/${visit.id}`, {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
        body: JSON.stringify({ visited_at: visit.visited_at, visit_note: visit.visit_note || '', edevlet_same_day: false, edevlet_notified_at: date || null }),
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) { error.value = data.message || 'Bildirim tarihi kaydedilemedi.'; return; }
    notice.value = data.approval_required ? 'Geçmiş ay bildirimi tarih değişikliği koordinatör onayına gönderildi.' : 'e-Devlet bildirim tarihi kaydedildi.';
    router.reload({ only: ['visits'] });
}
const today = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Istanbul' }).format(new Date());
</script>

<template>
    <Head title="TMGD Ziyaret Takvimi" />
    <div class="space-y-4">
        <header class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-[#1e293b]">
            <div><Link href="/tmgd-takip" class="text-xs font-semibold text-indigo-600 dark:text-indigo-300">← TMGD Takip</Link><h1 class="mt-1 text-xl font-extrabold text-slate-900 dark:text-white">Ziyaret Takvimi</h1><p class="mt-1 text-xs text-slate-500">Ziyaret kayıtları ve e-Devlet bildiriminin yapılıp yapılmadığı.</p></div>
            <div class="flex items-center gap-2"><button class="rounded-lg border px-3 py-2 text-sm font-semibold dark:border-slate-600" aria-label="Önceki ay" @click="shiftMonth(-1)">‹</button><strong class="min-w-32 text-center text-sm dark:text-white">{{ monthLabel }}</strong><button class="rounded-lg border px-3 py-2 text-sm font-semibold dark:border-slate-600" aria-label="Sonraki ay" @click="shiftMonth(1)">›</button></div>
        </header>
        <p v-if="notice" class="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800 dark:bg-emerald-500/10 dark:text-emerald-300">{{ notice }}</p><p v-if="error" class="rounded-lg bg-rose-50 p-3 text-sm text-rose-800 dark:bg-rose-500/10 dark:text-rose-300">{{ error }}</p>
        <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-[#1e293b]">
            <div class="grid grid-cols-7 border-b border-slate-200 text-center text-[10px] font-bold uppercase tracking-wide text-slate-500 dark:border-slate-700 sm:text-xs"><div v-for="name in ['Pzt', 'Sal', 'Çar', 'Per', 'Cum', 'Cmt', 'Paz']" :key="name" class="py-2">{{ name }}</div></div>
            <div class="grid grid-cols-7">
                <section v-for="cell in cells" :key="cell.key" :class="['min-h-24 border-b border-r border-slate-100 p-1.5 last:border-r-0 dark:border-slate-700 sm:min-h-32 sm:p-2', cell.empty ? 'bg-slate-50/70 dark:bg-slate-900/30' : '']">
                    <template v-if="!cell.empty"><p class="mb-1 text-xs font-bold text-slate-700 dark:text-slate-200">{{ cell.day }}</p><div class="space-y-1">
                        <article v-for="visit in grouped[cell.date] || []" :key="visit.id" class="rounded-md border p-1.5 text-[10px] leading-tight dark:border-slate-600 sm:p-2 sm:text-xs" :class="visit.edevlet_notified_at ? 'border-emerald-200 bg-emerald-50 dark:bg-emerald-500/10' : 'border-amber-200 bg-amber-50 dark:bg-amber-500/10'">
                            <Link :href="`/tmgd-takip/tesis/${visit.facility_id}`" class="block font-bold text-slate-800 hover:underline dark:text-slate-100">{{ visit.facility }}</Link>
                            <p class="mt-0.5 truncate text-slate-500">{{ visit.advisor || 'Danışman' }}</p>
                            <label class="mt-1 flex cursor-pointer items-start gap-1 text-[9px] font-semibold sm:text-[10px]" :class="visit.edevlet_notified_at ? 'text-emerald-800 dark:text-emerald-300' : 'text-amber-800 dark:text-amber-300'"><input :checked="visit.edevlet_notified_at === visit.visited_at" type="checkbox" class="mt-0.5 h-3 w-3 shrink-0" @change="toggleEdevlet(visit, $event.target.checked)"><span>e-Devlet bildirimi ziyaret tarihinde yapıldı</span></label>
                            <label v-if="visit.edevlet_notified_at !== visit.visited_at" class="mt-1 flex items-center gap-1 text-[9px] text-slate-600 dark:text-slate-300 sm:text-[10px]">Bildirim tarihi<input :value="visit.edevlet_notified_at || ''" type="date" :min="visit.visited_at" :max="today()" class="min-w-0 rounded border bg-white px-1 py-0.5 text-[9px] dark:border-slate-600 dark:bg-slate-800 sm:text-[10px]" @change="saveEdevletDate(visit, $event.target.value)"></label>
                        </article>
                    </div></template>
                </section>
            </div>
            <p v-if="!visits?.length" class="p-5 text-center text-sm text-slate-500">Bu ay için ziyaret kaydı bulunmuyor.</p>
        </div>
        <p class="text-xs text-slate-500">Ziyaret kaydı, ziyaretin yapıldığını gösterir. e-Devlet durumu ilgili kutudan işaretlenebilir. Geçmiş aya ait değişiklikler koordinatör/yönetici onayına gönderilir.</p>
    </div>
</template>
