<script setup>
import { computed, ref, watch } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';


const props = defineProps({
    period: { type: String, required: true },
    search: { type: String, default: '' },
    hasSearched: { type: Boolean, default: false },
    periods: { type: Array, default: () => [] },
    importInfo: { type: Object, default: null },
    records: { type: Object, default: () => ({ data: [], current_page: 1, last_page: 1, total: 0, links: [] }) },
    canUpload: { type: Boolean, default: false },
    accountingMode: { type: Boolean, default: false },
    suggestions: { type: Array, default: () => [] },
    suggestionQuery: { type: String, default: '' },
});


const page = usePage();
const query = ref(props.search);
const selectedPeriod = ref(props.period);
const periodFilterOpen = ref(false);
const suggestionsOpen = ref(false);
let suggestionTimer;
const skipSuggestionWatch = ref(false);
const periodLabel = computed(() => {
    const [year, month] = props.period.split('-').map(Number);
    return new Intl.DateTimeFormat('tr-TR', { month: 'long', year: 'numeric' }).format(new Date(year, month - 1, 1));
});
const dateLabel = (value) => value ? new Intl.DateTimeFormat('tr-TR').format(new Date(`${value}T00:00:00`)) : '—';
const paginationLabel = (label) => {
    const normalized = String(label).toLocaleLowerCase('en');
    if (normalized.includes('previous')) return 'Önceki';
    if (normalized.includes('next')) return 'Sonraki';
    return String(label).replace(/<[^>]*>/g, '').trim();
};
const baseUrl = computed(() => props.accountingMode ? '/muhasebe/fatura-listesi' : '/fatura-bilgileri');
const matchingSuggestions = computed(() => query.value.trim() === props.suggestionQuery ? props.suggestions : []);
const applyFilters = (extra = {}) => router.get(baseUrl.value, {
    period: selectedPeriod.value,
    q: query.value.trim() || undefined,
    ...extra,
}, { preserveState: true, preserveScroll: true, replace: true });
const changePeriod = (period) => {
    selectedPeriod.value = period;
    applyFilters();
};
const search = () => {
    window.clearTimeout(suggestionTimer);
    suggestionsOpen.value = false;
    applyFilters();
};
const chooseSuggestion = (suggestion) => {
    skipSuggestionWatch.value = true;
    query.value = suggestion.current_account_name;
    suggestionsOpen.value = false;
    applyFilters();
};
watch(query, (value) => {
    if (skipSuggestionWatch.value) {
        skipSuggestionWatch.value = false;
        return;
    }
    window.clearTimeout(suggestionTimer);
    const term = value.trim();
    if (term.length < 2) {
        suggestionsOpen.value = false;
        return;
    }
    suggestionsOpen.value = true;
    suggestionTimer = window.setTimeout(() => {
        router.get(baseUrl.value, {
            period: selectedPeriod.value,
            q: term,
            suggestions: 1,
        }, {
            only: ['suggestions', 'suggestionQuery', 'search', 'hasSearched', 'records'],
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }, 250);
});
const goToPage = (url) => {
    if (!url) return;
    const parsed = new URL(url, window.location.origin);
    router.get(baseUrl.value, Object.fromEntries(parsed.searchParams.entries()), { preserveState: true, preserveScroll: true });
};
</script>

<template>
    <Head title="Fatura Bilgileri" />
    <div class="mx-auto max-w-7xl space-y-5">
        <header class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-[#1e293b]">
            <p class="text-xs font-bold uppercase tracking-widest text-emerald-600 dark:text-emerald-400">{{ accountingMode ? 'Muhasebe' : 'Çevre Takip' }}</p>
            <h1 class="mt-1 text-2xl font-extrabold text-slate-900 dark:text-white">Fatura Bilgileri</h1>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Yüklenen fatura satırlarını cari unvan, vergi numarası, açıklama veya fatura numarasıyla arayın.</p>
        </header>

        <div v-if="page.props.flash?.success" role="status" class="rounded-lg border border-emerald-300 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800 dark:border-emerald-700 dark:bg-emerald-900/20 dark:text-emerald-200">{{ page.props.flash.success }}</div>

        <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-[#1e293b]">
            <form class="flex flex-col gap-3 md:flex-row" @submit.prevent="search">
                <label class="relative min-w-0 flex-1">
                    <span class="sr-only">Fatura bilgisi ara</span>
                    <input v-model="query" type="search" placeholder="Cari unvanı, VKN/TCKN, açıklama veya fatura numarası ara" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 dark:border-slate-600 dark:bg-slate-800 dark:text-white" />
                    <div v-if="suggestionsOpen && query.trim().length >= 2 && matchingSuggestions.length" class="absolute left-0 right-0 top-full z-20 mt-1 max-h-72 overflow-y-auto rounded-lg border border-slate-300 bg-white p-1 shadow-xl dark:border-slate-600 dark:bg-slate-800">
                        <button v-for="suggestion in matchingSuggestions" :key="suggestion.id" type="button" class="block w-full rounded-md px-3 py-2 text-left hover:bg-slate-100 dark:hover:bg-slate-700" @mousedown.prevent="chooseSuggestion(suggestion)">
                            <span class="block truncate text-xs font-semibold text-slate-800 dark:text-slate-100">{{ suggestion.current_account_name }}</span>
                            <span class="mt-0.5 block truncate text-[10px] text-slate-500 dark:text-slate-400">{{ suggestion.tax_id || 'VKN/TCKN yok' }} · {{ suggestion.description || 'Açıklama yok' }} · {{ dateLabel(suggestion.document_date) }}</span>
                        </button>
                    </div>
                    <p v-else-if="suggestionsOpen && query.trim().length >= 2 && matchingSuggestions.length === 0 && props.suggestionQuery === query.trim()" class="absolute left-0 right-0 top-full z-20 mt-1 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-500 shadow-xl dark:border-slate-600 dark:bg-slate-800 dark:text-slate-400">Eşleşen fatura önerisi bulunamadı.</p>
                </label>
                <button type="submit" class="rounded-lg bg-emerald-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-emerald-500">Ara</button>
            </form>
            <div class="mt-3 flex flex-wrap items-center justify-between gap-3 text-sm">
                <div class="flex flex-wrap items-center gap-2 text-slate-600 dark:text-slate-300">
                    <span>Gösterilen dönem: <strong class="capitalize text-slate-900 dark:text-white">{{ periodLabel }}</strong></span>
                    <button type="button" class="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-semibold hover:bg-slate-50 dark:border-slate-600 dark:hover:bg-slate-700" @click="periodFilterOpen = !periodFilterOpen">{{ periodFilterOpen ? 'Dönem filtresini kapat' : 'Dönemi değiştir' }}</button>
                </div>
                <span v-if="hasSearched" class="text-xs text-slate-500 dark:text-slate-400">{{ records.total }} sonuç</span>
            </div>
            <div v-if="periodFilterOpen" class="mt-3 flex flex-wrap items-end gap-2 rounded-lg bg-slate-50 p-3 dark:bg-slate-900/40">
                <label class="text-xs font-semibold text-slate-600 dark:text-slate-300">Fatura dönemi
                    <select v-model="selectedPeriod" class="mt-1 block rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-600 dark:bg-slate-800 dark:text-white">
                        <option v-for="item in periods" :key="item" :value="item">{{ new Intl.DateTimeFormat('tr-TR', { month: 'long', year: 'numeric' }).format(new Date(Number(item.slice(0, 4)), Number(item.slice(5, 7)) - 1, 1)) }}</option>
                        <option v-if="!periods.includes(selectedPeriod)" :value="selectedPeriod">{{ periodLabel }}</option>
                    </select>
                </label>
                <button type="button" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-bold text-slate-700 hover:bg-white dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-700" @click="changePeriod(selectedPeriod)">Dönemi uygula</button>
            </div>
            <p v-if="importInfo" class="mt-3 text-xs text-slate-500 dark:text-slate-400">Bu dönem için son yüklemede {{ importInfo.row_count }} satır aktarıldı · {{ new Date(importInfo.uploaded_at).toLocaleString('tr-TR') }}</p>
        </section>

        <section v-if="records.data.length" class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-[#1e293b]">
            <div class="hidden overflow-hidden md:block">
                <table class="w-full table-fixed text-left text-[11px]">
                    <thead class="bg-slate-50 text-[10px] uppercase tracking-wide text-slate-500 dark:bg-slate-900/60 dark:text-slate-400">
                        <tr><th class="w-[25%] break-words px-2 py-2">Cari Kart Adı</th><th class="w-[11%] break-words px-2 py-2">TCKN/VKN</th><th class="w-[31%] break-words px-2 py-2">Açıklama</th><th class="w-[12%] break-words px-2 py-2">Evrak Tarihi</th><th class="w-[8%] break-words px-2 py-2">Seri No</th><th class="w-[13%] break-words px-2 py-2">Sıra No</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 dark:divide-slate-700">
                        <tr v-for="record in records.data" :key="record.id" class="align-top text-[11px] hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="break-words px-2 py-2 font-medium text-slate-900 dark:text-slate-100">{{ record.current_account_name }}</td>
                            <td class="break-all px-2 py-2 text-slate-600 dark:text-slate-300">{{ record.tax_id || '—' }}</td>
                            <td class="break-words px-2 py-2 text-slate-600 dark:text-slate-300">{{ record.description || '—' }}</td>
                            <td class="break-words px-2 py-2 text-slate-600 dark:text-slate-300">{{ dateLabel(record.document_date) }}</td>
                            <td class="break-words px-2 py-2 text-slate-600 dark:text-slate-300">{{ record.series_no || '—' }}</td>
                            <td class="break-all px-2 py-2 text-slate-600 dark:text-slate-300">{{ record.sequence_no || '—' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="divide-y divide-slate-200 dark:divide-slate-700 md:hidden">
                <article v-for="record in records.data" :key="record.id" class="space-y-1.5 p-3 text-xs">
                    <h2 class="break-words text-sm font-semibold text-slate-900 dark:text-white">{{ record.current_account_name }}</h2>
                    <p class="break-words text-slate-600 dark:text-slate-300"><strong>TCKN/VKN:</strong> {{ record.tax_id || '—' }}</p>
                    <p class="break-words text-slate-600 dark:text-slate-300"><strong>Açıklama:</strong> {{ record.description || '—' }}</p>
                    <div class="grid grid-cols-2 gap-2 text-slate-600 dark:text-slate-300"><p><strong>Evrak Tarihi:</strong> {{ dateLabel(record.document_date) }}</p><p><strong>Seri No:</strong> {{ record.series_no || '—' }}</p><p><strong>Sıra No:</strong> {{ record.sequence_no || '—' }}</p></div>
                </article>
            </div>
            <nav v-if="records.last_page > 1" aria-label="Sayfalar" class="flex flex-wrap justify-center gap-1 border-t border-slate-200 p-3 dark:border-slate-700">
                <button v-for="(link, index) in records.links" :key="index" type="button" :disabled="!link.url" :aria-current="link.active ? 'page' : undefined" class="rounded-md border px-3 py-1.5 text-xs font-semibold disabled:opacity-40" :class="link.active ? 'border-emerald-600 bg-emerald-600 text-white' : 'border-slate-300 text-slate-600 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-700'" @click="goToPage(link.url)">{{ paginationLabel(link.label) }}</button>
            </nav>
        </section>
        <section v-else class="rounded-2xl border border-dashed border-slate-300 bg-white p-8 text-center dark:border-slate-700 dark:bg-[#1e293b]">
            <h2 class="font-semibold text-slate-800 dark:text-white">{{ hasSearched ? 'Aramanızla eşleşen fatura kaydı bulunamadı' : 'Fatura kayıtlarını görmek için arama yapın' }}</h2>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ hasSearched ? 'Farklı bir unvan, vergi numarası, açıklama veya fatura numarası deneyin.' : 'Cari unvan, TCKN/VKN, açıklama veya fatura numarasının bir kısmını yazıp Ara düğmesine basın.' }}<span v-if="canUpload && !hasSearched"> Genel Bakış bölümünden Excel yüklenir.</span></p>
        </section>
    </div>
</template>
