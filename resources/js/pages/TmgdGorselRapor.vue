<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import PlatformLayout from '@/layouts/PlatformLayout.vue';

defineOptions({ layout: PlatformLayout });
const props = defineProps({ facilities: Array, summary: Object, isCoordinator: Boolean, selectedYear: Number, years: Array });
const search = ref('');
const consultantFilter = ref('all');
const statusFilter = ref('active');
const consultants = computed(() => [...new Set(props.facilities.map(item => item.consultant).filter(Boolean))].sort((a, b) => a.localeCompare(b, 'tr')));
const visible = computed(() => {
    const q = search.value.trim().toLocaleLowerCase('tr-TR');
    return props.facilities.filter(item => {
        if (statusFilter.value !== 'all' && item.status !== statusFilter.value) return false;
        if (props.isCoordinator && consultantFilter.value !== 'all' && item.consultant !== consultantFilter.value) return false;
        return !q || `${item.name} ${item.address || ''} ${item.consultant || ''}`.toLocaleLowerCase('tr-TR').includes(q);
    });
});
const dateLabel = value => value ? new Intl.DateTimeFormat('tr-TR', { dateStyle: 'medium' }).format(new Date(`${value}T12:00:00`)) : '—';
const labels = { ok: 'Güncel', suitable: 'Uygun', unsuitable: 'Uygun değil', done: 'Tamamlandı', pending: 'Bekliyor', missing: 'Bilgi yok', not_applicable: 'Çalışma başlangıcından önce', soon: 'Yaklaşıyor', critical: 'Kritik', overdue: 'Gecikmiş', confirmed: 'İşletme onayladı', late_confirmed: 'Geç onaylandı', not_confirmed: 'Onay alınamadı' };
const badge = status => ({
    ok: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300',
    suitable: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300',
    done: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300',
    soon: 'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300',
    critical: 'bg-orange-100 text-orange-800 dark:bg-orange-500/15 dark:text-orange-300',
    pending: 'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300',
    overdue: 'bg-rose-100 text-rose-800 dark:bg-rose-500/15 dark:text-rose-300',
    unsuitable: 'bg-rose-100 text-rose-800 dark:bg-rose-500/15 dark:text-rose-300',
}[status] || 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-200');
</script>

<template>
    <Head title="TMGD Görsel Raporlama" />
    <div class="space-y-5">
        <header class="flex flex-wrap items-start justify-between gap-3 rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-[#1e293b]">
            <div><Link href="/tmgd-takip" class="text-sm font-semibold text-indigo-600 dark:text-indigo-300">← TMGD Takip</Link><h1 class="mt-2 text-2xl font-extrabold text-slate-900 dark:text-white">Görsel Raporlama</h1><p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Tesis yükümlülüklerini, eğitim yenilemelerini ve ziyaret onaylarını toplu görün.</p></div>
            <div class="flex flex-wrap gap-2"><select :value="selectedYear" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800" @change="router.get('/tmgd-takip/gorsel-rapor', { year: $event.target.value }, { preserveScroll: true })"><option v-for="year in years" :key="year" :value="year">{{ year }} raporu</option></select><a :href="`/tmgd-takip/rapor.pdf?year=${selectedYear}`" class="rounded-lg bg-indigo-600 px-3 py-2 text-sm font-semibold text-white hover:bg-indigo-700">PDF indir</a></div>
        </header>

        <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-6">
            <article v-for="card in [
                { label: 'Raporlanan tesis', value: summary.facilities, tone: 'text-indigo-600 dark:text-indigo-300' },
                { label: 'Gecikmiş konu', value: summary.overdue, tone: 'text-rose-600 dark:text-rose-300' },
                { label: 'Yaklaşan yenileme', value: summary.upcoming, tone: 'text-amber-600 dark:text-amber-300' },
                { label: 'Eksik yükümlülük', value: summary.missing, tone: 'text-slate-600 dark:text-slate-300' },
                { label: 'Yıllık rapor tamamlandı', value: summary.annual_done, tone: 'text-emerald-600 dark:text-emerald-300' },
                { label: 'Ziyaret onayı bekliyor', value: summary.pending_visits, tone: 'text-orange-600 dark:text-orange-300' },
            ]" :key="card.label" class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-[#1e293b]"><p class="text-xs font-semibold text-slate-500">{{ card.label }}</p><p :class="['mt-2 text-3xl font-extrabold', card.tone]">{{ card.value }}</p></article>
        </section>

        <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-[#1e293b]"><div class="flex items-center justify-between gap-2"><h2 class="text-sm font-bold text-slate-800 dark:text-white">Yıllık faaliyet raporu ilerlemesi</h2><span class="text-xs text-slate-500">{{ summary.annual_done }} / {{ summary.facilities }} tesis</span></div><div class="mt-3 h-3 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-700"><div class="h-full rounded-full bg-emerald-500 transition-all" :style="{ width: `${summary.facilities ? Math.min(100, summary.annual_done / summary.facilities * 100) : 0}%` }"></div></div><p class="mt-2 text-xs text-slate-500">{{ summary.facilities ? Math.round(summary.annual_done / summary.facilities * 100) : 0 }}% tamamlandı · seçili yıl {{ selectedYear }}</p></section>

        <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-[#1e293b]">
            <div class="grid gap-2 md:grid-cols-3"><input v-model="search" type="search" placeholder="Tesis, adres veya danışman ara" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white"><select v-model="statusFilter" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white"><option value="active">Aktif tesisler</option><option value="archived">Arşivdeki tesisler</option><option value="all">Tüm tesisler</option></select><select v-if="isCoordinator" v-model="consultantFilter" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white"><option value="all">Tüm danışmanlar</option><option v-for="person in consultants" :key="person" :value="person">{{ person }}</option></select></div>
            <p class="mt-3 text-xs text-slate-500">{{ visible.length }} tesis gösteriliyor · {{ selectedYear }} dönemi</p>
        </section>

        <section v-for="facility in visible" :key="facility.id" class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-[#1e293b] print:break-inside-avoid">
            <div class="border-b border-slate-200 bg-slate-50 px-5 py-4 dark:border-slate-700 dark:bg-slate-800/60"><div class="flex flex-wrap items-start justify-between gap-2"><div><h2 class="font-bold text-slate-900 dark:text-white">{{ facility.name }}</h2><p class="mt-1 text-xs text-slate-500">{{ facility.address || 'Adres bilgisi yok' }} · Danışman: {{ facility.consultant || 'Atanmamış' }}</p></div><Link :href="`/tmgd-takip/tesis/${facility.id}?year=${selectedYear}`" class="text-sm font-semibold text-indigo-600 dark:text-indigo-300">Tesis detayına git →</Link></div></div>
            <div class="grid gap-5 p-5 xl:grid-cols-[1.2fr_1fr]">
                <div><h3 class="mb-3 text-sm font-bold text-slate-800 dark:text-slate-100">Yükümlülükler</h3><div class="grid gap-2 sm:grid-cols-2"><article v-for="item in facility.obligations" :key="item.key" class="rounded-lg border border-slate-200 p-3 dark:border-slate-700"><div class="flex items-start justify-between gap-2"><p class="text-xs font-semibold text-slate-700 dark:text-slate-200">{{ item.label }}</p><span :class="['shrink-0 rounded-full px-2 py-0.5 text-[10px] font-bold', badge(item.status)]">{{ labels[item.status] || item.status }}</span></div><p v-if="item.date" class="mt-2 text-xs text-slate-500">Tarih: {{ dateLabel(item.date) }}</p><p v-if="item.note" class="mt-1 whitespace-pre-line text-xs text-slate-500">{{ item.note }}</p></article></div></div>
                <div class="space-y-5"><div><h3 class="mb-3 text-sm font-bold text-slate-800 dark:text-slate-100">Eğitim yenilemeleri</h3><div v-if="facility.latest_trainings.length" class="space-y-2"><article v-for="training in facility.latest_trainings" :key="training.training_type" class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 p-3 dark:border-slate-700"><div><p class="text-xs font-semibold text-slate-700 dark:text-slate-200">{{ training.label }}</p><p class="mt-1 text-xs text-slate-500">Son eğitim: {{ dateLabel(training.trained_at) }} · Yenileme: {{ dateLabel(training.due_date) }}</p></div><span :class="['rounded-full px-2 py-0.5 text-[10px] font-bold', badge(training.status)]">{{ labels[training.status] || training.status }}</span></article></div><p v-else class="rounded-lg border border-dashed border-slate-300 p-3 text-xs text-slate-500 dark:border-slate-700">Eğitim kaydı yok</p><details v-if="facility.trainings.length" class="mt-2 text-xs text-slate-500"><summary class="cursor-pointer">Tüm eğitim geçmişi ({{ facility.trainings.length }})</summary><ul class="mt-2 space-y-1 pl-4"><li v-for="training in facility.trainings" :key="training.id" class="list-disc">{{ training.label }} · {{ dateLabel(training.trained_at) }} · Yenileme {{ dateLabel(training.due_date) }}<span v-if="training.note"> · {{ training.note }}</span></li></ul></details></div>
                    <div><h3 class="mb-2 text-sm font-bold text-slate-800 dark:text-slate-100">Ziyaretler</h3><p class="text-xs text-slate-500">{{ facility.visits.length }} ziyaret kaydı · {{ facility.pending_visits }} onay bekliyor</p><div v-if="facility.visits.length" class="mt-2 space-y-1"><p v-for="visit in facility.visits.slice(0, 3)" :key="visit.id" class="flex flex-wrap justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2 text-xs dark:bg-slate-800"><span>{{ dateLabel(visit.visited_at) }} · {{ visit.advisor || 'Danışman' }}</span><span :class="['rounded-full px-2 py-0.5 font-semibold', badge(visit.confirmation_status)]">{{ labels[visit.confirmation_status] || visit.confirmation_status }}</span></p></div></div>
                </div>
            </div>
        </section>
        <div v-if="!visible.length" class="rounded-xl border border-dashed border-slate-300 p-10 text-center text-sm text-slate-500 dark:border-slate-700">Bu filtrelerde gösterilecek tesis yok.</div>
    </div>
</template>
