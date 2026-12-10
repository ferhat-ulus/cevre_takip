<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import PlatformLayout from '@/layouts/PlatformLayout.vue';

defineOptions({ layout: PlatformLayout });

const props = defineProps({
    period: { type: String, required: true },
    section: { type: String, default: 'cdhs' },
    sectionLabel: { type: String, default: 'ÇDHS' },
    overview: { type: Object, default: () => ({ mode: 'month', year: '', from: '', to: '', totals: {}, by_service: [] }) },
    sections: { type: Array, default: () => [] },
    firms: { type: Array, default: () => [] },
    cdhsFirms: { type: Array, default: () => [] },
    cdhsTariffYear: { type: Number, default: 0 },
    cdhsFeeCatalogYear: { type: Number, default: 0 },
    cdhsPricingAvailable: { type: Boolean, default: false },
    receivables: { type: Array, default: () => [] },
    incomingTopicRequests: { type: Array, default: () => [] },
    outgoingTopicRequests: { type: Array, default: () => [] },
    recentTopicRequests: { type: Array, default: () => [] },
    topicLabels: { type: Object, default: () => ({}) },
    permitTopics: { type: Array, default: () => [] },
    licenseTopics: { type: Array, default: () => [] },
    summary: { type: Object, default: () => ({}) },
    isAdmin: { type: Boolean, default: false },
});

const money = (value) => new Intl.NumberFormat('tr-TR', { style: 'currency', currency: 'TRY' }).format(Number(value || 0));
const day = (value) => value ? new Intl.DateTimeFormat('tr-TR').format(new Date(`${value}T00:00:00`)) : '—';
const statusLabel = (status) => ({ paid: 'Ödendi', partial: 'Kısmi', overdue: 'Vadesi geçti', open: 'Bekliyor' }[status] || status);
const statusClass = (status) => ({
    paid: 'bg-emerald-500/10 text-emerald-300',
    partial: 'bg-amber-500/10 text-amber-300',
    overdue: 'bg-rose-500/10 text-rose-300',
    open: 'bg-slate-500/10 text-slate-300',
}[status] || 'bg-slate-500/10 text-slate-300');

const entry = useForm({
    firm_id: '', period_month: props.period, service_type: props.section, due_days: '', net_amount: '',
    invoice_issued: false, invoice_number: '', invoice_date: '', note: '', cdhs_pricing_mode: 'formula',
});
const overviewFilters = reactive({ mode: props.overview.mode || 'month', period: props.period, year: props.overview.year || '', from: props.overview.from || '', to: props.overview.to || '' });
const overviewFilterError = ref('');
watch(() => props.overview, (value) => {
    overviewFilters.mode = value.mode || 'month';
    overviewFilters.period = value.mode === 'month' ? (value.from || props.period).slice(0, 7) : props.period;
    overviewFilters.year = value.year || '';
    overviewFilters.from = value.from || '';
    overviewFilters.to = value.to || '';
}, { deep: true });
const submitOverviewFilters = () => {
    overviewFilterError.value = '';
    if (overviewFilters.mode === 'range' && (!overviewFilters.from || !overviewFilters.to)) {
        overviewFilterError.value = 'Başlangıç ve bitiş tarihlerini seçin.';
        return;
    }
    if (overviewFilters.mode === 'range' && overviewFilters.from > overviewFilters.to) {
        overviewFilterError.value = 'Bitiş tarihi başlangıç tarihinden önce olamaz.';
        return;
    }
    const query = { section: 'overview', overview_mode: overviewFilters.mode, period: overviewFilters.period };
    if (overviewFilters.mode === 'year') query.overview_year = overviewFilters.year;
    if (overviewFilters.mode === 'range') { query.overview_from = overviewFilters.from; query.overview_to = overviewFilters.to; }
    router.get('/muhasebe', query, { preserveState: true, preserveScroll: true });
};
const selectedFirmId = reactive({ value: props.firms[0]?.id || '' });
const topicSelection = reactive({ permit_topic_keys: [], license_topic_keys: [] });
const selectedFirm = computed(() => props.firms.find((firm) => String(firm.id) === String(selectedFirmId.value)) || null);
const accountingFirmSearch = ref('');
const accountingFirmSearchFocused = ref(false);
const accountingFirmMatches = computed(() => {
    const query = accountingFirmSearch.value.trim().toLocaleLowerCase('tr-TR');
    if (query.length < 2) return [];
    return props.firms.filter((firm) => firm.name.toLocaleLowerCase('tr-TR').includes(query)).slice(0, 10);
});
watch(() => entry.firm_id, (firmId) => {
    if (!firmId) return;
    accountingFirmSearch.value = props.firms.find((firm) => String(firm.id) === String(firmId))?.name || '';
    accountingFirmSearchFocused.value = false;
});
const selectAccountingFirm = (firm) => {
    entry.firm_id = firm.id;
    accountingFirmSearch.value = firm.name;
    accountingFirmSearchFocused.value = false;
};
const selectedCdhsFirm = computed(() => props.cdhsFirms.find((firm) => String(firm.id) === String(entry.firm_id)) || null);
const selectedCdhsMinimum = computed(() => Number(selectedCdhsFirm.value?.pricing?.net_total || 0));
const isSpecialCdhsAmountBelowMinimum = computed(() => props.section === 'cdhs' && selectedCdhsFirm.value?.pricing && entry.cdhs_pricing_mode === 'special' && Number(entry.net_amount || 0) + 0.001 < selectedCdhsMinimum.value);
watch(selectedFirm, (firm) => {
    topicSelection.permit_topic_keys = [...(firm?.topics?.permit_topic_keys || [])];
    topicSelection.license_topic_keys = [...(firm?.topics?.license_topic_keys || [])];
}, { immediate: true });
watch(() => props.section, (section) => { entry.service_type = section; entry.cdhs_pricing_mode = 'formula'; }, { immediate: true });
watch(() => entry.firm_id, () => {
    if (props.section !== 'cdhs') return;
    entry.net_amount = entry.cdhs_pricing_mode === 'formula' ? (selectedCdhsFirm.value?.pricing?.net_total || '') : '';
});

const paymentForms = reactive({});
const firmSearch = ref('');
const cdhsListMode = ref('');
const focusedCdhsFirmId = ref('');
const cdhsSettings = reactive({});
watch(() => props.cdhsFirms, (firms) => {
    Object.keys(cdhsSettings).forEach((key) => delete cdhsSettings[key]);
    firms.forEach((firm) => { cdhsSettings[firm.id] = { regular_consulting: firm.regular_consulting }; });
}, { immediate: true });
const filteredCdhsFirms = computed(() => {
    const query = firmSearch.value.trim().toLocaleLowerCase('tr-TR');
    return props.cdhsFirms.filter((firm) => {
        if (cdhsListMode.value === 'regular' && !firm.regular_consulting) return false;
        if (cdhsListMode.value === 'unprocessed' && firm.regular_consulting) return false;
        if (cdhsListMode.value === 'selected' && String(firm.id) !== String(focusedCdhsFirmId.value)) return false;
        if (!query && !cdhsListMode.value) return false;
        return !query || firm.name.toLocaleLowerCase('tr-TR').includes(query);
    });
});
const cdhsSearchSuggestions = computed(() => {
    const query = firmSearch.value.trim().toLocaleLowerCase('tr-TR');
    if (query.length < 2) return [];
    return props.cdhsFirms.filter((firm) => firm.name.toLocaleLowerCase('tr-TR').includes(query)).slice(0, 8);
});
const cdhsSelectedCount = computed(() => props.cdhsFirms.filter((firm) => firm.regular_consulting).length);
const cdhsSelectedTotal = (key) => props.cdhsFirms.filter((firm) => firm.regular_consulting).reduce((sum, firm) => sum + Number(firm.pricing?.[key] || 0), 0);
const selectCdhsFirm = (firm) => { focusedCdhsFirmId.value = firm.id; cdhsListMode.value = 'selected'; firmSearch.value = firm.name; };
const openCdhsList = (mode) => { cdhsListMode.value = mode; focusedCdhsFirmId.value = ''; firmSearch.value = ''; };
const paymentForm = (record) => {
    if (!paymentForms[record.id]) paymentForms[record.id] = { paid_on: new Date().toISOString().slice(0, 10), net_amount: '', reference: '', note: '' };
    return paymentForms[record.id];
};

const topicNames = (snapshot) => {
    const keys = [...(snapshot?.permit_topic_keys || []), ...(snapshot?.license_topic_keys || [])];
    return keys.map((key) => props.topicLabels[key] || key);
};
const calculatedDueDate = computed(() => {
    if (!entry.invoice_issued || !entry.invoice_date || entry.due_days === '') return null;
    const date = new Date(`${entry.invoice_date}T00:00:00`);
    date.setDate(date.getDate() + Number(entry.due_days));
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
});
const changePeriod = (event) => router.get('/muhasebe', { period: event.target.value, section: props.section }, { preserveState: true, preserveScroll: true });
const submitReceivable = () => entry.post('/api/muhasebe/vadeler', { preserveScroll: true, onSuccess: () => { entry.reset('firm_id', 'service_type', 'due_days', 'net_amount', 'invoice_issued', 'invoice_number', 'invoice_date', 'note'); accountingFirmSearch.value = ''; entry.service_type = props.section; entry.cdhs_pricing_mode = 'formula'; } });
const saveCdhsSettings = (firm) => router.post(`/api/muhasebe/cdhs/${firm.id}/tercihler`, { ...cdhsSettings[firm.id], period: props.period }, { preserveScroll: true });
const prepareCdhsReceivable = (firm) => {
    if (!firm.pricing) return;
    entry.firm_id = firm.id;
    entry.service_type = 'cdhs';
    entry.period_month = props.period;
    entry.net_amount = firm.pricing.net_total;
    entry.cdhs_pricing_mode = 'formula';
    document.getElementById('accounting-monthly-entry')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
};
const prepareCdhsSpecialPrice = (firm) => {
    if (!firm.pricing) return;
    entry.firm_id = firm.id;
    entry.service_type = 'cdhs';
    entry.period_month = props.period;
    entry.cdhs_pricing_mode = 'special';
    entry.net_amount = '';
    document.getElementById('accounting-monthly-entry')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
};
const prepareCdhsManualReceivable = (firm) => {
    entry.firm_id = firm.id;
    entry.service_type = 'cdhs';
    entry.period_month = props.period;
    entry.cdhs_pricing_mode = 'formula';
    entry.net_amount = '';
    document.getElementById('accounting-monthly-entry')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
};
const setCdhsPricingMode = (mode) => {
    entry.cdhs_pricing_mode = mode;
    entry.net_amount = mode === 'formula' ? (selectedCdhsFirm.value?.pricing?.net_total || '') : '';
};
const submitPayment = (record) => router.post(`/api/muhasebe/vadeler/${record.id}/tahsilatlar`, paymentForm(record), { preserveScroll: true, onSuccess: () => { paymentForms[record.id].net_amount = ''; paymentForms[record.id].reference = ''; paymentForms[record.id].note = ''; } });
const submitTopicProposal = () => router.post('/api/muhasebe/konu-degisikligi', {
    firm_id: selectedFirmId.value,
    permit_topic_keys: topicSelection.permit_topic_keys,
    license_topic_keys: topicSelection.license_topic_keys,
}, { preserveScroll: true });
const decide = (request, decision) => {
    const decisionNote = decision === 'reject' ? window.prompt('Ret gerekçesini yazın:') : '';
    if (decision === 'reject' && !decisionNote?.trim()) return;
    router.post(`/api/muhasebe/konu-degisikligi/${request.id}/${decision}`, { decision_note: decisionNote || null }, { preserveScroll: true });
};
</script>

<template>
    <Head title="Muhasebe" />
    <div class="accounting-page space-y-5 text-slate-700 dark:text-slate-100">
        <section class="rounded-2xl border border-slate-700 bg-[#1e293b] p-5 sm:p-6">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.18em] text-emerald-400">Ulus Çevre</p>
                    <h1 class="mt-1 text-2xl font-extrabold">{{ sectionLabel }} · Muhasebe</h1>
                    <p class="mt-1 text-sm text-slate-400">{{ section === 'overview' ? 'Fatura, tahsilat ve alacakları seçtiğiniz döneme göre izleyin.' : section === 'cdhs' ? 'Yönetmelik asgari bedeli: Ek-1 için net asgari ücretin %75’i, Ek-2 için %50’si ve izin/lisans konularının ayrı ayrı %5’i; liste dışı tesisler için net asgari ücretin en az %50’si. Daha yüksek özel fiyat girebilirsiniz.' : section === 'project' ? 'Proje grubu: Karbon, KKDİK/GBF, Sıfır Atık, Su Ayakizi, SKDM ve STBDHS dâhil.' : `${sectionLabel} tutarları manuel belirlenir; aylık vade ve tahsilat takibi burada yapılır.` }}</p>
                </div>
                <label v-if="section !== 'overview'" class="text-sm text-slate-300">Dönem
                    <input :value="period" type="month" class="ml-2 rounded-lg border border-slate-600 bg-slate-800 px-3 py-2 text-white" @change="changePeriod">
                </label>
            </div>
            <div v-if="section === 'cdhs' && !cdhsPricingAvailable" class="mt-4 rounded-lg border border-amber-500/30 bg-amber-500/10 p-3 text-sm text-amber-100">
                {{ period.slice(0, 4) }} dönemi için eşleşen net asgari ücret ve Bakanlık döner sermaye tarifesi henüz yüklenmedi. Bu nedenle tahmini tutar göstermiyoruz. Mevcut tarife yılı: ücret {{ cdhsTariffYear }}, belge bedeli {{ cdhsFeeCatalogYear }}.
            </div>
            <div v-else-if="section === 'cdhs'" class="mt-4 rounded-lg border border-slate-700 bg-slate-900/30 p-3 text-xs text-slate-300">
                Hesaplama {{ cdhsTariffYear }} net asgari ücret ve Bakanlığın {{ cdhsFeeCatalogYear }} Döner Sermaye Birim Fiyat Listesi üzerinden yapılır. Belge bedeli eklemesi, onaylı izin/lisans konularının %5 toplamıdır.
            </div>
        </section>

        <section v-if="section !== 'overview'" class="grid gap-3 sm:grid-cols-3">
            <div v-for="card in [
                { label: 'Beklenen (KDV hariç)', value: summary.expected_net },
                { label: 'Tahsil edilen (KDV hariç)', value: summary.collected_net },
                { label: 'Kalan (KDV hariç)', value: summary.remaining_net },
            ]" :key="card.label" class="rounded-xl border border-slate-700 bg-[#1e293b] p-4">
                <p class="text-xs font-semibold text-slate-400">{{ card.label }}</p>
                <p class="mt-1 text-xl font-bold">{{ money(card.value) }}</p>
            </div>
        </section>

        <section v-if="section === 'overview'" class="space-y-5">
            <div class="flex flex-wrap items-end justify-between gap-4 rounded-2xl border border-slate-700 bg-[#1e293b] p-4">
                <div class="flex flex-wrap gap-2" role="group" aria-label="Genel bakış dönem seçimi">
                    <button v-for="mode in [{ key: 'month', label: 'Aylık' }, { key: 'year', label: 'Yıllık' }, { key: 'range', label: 'Tarih aralığı' }]" :key="mode.key" type="button" :aria-pressed="overviewFilters.mode === mode.key" :class="['rounded-lg px-3 py-2 text-sm font-semibold', overviewFilters.mode === mode.key ? 'bg-emerald-600 text-white' : 'bg-slate-800 text-slate-300 hover:bg-slate-700']" @click="overviewFilters.mode = mode.key">{{ mode.label }}</button>
                </div>
                <div class="flex flex-wrap items-end gap-3">
                    <label v-if="overviewFilters.mode === 'month'" class="text-xs font-semibold text-slate-300">Ay<input v-model="overviewFilters.period" type="month" class="mt-1 block rounded-lg border border-slate-600 bg-slate-800 px-3 py-2 text-sm text-white"></label>
                    <label v-else-if="overviewFilters.mode === 'year'" class="text-xs font-semibold text-slate-300">Yıl<input v-model="overviewFilters.year" type="number" min="2000" max="2100" class="mt-1 block w-32 rounded-lg border border-slate-600 bg-slate-800 px-3 py-2 text-sm text-white"></label>
                    <template v-else><label class="text-xs font-semibold text-slate-300">Başlangıç<input v-model="overviewFilters.from" type="date" class="mt-1 block rounded-lg border border-slate-600 bg-slate-800 px-3 py-2 text-sm text-white"></label><label class="text-xs font-semibold text-slate-300">Bitiş<input v-model="overviewFilters.to" type="date" class="mt-1 block rounded-lg border border-slate-600 bg-slate-800 px-3 py-2 text-sm text-white"></label></template>
                    <button type="button" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-bold text-white hover:bg-emerald-500" @click="submitOverviewFilters">Uygula</button>
                </div>
                <p v-if="overviewFilterError" class="w-full text-xs text-rose-300">{{ overviewFilterError }}</p>
            </div>

            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                <article v-for="card in [
                    { label: 'Kesilen faturalar · KDV hariç', value: overview.totals.invoice_net, detail: `${overview.totals.invoice_count || 0} fatura · KDV dâhil ${money(overview.totals.invoice_gross)}` },
                    { label: 'Fatura KDV toplamı', value: overview.totals.invoice_vat, detail: 'Kesim tarihi seçilen dönemde olan faturalar' },
                    { label: 'Tahsil edilen · KDV hariç', value: overview.totals.collected_net, detail: `${overview.totals.collected_count || 0} tahsilat · KDV dâhil ${money(overview.totals.collected_gross)}` },
                    { label: 'Dönem sonundaki alacak', value: overview.totals.outstanding_net, detail: 'Seçilen dönem sonuna kadar kaydedilmiş tahsilatlar düşülmüştür' },
                    { label: 'Geciken alacak', value: overview.totals.overdue_net, detail: 'Dönem sonunda vadesi geçmiş ve açık kalan faturalar' },
                    { label: 'Fatura kaydı bekleyen', value: overview.totals.uninvoiced_net, detail: 'Seçilen döneme ait, henüz faturası kesilmemiş kayıtlar' },
                ]" :key="card.label" class="rounded-xl border border-slate-700 bg-[#1e293b] p-4"><p class="text-xs font-semibold text-slate-400">{{ card.label }}</p><p class="mt-2 text-xl font-bold">{{ money(card.value) }}</p><p class="mt-1 text-xs text-slate-400">{{ card.detail }}</p></article>
            </div>

            <section class="overflow-hidden rounded-2xl border border-slate-700 bg-[#1e293b]">
                <div class="border-b border-slate-700 p-4"><h2 class="font-bold">Hizmet konularına göre dönem özeti</h2><p class="mt-1 text-xs text-slate-400">Faturalar kesim tarihine, tahsilatlar tahsilat tarihine göre hesaplanır. Alacak ve gecikme dönem sonundaki durumu gösterir.</p></div>
                <div class="grid gap-3 p-4 md:grid-cols-2 xl:grid-cols-3">
                    <article v-for="service in overview.by_service" :key="service.key" class="rounded-xl border border-slate-700 bg-slate-900/30 p-3">
                        <h3 class="font-bold">{{ service.label }}</h3>
                        <dl class="mt-3 grid grid-cols-2 gap-x-3 gap-y-2 text-xs"><dt class="text-slate-400">Faturalar · {{ service.invoice_count }}</dt><dd class="text-right font-semibold">{{ money(service.invoice_net) }}</dd><dt class="text-slate-400">Tahsilat</dt><dd class="text-right font-semibold text-emerald-300">{{ money(service.collected_net) }}</dd><dt class="text-slate-400">Açık alacak</dt><dd class="text-right font-semibold">{{ money(service.outstanding_net) }}</dd><dt class="text-slate-400">Geciken</dt><dd class="text-right font-semibold text-rose-300">{{ money(service.overdue_net) }}</dd></dl>
                    </article>
                </div>
            </section>
        </section>

        <section v-if="section === 'cdhs'" class="space-y-4 rounded-2xl border border-slate-700 bg-[#1e293b] p-5">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div><h2 class="text-lg font-bold">ÇDHS fiyatlandırması</h2><p class="mt-1 text-sm text-slate-400">Ek kapsamı Çevre Takip tesis profilinden alınır. Fiyat ayrıntılarını tesis seçerek veya listeleri açarak görüntüleyin.</p></div>
                <div class="relative w-full sm:w-72">
                    <label class="text-xs text-slate-400">Tesis ara<input v-model="firmSearch" placeholder="Unvanın bir kısmını yazın" class="mt-1 block w-full rounded-lg border border-slate-600 bg-slate-800 px-3 py-2 text-sm text-white" @focus="cdhsListMode = ''"></label>
                    <div v-if="cdhsSearchSuggestions.length" class="absolute z-20 mt-1 max-h-64 w-full overflow-y-auto rounded-lg border border-slate-600 bg-slate-800 shadow-xl">
                        <button v-for="firm in cdhsSearchSuggestions" :key="firm.id" type="button" class="block w-full px-3 py-2 text-left text-sm text-slate-100 hover:bg-slate-700" @click="selectCdhsFirm(firm)">{{ firm.name }}</button>
                    </div>
                </div>
            </div>
            <div v-if="cdhsPricingAvailable" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                <div v-for="card in [
                    { label: 'Düzenli tesis', value: cdhsSelectedCount, money: false },
                    { label: 'Asgari ücret toplamı', value: cdhsSelectedTotal('minimum_wage_amount'), money: true },
                    { label: 'Belge bedeli %5 toplamı', value: cdhsSelectedTotal('document_fee_amount'), money: true },
                    { label: 'Toplam · KDV hariç', value: cdhsSelectedTotal('net_total'), money: true },
                    { label: 'Toplam · KDV dâhil', value: cdhsSelectedTotal('gross_total'), money: true },
                ]" :key="card.label" class="rounded-lg border border-slate-700 bg-slate-900/30 p-3"><p class="text-[11px] text-slate-400">{{ card.label }}</p><p class="mt-1 font-bold">{{ card.money ? money(card.value) : card.value }}</p></div>
            </div>
            <div class="flex flex-wrap gap-2 border-b border-slate-700 pb-3">
                <button type="button" :class="['rounded-lg px-3 py-2 text-sm font-semibold', cdhsListMode === 'regular' ? 'bg-emerald-600 text-white' : 'bg-slate-800 text-slate-300 hover:bg-slate-700']" @click="openCdhsList('regular')">Düzenli tesisler <span class="ml-1 opacity-75">{{ cdhsSelectedCount }}</span></button>
                <button type="button" :class="['rounded-lg px-3 py-2 text-sm font-semibold', cdhsListMode === 'unprocessed' ? 'bg-amber-600 text-white' : 'bg-slate-800 text-slate-300 hover:bg-slate-700']" @click="openCdhsList('unprocessed')">İşlenmemiş tesisler <span class="ml-1 opacity-75">{{ cdhsFirms.length - cdhsSelectedCount }}</span></button>
                <button v-if="cdhsListMode" type="button" class="rounded-lg px-3 py-2 text-sm font-semibold text-slate-400 hover:bg-slate-800" @click="cdhsListMode = ''; focusedCdhsFirmId = ''; firmSearch = ''">Listeyi kapat</button>
            </div>
            <div v-if="cdhsListMode" class="space-y-3">
                <p class="text-xs text-slate-400">{{ cdhsListMode === 'regular' ? 'Düzenli ÇDHS hizmeti işaretlenmiş tesisler.' : cdhsListMode === 'unprocessed' ? 'Düzenli ÇDHS hizmeti henüz işaretlenmemiş tesisler.' : 'Seçilen tesisin fiyat ve vade bilgileri.' }}</p>
                <article v-for="firm in filteredCdhsFirms" :key="firm.id" class="min-w-0 rounded-xl border border-slate-700 bg-slate-900/30 p-4">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0 flex-1"><h3 class="break-words font-bold text-slate-100">{{ firm.name }}</h3><div class="mt-1 flex flex-wrap items-center gap-2 text-xs"><span :class="['rounded-full px-2 py-1 font-semibold', firm.scope_configured ? 'bg-indigo-500/10 text-indigo-200' : 'bg-amber-500/10 text-amber-200']">{{ firm.environment_scope || 'Ek kapsam belirtilmemiş' }}</span><span class="text-slate-500">Çevre Takip’ten</span><details v-if="firm.regular_consulting && firm.pricing?.document_fee_lines?.length" class="font-normal"><summary class="cursor-pointer text-indigo-300">Belge bedeli dökümü</summary><p v-for="line in firm.pricing.document_fee_lines" :key="line.label" class="mt-1 text-[11px] text-slate-400">{{ line.label }} · {{ money(line.unit_net_fee) }} × %5 = {{ money(line.amount) }}</p></details></div></div>
                        <label class="flex shrink-0 items-center gap-2 text-xs font-semibold text-slate-300"><input v-model="cdhsSettings[firm.id].regular_consulting" :disabled="!firm.scope_configured" type="checkbox" aria-label="Düzenli danışmanlık verilen tesis" class="rounded border-slate-500 bg-slate-800 text-emerald-500 disabled:opacity-40">Düzenli ÇDHS</label>
                    </div>
                    <p v-if="!firm.scope_configured" class="mt-3 rounded-lg border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-xs text-amber-100">Kapsam seçilmedi veya tanınmıyor; düzenli listesine alınmadı ve fiyat hesabı bekletiliyor. Kapsamı Çevre Takip’te değerlendirip kaydedin.</p>
                    <div v-if="firm.regular_consulting" class="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-3 xl:grid-cols-5">
                        <div class="rounded-lg bg-slate-800/70 p-2"><p class="text-[10px] text-slate-400">Asgari ücret</p><p class="mt-1 text-sm font-semibold">{{ firm.pricing ? money(firm.pricing.minimum_wage_amount) : '—' }}</p></div>
                        <div class="rounded-lg bg-slate-800/70 p-2"><p class="text-[10px] text-slate-400">Belge bedeli %5</p><p class="mt-1 text-sm font-semibold">{{ firm.cdhs_scope === 'other' ? 'Uygulanmaz' : firm.pricing ? money(firm.pricing.document_fee_amount) : '—' }}</p></div>
                        <div class="rounded-lg bg-slate-800/70 p-2"><p class="text-[10px] text-slate-400">Toplam · KDV hariç</p><p class="mt-1 text-sm font-bold">{{ firm.pricing ? money(firm.pricing.net_total) : firm.cdhs_scope === 'other' && firm.receivable ? money(firm.receivable.net_amount) : '—' }}</p></div>
                        <div class="rounded-lg bg-slate-800/70 p-2"><p class="text-[10px] text-slate-400">KDV %20</p><p class="mt-1 text-sm font-semibold">{{ firm.pricing ? money(firm.pricing.vat_amount) : firm.cdhs_scope === 'other' && firm.receivable ? money(firm.receivable.vat_amount) : '—' }}</p></div>
                        <div class="rounded-lg bg-slate-800/70 p-2"><p class="text-[10px] text-slate-400">Toplam + KDV</p><p class="mt-1 text-sm font-bold">{{ firm.pricing ? money(firm.pricing.gross_total) : firm.cdhs_scope === 'other' && firm.receivable ? money(firm.receivable.gross_amount) : '—' }}</p></div>
                    </div>
                    <div v-if="firm.regular_consulting && firm.receivable" class="mt-3 rounded-lg border border-slate-700 px-3 py-2 text-xs text-slate-300"><strong>{{ firm.receivable.invoice_issued ? `Fatura ${firm.receivable.invoice_number || 'kesildi'}` : 'Vade kaydı' }}</strong> · {{ firm.receivable.invoice_date ? day(firm.receivable.invoice_date) : 'Fatura tarihi yok' }} · Vade {{ firm.receivable.due_days ?? '—' }} gün · Son ödeme {{ firm.receivable.due_date ? day(firm.receivable.due_date) : '—' }}<p class="mt-1 text-emerald-300">Tahsil {{ money(firm.receivable.paid_net) }} · Kalan {{ money(firm.receivable.remaining_net) }}</p></div>
                    <div class="mt-3 flex flex-wrap items-center gap-2"><button class="rounded border border-slate-600 px-3 py-1.5 text-xs font-semibold hover:bg-slate-700" @click="saveCdhsSettings(firm)">Tercihi kaydet</button><template v-if="firm.regular_consulting && firm.pricing && !firm.receivable"><button class="rounded bg-emerald-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-600" @click="prepareCdhsReceivable(firm)">Asgari tutarla kayıt</button><button class="rounded border border-indigo-400/50 px-3 py-1.5 text-xs font-semibold text-indigo-200 hover:bg-indigo-500/10" @click="prepareCdhsSpecialPrice(firm)">Özel fiyat gir</button></template><button v-else-if="firm.regular_consulting && firm.cdhs_scope === 'other' && !firm.receivable" class="rounded border border-slate-600 px-3 py-1.5 text-xs font-semibold text-slate-200 hover:bg-slate-700" @click="prepareCdhsManualReceivable(firm)">Manuel tutar gir</button></div>
                </article>
                <div v-if="!filteredCdhsFirms.length" class="rounded-lg border border-dashed border-slate-600 p-6 text-center text-sm text-slate-400">Bu listede eşleşen tesis yok.</div>
            </div>
            <div v-else class="rounded-lg border border-dashed border-slate-600 p-5 text-center text-sm text-slate-400">Tesis fiyatlarını görmek için adını arayın veya yukarıdaki listelerden birini açın.</div>
        </section>

        <section v-if="section !== 'overview'" id="accounting-monthly-entry" class="rounded-2xl border border-slate-700 bg-[#1e293b] p-5">
            <h2 class="text-lg font-bold">{{ sectionLabel }} · Aylık fatura / vade kaydı</h2>
            <p class="mt-1 text-sm text-slate-400">{{ section === 'cdhs' ? 'ÇDHS tutarı yönetmelik asgari fiyatının altında olamaz. Ek-1/Ek-2 konuları için %5 ekleme uygulanır; liste dışı tesislerde alt sınır net asgari ücretin yarısıdır. Özel fiyat daha yüksek girilebilir.' : 'Ücreti bu hizmet için manuel belirleyin. Vade süresini gün olarak girin; son ödeme tarihi fatura kesim tarihine bu gün sayısı eklenerek hesaplanır.' }}</p>
            <form class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4" @submit.prevent="submitReceivable">
                <div class="relative text-xs font-semibold text-slate-600 dark:text-slate-300" @focusout="event => { if (!event.currentTarget.contains(event.relatedTarget)) accountingFirmSearchFocused = false; }" @keydown.esc="accountingFirmSearchFocused = false">
                    <label for="accounting-firm-search">Tesis</label>
                    <input id="accounting-firm-search" v-model="accountingFirmSearch" required autocomplete="off" placeholder="Tesis adının bir kısmını yazın" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-600 dark:bg-slate-800 dark:text-white" @focus="accountingFirmSearchFocused = true" @input="entry.firm_id = ''">
                    <ul v-if="accountingFirmSearchFocused && accountingFirmSearch.trim().length >= 2" class="absolute z-30 mt-1 max-h-64 w-full overflow-auto rounded-lg border border-slate-300 bg-white shadow-lg dark:border-slate-600 dark:bg-slate-800">
                        <li v-for="firm in accountingFirmMatches" :key="firm.id"><button type="button" class="w-full px-3 py-2 text-left text-sm text-slate-800 hover:bg-slate-100 focus:bg-slate-100 dark:text-slate-100 dark:hover:bg-slate-700 dark:focus:bg-slate-700" @mousedown.prevent @click="selectAccountingFirm(firm)">{{ firm.name }}</button></li>
                        <li v-if="!accountingFirmMatches.length" class="px-3 py-2 text-sm font-normal text-slate-500 dark:text-slate-400">Eşleşen tesis yok.</li>
                    </ul>
                    <p v-if="accountingFirmSearch && !entry.firm_id" class="mt-1 text-[11px] font-normal text-slate-500 dark:text-slate-400">Devam etmek için listeden bir tesis seçin.</p>
                </div>
                <label class="text-xs font-semibold text-slate-300">Hizmet ayı
                    <input v-model="entry.period_month" required type="month" class="mt-1 w-full rounded-lg border border-slate-600 bg-slate-800 px-3 py-2 text-sm text-white">
                </label>
                <label class="text-xs font-semibold text-slate-300">Vade süresi (gün)
                    <input v-model="entry.due_days" required min="0" max="3650" step="1" type="number" placeholder="Örn. 30" class="mt-1 w-full rounded-lg border border-slate-600 bg-slate-800 px-3 py-2 text-sm text-white">
                </label>
                <div class="text-xs font-semibold text-slate-300">
                    <template v-if="section === 'cdhs' && selectedCdhsFirm?.pricing">
                        <span>ÇDHS fiyatlandırması</span>
                        <div class="mt-1 flex gap-2">
                            <button type="button" :class="['rounded-lg border px-3 py-2', entry.cdhs_pricing_mode === 'formula' ? 'border-emerald-500 bg-emerald-500/10 text-emerald-200' : 'border-slate-600 text-slate-300']" @click="setCdhsPricingMode('formula')">Yönetmelik asgari tutarı</button>
                            <button type="button" :class="['rounded-lg border px-3 py-2', entry.cdhs_pricing_mode === 'special' ? 'border-indigo-400 bg-indigo-500/10 text-indigo-200' : 'border-slate-600 text-slate-300']" @click="setCdhsPricingMode('special')">Özel fiyat gir</button>
                        </div>
                        <span class="mt-2 block text-[11px] font-normal text-slate-400">Bakanlık alt sınırı: {{ money(selectedCdhsMinimum) }} (KDV hariç)</span>
                        <input v-model="entry.net_amount" required min="0.01" step="0.01" type="number" :readonly="entry.cdhs_pricing_mode === 'formula'" :class="['mt-1 w-full rounded-lg border bg-slate-800 px-3 py-2 text-sm text-white', entry.cdhs_pricing_mode === 'formula' ? 'border-slate-700 opacity-80' : 'border-slate-600']" :placeholder="entry.cdhs_pricing_mode === 'special' ? 'Alt sınırın üzerinde özel tutar' : 'Yönetmelik asgari tutarı'">
                        <span v-if="entry.cdhs_pricing_mode === 'special' && isSpecialCdhsAmountBelowMinimum" class="mt-1 block font-normal text-rose-300">Özel fiyat, Bakanlık alt sınırından düşük olamaz.</span>
                    </template>
                    <template v-else>
                        <span>{{ section === 'cdhs' ? 'Manuel tutar (KDV hariç)' : 'Aylık tutar (KDV hariç)' }}</span>
                        <input v-model="entry.net_amount" required min="0.01" step="0.01" type="number" class="mt-1 w-full rounded-lg border border-slate-600 bg-slate-800 px-3 py-2 text-sm text-white">
                    </template>
                </div>
                <label class="flex items-center gap-2 text-sm text-slate-300 lg:col-span-4">
                    <input v-model="entry.invoice_issued" type="checkbox" class="rounded border-slate-500 bg-slate-800 text-emerald-500">
                    Fatura kesildi
                </label>
                <template v-if="entry.invoice_issued">
                    <label class="text-xs font-semibold text-slate-300">Fatura numarası
                        <input v-model="entry.invoice_number" required class="mt-1 w-full rounded-lg border border-slate-600 bg-slate-800 px-3 py-2 text-sm text-white">
                    </label>
                    <label class="text-xs font-semibold text-slate-300">Fatura kesim tarihi
                        <input v-model="entry.invoice_date" required type="date" class="mt-1 w-full rounded-lg border border-slate-600 bg-slate-800 px-3 py-2 text-sm text-white">
                    </label>
                </template>
                <p class="text-xs text-slate-400 lg:col-span-2">Hesaplanan son ödeme tarihi: <strong class="text-slate-200">{{ calculatedDueDate ? day(calculatedDueDate) : (entry.invoice_issued ? 'Fatura tarihi ve vade süresi girin' : 'Fatura kesildiğinde hesaplanır') }}</strong></p>
                <label class="text-xs font-semibold text-slate-300 lg:col-span-2">Not
                    <input v-model="entry.note" class="mt-1 w-full rounded-lg border border-slate-600 bg-slate-800 px-3 py-2 text-sm text-white">
                </label>
                <p v-if="entry.errors.firm_id || entry.errors.period_month || entry.errors.due_days || entry.errors.net_amount || entry.errors.invoice_date" class="text-sm text-rose-300 lg:col-span-4">{{ entry.errors.firm_id || entry.errors.period_month || entry.errors.due_days || entry.errors.net_amount || entry.errors.invoice_date }}</p>
                <div class="flex flex-wrap items-center justify-between gap-3 lg:col-span-4">
                    <p class="text-xs text-slate-400">KDV %20 · KDV dâhil tutar: {{ money(Number(entry.net_amount || 0) * 1.2) }}</p>
                    <button :disabled="entry.processing || isSpecialCdhsAmountBelowMinimum" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-bold text-white hover:bg-emerald-500 disabled:opacity-50">Vade kaydet</button>
                </div>
            </form>
        </section>

        <section v-if="section !== 'overview'" class="rounded-2xl border border-slate-700 bg-[#1e293b] p-5">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <div><h2 class="text-lg font-bold">{{ period }} vade ve tahsilatlar</h2><p class="text-sm text-slate-400">{{ receivables.length }} tesis kaydı</p></div>
            </div>
            <div v-if="!receivables.length" class="rounded-lg border border-dashed border-slate-600 p-8 text-center text-sm text-slate-400">Bu dönem için henüz vade kaydı yok. Tahsilat girişi, kayıt oluşturulduktan sonra ilgili tesis kartındaki “Tahsilat ekle” alanından yapılır.</div>
            <div v-else class="space-y-3">
                <article v-for="record in receivables" :key="record.id" class="rounded-xl border border-slate-700 bg-slate-900/30 p-4">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0"><h3 class="break-words font-bold">{{ record.firm_name }}</h3><p v-if="record.cdhs_pricing_mode === 'special'" class="mt-1 text-xs font-semibold text-indigo-300">Özel ÇDHS fiyatı · Bakanlık alt sınırı {{ money(record.statutory_minimum_net_amount) }} (KDV hariç)</p><p class="mt-1 text-xs text-slate-400">{{ record.invoice_date ? `Fatura kesim: ${day(record.invoice_date)} · ` : '' }}Vade {{ record.due_days === null ? 'süresi belirtilmemiş' : `${record.due_days} gün` }} · Son ödeme {{ record.due_date ? day(record.due_date) : 'fatura kesilince hesaplanacak' }} · {{ record.invoice_issued ? `Fatura ${record.invoice_number || ''}` : 'Fatura bilgisi girilmedi' }}</p></div>
                        <span :class="['rounded-full px-3 py-1 text-xs font-bold', statusClass(record.status)]">{{ statusLabel(record.status) }}</span>
                    </div>
                    <div class="mt-4 grid gap-2 text-sm sm:grid-cols-2 lg:grid-cols-5">
                        <div><span class="block text-xs text-slate-400">KDV hariç</span><strong>{{ money(record.net_amount) }}</strong></div>
                        <div><span class="block text-xs text-slate-400">KDV (%{{ record.vat_rate }})</span><strong>{{ money(record.vat_amount) }}</strong></div>
                        <div><span class="block text-xs text-slate-400">KDV dâhil</span><strong>{{ money(record.gross_amount) }}</strong></div>
                        <div><span class="block text-xs text-slate-400">Tahsil edilen · KDV hariç</span><strong>{{ money(record.paid_net) }}</strong></div>
                        <div><span class="block text-xs text-slate-400">Kalan · KDV hariç</span><strong>{{ money(record.remaining_net) }}</strong></div>
                    </div>
                    <div v-if="record.payments.length" class="mt-3 space-y-1 border-t border-slate-700 pt-3 text-xs text-slate-300">
                        <p v-for="payment in record.payments" :key="payment.id">{{ day(payment.paid_on) }} · {{ money(payment.net_amount) }} + KDV {{ money(payment.vat_amount) }} = {{ money(payment.gross_amount) }}<span v-if="payment.reference"> · {{ payment.reference }}</span></p>
                    </div>
                    <form v-if="record.remaining_net > 0" class="mt-4 border-t border-slate-700 pt-3" @submit.prevent="submitPayment(record)">
                        <h4 class="mb-2 text-sm font-bold text-emerald-300">Tahsilat ekle <span class="font-normal text-slate-400">· kalan {{ money(record.remaining_net) }} (KDV hariç)</span></h4>
                        <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                            <label class="text-xs text-slate-400">Tahsilat tarihi<input v-model="paymentForm(record).paid_on" required type="date" class="mt-1 w-full rounded-lg border border-slate-600 bg-slate-800 px-3 py-2 text-sm text-white"></label>
                            <label class="text-xs text-slate-400">Tahsilat tutarı (KDV hariç)<input v-model="paymentForm(record).net_amount" required min="0.01" :max="record.remaining_net" step="0.01" type="number" placeholder="Tutar" class="mt-1 w-full rounded-lg border border-slate-600 bg-slate-800 px-3 py-2 text-sm text-white"></label>
                            <label class="text-xs text-slate-400">Dekont / açıklama<input v-model="paymentForm(record).reference" placeholder="İsteğe bağlı" class="mt-1 w-full rounded-lg border border-slate-600 bg-slate-800 px-3 py-2 text-sm text-white"></label>
                            <button class="self-end rounded-lg border border-emerald-500/50 px-3 py-2 text-sm font-bold text-emerald-300 hover:bg-emerald-500/10">Tahsilatı kaydet</button>
                        </div>
                    </form>
                </article>
            </div>
        </section>

        <section v-if="section === 'cdhs'" class="rounded-2xl border border-slate-700 bg-[#1e293b] p-4">
            <details>
                <summary class="cursor-pointer text-sm font-bold text-slate-200">Çevre izin ve lisans konu eşitleme <span class="ml-1 text-xs font-normal text-slate-400">· {{ incomingTopicRequests.length + outgoingTopicRequests.length }} bekleyen</span></summary>
                <p class="mt-2 text-xs text-slate-400">Sadece izin/lisans konuları ortaklaşır; değişiklikler onaylanınca uygulanır.</p>
            <div v-if="incomingTopicRequests.length" class="mt-4 space-y-3">
                <article v-for="request in incomingTopicRequests" :key="request.id" class="rounded-xl border border-amber-500/30 bg-amber-500/5 p-4">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div><h3 class="font-bold">{{ request.firm_name }}</h3><p class="mt-1 text-xs text-slate-400">Çevre Takip tarafından · {{ request.requested_by }} · {{ new Date(request.created_at).toLocaleString('tr-TR') }}</p></div>
                        <div v-if="request.can_decide" class="flex gap-2">
                            <button class="rounded-lg bg-emerald-600 px-3 py-2 text-xs font-bold text-white" @click="decide(request, 'accept')">Onayla</button>
                            <button class="rounded-lg border border-rose-500/50 px-3 py-2 text-xs font-bold text-rose-300" @click="decide(request, 'reject')">Reddet</button>
                        </div>
                    </div>
                    <div class="mt-3 grid gap-3 text-xs sm:grid-cols-2">
                        <div><p class="mb-1 font-bold text-slate-400">Onaylı konular</p><p>{{ topicNames(request.before_topics).join(' · ') || 'Konu seçilmemiş' }}</p></div>
                        <div><p class="mb-1 font-bold text-amber-300">Önerilen konular</p><p>{{ topicNames(request.proposed_topics).join(' · ') || 'Konu seçilmemiş' }}</p></div>
                    </div>
                </article>
            </div>
            <div v-else class="mt-4 rounded-lg bg-slate-900/30 p-4 text-sm text-slate-400">Muhasebe onayı bekleyen konu değişikliği yok.</div>
            <div v-if="outgoingTopicRequests.length" class="mt-3 rounded-lg border border-indigo-500/30 bg-indigo-500/5 p-4">
                <p class="text-sm font-bold">Çevre Takip onayı bekleyen {{ outgoingTopicRequests.length }} talep</p>
                <p v-for="request in outgoingTopicRequests" :key="request.id" class="mt-2 text-xs text-slate-300">{{ request.firm_name }} · {{ topicNames(request.proposed_topics).join(' · ') || 'Konu seçilmemiş' }}</p>
            </div>
            <details v-if="recentTopicRequests.length" class="mt-3 rounded-lg border border-slate-700 p-4">
                <summary class="cursor-pointer text-sm font-semibold text-slate-300">Sonuçlanan konu değişiklikleri ({{ recentTopicRequests.length }})</summary>
                <div class="mt-3 space-y-3">
                    <article v-for="request in recentTopicRequests" :key="request.id" class="border-t border-slate-700 pt-3 text-xs">
                        <p class="font-bold">{{ request.firm_name }} · {{ request.status === 'accepted' ? 'Onaylandı' : 'Reddedildi' }}</p>
                        <p class="mt-1 text-slate-400">Talep eden {{ request.requested_by }} · {{ request.decided_by || 'Bilinmiyor' }} · {{ request.decided_at ? new Date(request.decided_at).toLocaleString('tr-TR') : '' }}</p>
                        <p class="mt-1 text-slate-300">Önce: {{ topicNames(request.before_topics).join(' · ') || 'Konu seçilmemiş' }}</p>
                        <p class="mt-1 text-slate-300">Öneri: {{ topicNames(request.proposed_topics).join(' · ') || 'Konu seçilmemiş' }}</p>
                        <p v-if="request.decision_note" class="mt-1 text-amber-200">Not: {{ request.decision_note }}</p>
                    </article>
                </div>
            </details>
            <div class="mt-5 grid gap-4 border-t border-slate-700 pt-4 md:grid-cols-[minmax(220px,1fr)_2fr]">
                <label class="text-xs font-semibold text-slate-300">Konu değişikliği yapılacak tesis
                    <select v-model="selectedFirmId.value" class="mt-1 w-full rounded-lg border border-slate-600 bg-slate-800 px-3 py-2 text-sm text-white">
                        <option v-for="firm in firms" :key="firm.id" :value="firm.id">{{ firm.name }}</option>
                    </select>
                </label>
                <div v-if="selectedFirm" class="grid gap-4 sm:grid-cols-2">
                    <fieldset><legend class="mb-2 text-xs font-bold text-slate-300">Çevre izin konuları</legend><div class="max-h-52 space-y-1 overflow-y-auto rounded-lg border border-slate-700 p-2">
                        <label v-for="topic in permitTopics" :key="topic.key" class="flex gap-2 text-xs text-slate-300"><input v-model="topicSelection.permit_topic_keys" type="checkbox" :value="topic.key" class="rounded border-slate-500 bg-slate-800 text-emerald-500">{{ topic.label }}</label>
                    </div></fieldset>
                    <fieldset><legend class="mb-2 text-xs font-bold text-slate-300">Çevre lisans konuları</legend><div class="max-h-52 space-y-1 overflow-y-auto rounded-lg border border-slate-700 p-2">
                        <label v-for="topic in licenseTopics" :key="topic.key" class="flex gap-2 text-xs text-slate-300"><input v-model="topicSelection.license_topic_keys" type="checkbox" :value="topic.key" class="rounded border-slate-500 bg-slate-800 text-emerald-500">{{ topic.label }}</label>
                    </div></fieldset>
                    <div class="sm:col-span-2"><button class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-bold text-white hover:bg-indigo-500" @click="submitTopicProposal">Çevre Takip onayına gönder</button><p class="mt-1 text-xs text-slate-400">Talep kabul edilmeden tesisin ortak konu kaydı değişmez.</p></div>
                </div>
            </div>
            </details>
        </section>
    </div>
</template>

<style>
html:not(.dark) .accounting-page {
    color: #334155;
}

html:not(.dark) .accounting-page [class~="bg-[#1e293b]"] {
    background-color: #fff;
}

html:not(.dark) .accounting-page [class~="bg-slate-900/30"],
html:not(.dark) .accounting-page [class~="bg-slate-900/40"] {
    background-color: #f8fafc;
}

html:not(.dark) .accounting-page [class~="bg-slate-800/70"] {
    background-color: #f1f5f9;
}

html:not(.dark) .accounting-page [class~="bg-slate-800"] {
    background-color: #fff;
}

html:not(.dark) .accounting-page [class~="text-slate-100"] {
    color: #0f172a;
}

html:not(.dark) .accounting-page [class~="text-slate-200"] {
    color: #1e293b;
}

html:not(.dark) .accounting-page [class~="text-slate-300"] {
    color: #334155;
}

html:not(.dark) .accounting-page [class~="text-slate-400"],
html:not(.dark) .accounting-page [class~="text-slate-500"] {
    color: #64748b;
}

html:not(.dark) .accounting-page [class~="border-slate-700"] {
    border-color: #e2e8f0;
}

html:not(.dark) .accounting-page [class~="border-slate-600"] {
    border-color: #cbd5e1;
}

html:not(.dark) .accounting-page input:not([type="checkbox"]),
html:not(.dark) .accounting-page select,
html:not(.dark) .accounting-page textarea {
    color: #0f172a;
    color-scheme: light;
}
</style>
