<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import PlatformLayout from '@/layouts/PlatformLayout.vue';

defineOptions({ layout: PlatformLayout });
const props = defineProps({ weekStart: String, weekEnd: String, weekSentCount: Number, followupDueCount: Number, followupOverdueCount: Number, followups: Array, weeklyOffers: Array, offers: Array, tags: Array, sourceOptions: Array, statusOptions: Array, pendingDeletionRequests: Array });
const page = usePage();
const isAdmin = computed(() => page.props.auth?.user?.role === 'admin');
const deletionForm = useForm({ reason: '' });
const deletionTarget = ref(null);
const noteTarget = ref(null);
const noteDraft = ref('');
const noteMode = ref('add');
const noteSaving = ref(false);
const contactTarget = ref(null);
const contactMode = ref('phone');
const contactLinksEnabled = ref(false);
const reviewingDeletionId = ref(null);
const dateTimeFormat = new Intl.DateTimeFormat('tr-TR', { dateStyle: 'medium', timeStyle: 'short' });
const formatDateTime = value => value ? dateTimeFormat.format(new Date(value)) : '—';
function openDeletionRequest(offer) {
    deletionForm.reset();
    deletionForm.clearErrors();
    deletionTarget.value = offer;
}
function openNote(offer) {
    noteTarget.value = offer;
    noteDraft.value = '';
    noteMode.value = 'add';
}
function editOfferNote() {
    if (!noteTarget.value) return;
    noteMode.value = 'edit';
    noteDraft.value = noteTarget.value.note || '';
}
function saveOfferNote() {
    if (!noteTarget.value || !noteDraft.value.trim()) return;
    noteSaving.value = true;
    const offer = noteTarget.value;
    router[noteMode.value === 'edit' ? 'put' : 'post'](`/api/teklifler/${offer.id}/not`, { note: noteDraft.value.trim() }, {
        preserveScroll: true,
        onSuccess: () => { noteTarget.value = null; noteDraft.value = ''; },
        onFinish: () => { noteSaving.value = false; },
    });
}
function contactValues(offer, type) {
    const primary = type === 'phone' ? offer.contact_phone : offer.contact_email;
    const additional = type === 'phone' ? offer.additional_phones : offer.additional_emails;
    return [primary, ...(additional || [])].map(value => String(value || '').trim()).filter(Boolean);
}
function openContact(offer, type) {
    const values = contactValues(offer, type);
    if (!values.length) return;
    contactMode.value = type;
    const isMobile = window.matchMedia('(max-width: 767px)').matches;
    contactLinksEnabled.value = isMobile;
    if (isMobile && values.length === 1) {
        window.location.href = type === 'phone' ? phoneHref(values[0]) : emailHref(values[0]);
        return;
    }
    contactTarget.value = offer;
}
const openPhone = offer => openContact(offer, 'phone');
const openEmail = offer => openContact(offer, 'email');
function sendDeletionRequest() {
    if (!deletionTarget.value || !deletionForm.reason.trim()) return;
    deletionForm.transform(data => ({ ...data, reason: data.reason.trim() }))
        .post(`/api/teklifler/${deletionTarget.value.id}/silme-talebi`, {
            preserveScroll: true,
            onSuccess: () => { deletionTarget.value = null; deletionForm.reset(); },
        });
}
function decideDeletionRequest(request, decision) {
    if (decision === 'approve' && !window.confirm(`“${request.offer?.customer_name || 'Teklif'}” kaydı kalıcı olarak silinecek. Onaylıyor musunuz?`)) return;
    reviewingDeletionId.value = request.id;
    router.post(`/api/teklif-silme-talepleri/${request.id}/${decision}`, {}, {
        preserveScroll: true,
        onFinish: () => { reviewingDeletionId.value = null; },
    });
}
const tab = ref('followups');
const activeFilter = ref('');
const filters = ref({ customer: '', customerType: '', tag: '', source: '', sentFrom: '', sentTo: '', inquiryFrom: '', inquiryTo: '', followFrom: '', followTo: '', preparer: '', status: '', amountFrom: '', amountTo: '', note: '' });
const sortBy = ref('sent_date');
const sortDirection = ref('desc');
const revealed = ref(new Set());
const expandedMobileOffers = ref(new Set());
const dateFormat = new Intl.DateTimeFormat('tr-TR', { day: 'numeric', month: 'short', year: 'numeric' });
const moneyFormat = new Intl.NumberFormat('tr-TR', { style: 'currency', currency: 'TRY' });
const formatDay = value => value ? dateFormat.format(new Date(`${String(value).slice(0, 10)}T12:00:00`)) : '—';
const formatMoney = value => moneyFormat.format(Number(value || 0));
const phoneHref = value => `tel:${String(value || '').replace(/[^\d+]/g, '')}`;
const emailHref = value => `mailto:${String(value || '').trim()}`;
const statusLabel = value => ({ olumlu: 'Olumlu', sozlesme_yenileme: 'Sözleşme yenileme', olumsuz: 'Olumsuz', bekleniyor: 'Değerlendiriliyor', iptal: 'İptal' }[value] || value);
const sourceLabel = offer => `${props.sourceOptions.find(item => item.value === offer.source_type)?.label || '—'}${offer.source_detail ? ` · ${offer.source_detail}` : ''}`;
const statusClass = value => ({ olumlu: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300', sozlesme_yenileme: 'bg-teal-100 text-teal-800 dark:bg-teal-500/15 dark:text-teal-300', olumsuz: 'bg-rose-100 text-rose-800 dark:bg-rose-500/15 dark:text-rose-300', bekleniyor: 'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300', iptal: 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-200' }[value] || 'bg-slate-100 text-slate-700');
const followUpLabel = offer => offer.follow_up_state === 'overdue' ? 'Gecikti' : offer.follow_up_state === 'today' ? 'Bugün takip' : 'Takip';
const preparerOptions = computed(() => [...new Set(props.offers.map(offer => offer.preparer).filter(Boolean))].sort((a, b) => a.localeCompare(b, 'tr-TR')));
const filteredTagOptions = computed(() => {
    const query = filters.value.tag.trim().toLocaleLowerCase('tr-TR');
    return props.tags.filter(tag => !query || tag.toLocaleLowerCase('tr-TR').includes(query)).slice(0, 12);
});
const activeFilterCount = computed(() => Object.values(filters.value).filter(value => Boolean(String(value ?? '').trim())).length);
const toggleFilter = key => { activeFilter.value = activeFilter.value === key ? '' : key; };
const hasFilter = key => ({
    customer: Boolean(filters.value.customer || filters.value.customerType),
    tags: Boolean(filters.value.tag), source: Boolean(filters.value.source),
    sent_date: Boolean(filters.value.sentFrom || filters.value.sentTo || filters.value.inquiryFrom || filters.value.inquiryTo),
    follow_up_date: Boolean(filters.value.followFrom || filters.value.followTo),
    preparer: Boolean(filters.value.preparer), status: Boolean(filters.value.status),
    net_amount: Boolean(filters.value.amountFrom || filters.value.amountTo), note: Boolean(filters.value.note),
}[key] || false);
const toggleSort = field => {
    if (sortBy.value === field) sortDirection.value = sortDirection.value === 'asc' ? 'desc' : 'asc';
    else {
        sortBy.value = field;
        sortDirection.value = ['sent_date', 'inquiry_date', 'follow_up_date', 'net_amount'].includes(field) ? 'desc' : 'asc';
    }
};
const sortIndicator = field => sortBy.value !== field ? '' : sortDirection.value === 'asc' ? '↑' : '↓';
const visibleOffers = computed(() => {
    const rows = tab.value === 'followups' ? props.followups : tab.value === 'weekly' ? props.weeklyOffers : props.offers;
    const customerQuery = filters.value.customer.trim().toLocaleLowerCase('tr-TR');
    const noteQuery = filters.value.note.trim().toLocaleLowerCase('tr-TR');
    const filtered = rows.filter(offer => {
        const tags = offer.tags || [];
        const name = String(offer.customer_name || '').toLocaleLowerCase('tr-TR');
        const note = String(offer.note || '').toLocaleLowerCase('tr-TR');
        const sentDateMatches = (!filters.value.sentFrom && !filters.value.sentTo) || (offer.sent_date && (!filters.value.sentFrom || offer.sent_date >= filters.value.sentFrom) && (!filters.value.sentTo || offer.sent_date <= filters.value.sentTo));
        const inquiryDateMatches = (!filters.value.inquiryFrom && !filters.value.inquiryTo) || (offer.inquiry_date && (!filters.value.inquiryFrom || offer.inquiry_date >= filters.value.inquiryFrom) && (!filters.value.inquiryTo || offer.inquiry_date <= filters.value.inquiryTo));
        const followDateMatches = (!filters.value.followFrom && !filters.value.followTo) || (offer.follow_up_date && (!filters.value.followFrom || offer.follow_up_date >= filters.value.followFrom) && (!filters.value.followTo || offer.follow_up_date <= filters.value.followTo));
        const amount = offer.net_amount === null || offer.net_amount === undefined ? null : Number(offer.net_amount);
        const amountMatches = (!filters.value.amountFrom && !filters.value.amountTo) || (amount !== null && (!filters.value.amountFrom || amount >= Number(filters.value.amountFrom)) && (!filters.value.amountTo || amount <= Number(filters.value.amountTo)));
        return (!customerQuery || name.includes(customerQuery))
            && (!filters.value.customerType || offer.customer_type === filters.value.customerType)
            && (!filters.value.status || offer.status === filters.value.status)
            && (!filters.value.tag || tags.some(tag => tag.toLocaleLowerCase('tr-TR').includes(filters.value.tag.toLocaleLowerCase('tr-TR'))))
            && (!filters.value.source || offer.source_type === filters.value.source)
            && (!filters.value.preparer || offer.preparer === filters.value.preparer)
            && (!noteQuery || note.includes(noteQuery))
            && sentDateMatches && inquiryDateMatches && followDateMatches && amountMatches;
    });
    const fieldValue = offer => {
        if (sortBy.value === 'tags') return (offer.tags || []).join(', ');
        if (sortBy.value === 'source_type') return sourceLabel(offer);
        return offer[sortBy.value];
    };
    return filtered.sort((a, b) => {
        const left = fieldValue(a);
        const right = fieldValue(b);
        let result = 0;
        if (['net_amount'].includes(sortBy.value)) result = (Number(left ?? -Infinity) - Number(right ?? -Infinity));
        else if (['_date'].some(suffix => sortBy.value.endsWith(suffix))) result = String(left || '').localeCompare(String(right || ''));
        else result = String(left || '').localeCompare(String(right || ''), 'tr-TR', { numeric: true, sensitivity: 'base' });
        return sortDirection.value === 'asc' ? result : -result;
    });
});
const togglePrice = id => {
    const next = new Set(revealed.value);
    next.has(id) ? next.delete(id) : next.add(id);
    revealed.value = next;
};
const toggleMobileOfferDetails = id => {
    const next = new Set(expandedMobileOffers.value);
    next.has(id) ? next.delete(id) : next.add(id);
    expandedMobileOffers.value = next;
};
const rangeText = computed(() => `${formatDay(props.weekStart)} – ${formatDay(props.weekEnd)}`);
const resetFilters = () => {
    filters.value = { customer: '', customerType: '', tag: '', source: '', sentFrom: '', sentTo: '', inquiryFrom: '', inquiryTo: '', followFrom: '', followTo: '', preparer: '', status: '', amountFrom: '', amountTo: '', note: '' };
    activeFilter.value = '';
};
</script>

<template>
    <Head title="Teklif Takip" />
    <div class="mx-auto max-w-7xl space-y-5">
        <header class="flex flex-wrap items-end justify-between gap-3">
            <div><p class="text-xs font-bold uppercase tracking-widest text-brand-700 dark:text-brand-400">Ulus Çevre</p><h1 class="mt-1 text-2xl font-extrabold tracking-tight text-slate-900 dark:text-white">Teklif Takip</h1><p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Haftalık teklifleri ve takip tarihlerini yönetin.</p></div>
            <Link href="/teklif-takip/yeni" class="rounded-lg bg-brand-600 px-4 py-2.5 font-semibold text-white shadow-sm hover:bg-brand-700">+ Yeni Teklif</Link>
        </header>

        <p v-if="page.props.flash?.success" class="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">{{ page.props.flash.success }}</p>

        <section class="grid grid-cols-3 gap-2 sm:gap-3">
            <button type="button" class="rounded-xl border border-slate-200 bg-white p-2.5 text-left shadow-sm transition hover:border-brand-400 sm:p-4 dark:border-slate-700 dark:bg-[#1e293b]" @click="tab = 'weekly'"><p class="text-[10px] leading-tight text-slate-500 sm:text-sm dark:text-slate-400">Bu hafta gönderilen</p><p class="mt-1 text-xl font-extrabold text-slate-900 sm:text-2xl dark:text-white">{{ weekSentCount }}</p><p class="mt-1 hidden text-xs text-slate-500 sm:block">{{ rangeText }}</p></button>
            <button type="button" class="rounded-xl border border-slate-200 bg-white p-2.5 text-left shadow-sm transition hover:border-amber-400 sm:p-4 dark:border-slate-700 dark:bg-[#1e293b]" @click="tab = 'followups'"><p class="text-[10px] leading-tight text-slate-500 sm:text-sm dark:text-slate-400">Takip tarihi bugün</p><p class="mt-1 text-xl font-extrabold text-amber-600 sm:text-2xl">{{ followupDueCount }}</p><p class="mt-1 hidden text-xs text-slate-500 sm:block">Yanıt beklenen teklifler</p></button>
            <button type="button" class="rounded-xl border border-slate-200 bg-white p-2.5 text-left shadow-sm transition hover:border-rose-400 sm:p-4 dark:border-slate-700 dark:bg-[#1e293b]" @click="tab = 'followups'"><p class="text-[10px] leading-tight text-slate-500 sm:text-sm dark:text-slate-400">Takibi geciken</p><p class="mt-1 text-xl font-extrabold text-rose-600 sm:text-2xl">{{ followupOverdueCount }}</p><p class="mt-1 hidden text-xs text-slate-500 sm:block">Tarihi geçmiş teklifler</p></button>
        </section>

        <section v-if="isAdmin && pendingDeletionRequests?.length" class="space-y-3 rounded-xl border border-rose-300 bg-rose-50 p-4 dark:border-rose-500/40 dark:bg-rose-500/10">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div><h2 class="font-bold text-rose-950 dark:text-rose-100">Teklif silme onayları</h2><p class="text-xs text-rose-800 dark:text-rose-200">Onay vermeden teklifler kaldırılmaz.</p></div>
                <span class="rounded-full bg-rose-200 px-2.5 py-1 text-xs font-bold text-rose-950 dark:bg-rose-400/20 dark:text-rose-100">{{ pendingDeletionRequests.length }} bekleyen</span>
            </div>
            <article v-for="request in pendingDeletionRequests" :key="request.id" class="rounded-lg border border-rose-200 bg-white p-3 dark:border-rose-500/30 dark:bg-slate-900/40">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0 space-y-1">
                        <h3 class="font-semibold text-slate-900 dark:text-white">{{ request.offer?.customer_name || 'Teklif kaydı' }}</h3>
                        <p class="text-xs text-slate-600 dark:text-slate-300">{{ (request.offer?.tags || []).join(' · ') || 'Konu belirtilmemiş' }} · Teklif tarihi: {{ formatDay(request.offer?.sent_date) }}</p>
                        <p class="whitespace-pre-wrap rounded bg-rose-50 p-2 text-sm text-rose-950 dark:bg-rose-950/30 dark:text-rose-100"><strong>Silme notu:</strong> {{ request.reason }}</p>
                        <p class="text-xs text-slate-500 dark:text-slate-400">Talep eden: {{ request.requested_by }} · {{ formatDateTime(request.created_at) }}</p>
                    </div>
                    <div class="flex shrink-0 gap-2">
                        <button type="button" :disabled="reviewingDeletionId === request.id" class="rounded-lg bg-rose-700 px-3 py-2 text-xs font-semibold text-white disabled:opacity-50" @click="decideDeletionRequest(request, 'approve')">Onayla ve sil</button>
                        <button type="button" :disabled="reviewingDeletionId === request.id" class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold dark:border-slate-600 disabled:opacity-50" @click="decideDeletionRequest(request, 'reject')">Reddet</button>
                    </div>
                </div>
            </article>
        </section>

        <section class="relative rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-[#1e293b]" @click="activeFilter = ''">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 p-4 dark:border-slate-700">
                <div><h2 class="font-bold text-slate-900 dark:text-white">Teklif listesi</h2><p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Fiyatlar başlangıçta gizlidir; görmek için göz simgesini seçin.</p></div>
                <div class="flex flex-wrap gap-2" role="tablist" aria-label="Teklif listesi görünümü">
                    <button v-for="item in [{ key: 'followups', label: 'Takip gerekenler' }, { key: 'weekly', label: 'Bu hafta gönderilen' }, { key: 'all', label: 'Tüm teklifler' }]" :key="item.key" type="button" :aria-selected="tab === item.key" :class="['rounded-lg px-3 py-2 text-xs font-semibold', tab === item.key ? 'bg-brand-600 text-white' : 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200']" @click="tab = item.key">{{ item.label }}</button>
                </div>
            </div>

            <div class="flex min-h-9 items-center justify-between gap-2 border-b border-slate-200 px-4 py-2 dark:border-slate-700"><p class="text-xs text-slate-500 dark:text-slate-400">{{ visibleOffers.length }} kayıt<span v-if="activeFilterCount"> · {{ activeFilterCount }} filtre etkin</span></p><button v-if="activeFilterCount" type="button" class="text-xs font-semibold text-brand-700 underline dark:text-brand-300" @click="resetFilters">Filtreleri temizle</button></div>

            <details class="border-b border-slate-200 md:hidden dark:border-slate-700">
                <summary class="cursor-pointer list-none px-4 py-3 text-sm font-semibold text-slate-700 dark:text-slate-200">Filtrele ve sırala<span v-if="activeFilterCount" class="ml-2 rounded-full bg-brand-100 px-2 py-0.5 text-xs text-brand-800 dark:bg-brand-500/20 dark:text-brand-200">{{ activeFilterCount }}</span></summary>
                <div class="grid grid-cols-2 gap-3 px-4 pb-4">
                    <label class="col-span-2 text-xs font-medium text-slate-600 dark:text-slate-300">Müşteri / tesis<input v-model="filters.customer" type="search" placeholder="Unvan ara" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-900 dark:text-white"></label>
                    <label class="text-xs font-medium text-slate-600 dark:text-slate-300">Kayıt türü<select v-model="filters.customerType" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-2 py-2 text-sm dark:border-slate-600 dark:bg-slate-900 dark:text-white"><option value="">Tümü</option><option value="existing">Mevcut tesis</option><option value="prospect">Müşteri adayı</option></select></label>
                    <label class="text-xs font-medium text-slate-600 dark:text-slate-300">Durum<select v-model="filters.status" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-2 py-2 text-sm dark:border-slate-600 dark:bg-slate-900 dark:text-white"><option value="">Tüm durumlar</option><option v-for="status in statusOptions" :key="status.value" :value="status.value">{{ status.label }}</option></select></label>
                    <label class="col-span-2 text-xs font-medium text-slate-600 dark:text-slate-300">Teklif konusu ara<input v-model="filters.tag" type="search" placeholder="Konu adı" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-900 dark:text-white"></label>
                    <label class="col-span-2 text-xs font-medium text-slate-600 dark:text-slate-300">Ulaşım kaynağı<select v-model="filters.source" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-2 py-2 text-sm dark:border-slate-600 dark:bg-slate-900 dark:text-white"><option value="">Tüm kaynaklar</option><option v-for="source in sourceOptions" :key="source.value" :value="source.value">{{ source.label }}</option></select></label>
                    <label v-for="[key, label] in [['sentFrom','Teklif tarihi başlangıç'],['sentTo','Teklif tarihi bitiş'],['inquiryFrom','İlk temas başlangıç'],['inquiryTo','İlk temas bitiş'],['followFrom','Takip başlangıç'],['followTo','Takip bitiş']]" :key="key" class="text-xs font-medium text-slate-600 dark:text-slate-300">{{ label }}<input v-model="filters[key]" type="date" class="mt-1 w-full min-w-0 rounded-lg border border-slate-300 bg-white px-2 py-2 text-xs dark:border-slate-600 dark:bg-slate-900 dark:text-white"></label>
                    <label class="col-span-2 text-xs font-medium text-slate-600 dark:text-slate-300">Teklif sorumlusu<select v-model="filters.preparer" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-2 py-2 text-sm dark:border-slate-600 dark:bg-slate-900 dark:text-white"><option value="">Tüm sorumlular</option><option v-for="person in preparerOptions" :key="person" :value="person">{{ person }}</option></select></label>
                    <label class="text-xs font-medium text-slate-600 dark:text-slate-300">En düşük fiyat<input v-model="filters.amountFrom" type="number" min="0" step="0.01" class="mt-1 w-full min-w-0 rounded-lg border border-slate-300 bg-white px-2 py-2 text-sm dark:border-slate-600 dark:bg-slate-900 dark:text-white"></label>
                    <label class="text-xs font-medium text-slate-600 dark:text-slate-300">En yüksek fiyat<input v-model="filters.amountTo" type="number" min="0" step="0.01" class="mt-1 w-full min-w-0 rounded-lg border border-slate-300 bg-white px-2 py-2 text-sm dark:border-slate-600 dark:bg-slate-900 dark:text-white"></label>
                    <label class="col-span-2 text-xs font-medium text-slate-600 dark:text-slate-300">Not içinde ara<input v-model="filters.note" type="search" placeholder="Not metni" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-900 dark:text-white"></label>
                    <label class="text-xs font-medium text-slate-600 dark:text-slate-300">Sırala<select v-model="sortBy" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-2 py-2 text-xs dark:border-slate-600 dark:bg-slate-900 dark:text-white"><option value="sent_date">Teklif tarihi</option><option value="customer_name">Müşteri / tesis</option><option value="follow_up_date">Sonraki takip</option><option value="status">Durum</option><option value="net_amount">Fiyat</option><option value="preparer">Sorumlu</option><option value="tags">Teklif konusu</option><option value="source_type">Ulaşım kaynağı</option></select></label>
                    <label class="text-xs font-medium text-slate-600 dark:text-slate-300">Sıralama yönü<select v-model="sortDirection" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-2 py-2 text-xs dark:border-slate-600 dark:bg-slate-900 dark:text-white"><option value="desc">Azalan / yeni önce</option><option value="asc">Artan / eski önce</option></select></label>
                    <button v-if="activeFilterCount" type="button" class="col-span-2 rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 dark:border-slate-600 dark:text-slate-200" @click="resetFilters">Filtreleri temizle</button>
                </div>
            </details>

            <div v-if="visibleOffers.length" class="space-y-3 p-3 md:hidden">
                <article v-for="offer in visibleOffers" :key="`mobile-${offer.id}`" class="rounded-xl border border-slate-200 bg-slate-50 p-3 dark:border-slate-700 dark:bg-slate-900/50">
                    <div class="flex items-start justify-between gap-2"><div class="min-w-0"><h3 class="break-words text-sm font-bold text-slate-900 dark:text-white">{{ offer.customer_name }}</h3><p class="mt-0.5 text-xs text-slate-500">{{ offer.customer_type === 'prospect' ? 'Müşteri adayı' : 'Tesis' }}</p></div><span :class="['shrink-0 rounded-full px-2 py-1 text-[10px] font-semibold', statusClass(offer.status)]">{{ statusLabel(offer.status) }}</span></div>
                    <div class="mt-2 flex flex-wrap gap-1"><span v-for="tag in offer.tags" :key="tag" class="rounded-full bg-indigo-50 px-2 py-1 text-[10px] font-semibold text-indigo-700 dark:bg-indigo-500/10 dark:text-indigo-300">{{ tag }}</span></div>
                    <div class="mt-3 flex items-center justify-between gap-2 text-xs"><span class="text-slate-600 dark:text-slate-300">Teklif: <strong>{{ formatDay(offer.sent_date) }}</strong></span><span v-if="offer.follow_up_date" :class="offer.follow_up_state === 'overdue' ? 'font-semibold text-rose-600' : offer.follow_up_state === 'today' ? 'font-semibold text-amber-600' : 'text-slate-600 dark:text-slate-300'">Takip: {{ formatDay(offer.follow_up_date) }}<span v-if="offer.follow_up_state === 'overdue' || offer.follow_up_state === 'today'"> · {{ followUpLabel(offer) }}</span></span></div>
                    <span v-if="offer.deletion_pending" class="mt-2 inline-block rounded bg-amber-100 px-2 py-1 text-[10px] font-semibold text-amber-900 dark:bg-amber-500/15 dark:text-amber-200">Silme onayı bekliyor</span>
                    <button type="button" class="mt-3 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-700 dark:border-slate-600 dark:text-slate-200" :aria-expanded="expandedMobileOffers.has(offer.id)" @click="toggleMobileOfferDetails(offer.id)">{{ expandedMobileOffers.has(offer.id) ? 'Detayları gizle' : 'Teklif detayları' }}</button>
                    <div v-if="expandedMobileOffers.has(offer.id)" class="mt-3 space-y-3 border-t border-slate-200 pt-3 dark:border-slate-700">
                        <div class="grid grid-cols-2 gap-3 text-xs"><div><p class="text-slate-500">Ulaşım kaynağı</p><p class="mt-0.5 break-words font-medium text-slate-800 dark:text-slate-200">{{ sourceLabel(offer) }}</p></div><div><p class="text-slate-500">Teklif sorumlusu</p><p class="mt-0.5 break-words font-medium text-slate-800 dark:text-slate-200">{{ offer.preparer || '—' }}</p></div><div><p class="text-slate-500">İlk temas</p><p class="mt-0.5 font-medium text-slate-800 dark:text-slate-200">{{ formatDay(offer.inquiry_date) }}</p></div><div><p class="text-slate-500">Fiyat (KDV hariç)</p><template v-if="offer.net_amount !== null"><p v-if="revealed.has(offer.id)" class="mt-0.5 font-bold text-slate-900 dark:text-white">{{ formatMoney(offer.net_amount) }}</p><p v-else class="mt-0.5 text-slate-500">••••••</p><button type="button" class="mt-1 font-semibold text-brand-700 underline dark:text-brand-300" @click="togglePrice(offer.id)">{{ revealed.has(offer.id) ? 'Gizle' : 'Fiyatı göster' }}</button></template><span v-else class="mt-0.5 block text-slate-500">—</span></div></div>
                        <div v-if="contactValues(offer, 'phone').length || contactValues(offer, 'email').length" class="space-y-2 rounded-lg bg-white p-2 dark:bg-slate-800"><p class="text-[11px] font-semibold text-slate-500">İletişim<span v-if="offer.contact_name"> · {{ offer.contact_name }}</span></p><a v-if="contactValues(offer, 'phone').length" :href="phoneHref(offer.contact_phone)" @click.prevent="openPhone(offer)" class="flex min-w-0 items-center gap-2 rounded-md bg-emerald-50 px-2.5 py-2 text-xs font-semibold text-emerald-800 dark:bg-emerald-500/10 dark:text-emerald-200"><svg aria-hidden="true" viewBox="0 0 24 24" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2A19.8 19.8 0 0 1 11.19 18a19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.08 3.18 2 2 0 0 1 4.07 1h3a2 2 0 0 1 2 1.72c.12.96.36 1.9.7 2.79a2 2 0 0 1-.45 2.11L8.05 8.9a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.89.34 1.83.58 2.79.7A2 2 0 0 1 22 16.92Z"/></svg><span class="min-w-0 flex-1 break-all">{{ offer.contact_phone || 'Ek numaraları aç' }}</span><span class="shrink-0 rounded bg-emerald-700 px-2 py-1 text-white">Numaralar</span></a><a v-if="contactValues(offer, 'email').length" :href="emailHref(offer.contact_email)" @click.prevent="openEmail(offer)" class="flex min-w-0 items-center gap-2 rounded-md bg-sky-50 px-2.5 py-2 text-xs font-semibold text-sky-800 dark:bg-sky-500/10 dark:text-sky-200"><svg aria-hidden="true" viewBox="0 0 24 24" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/></svg><span class="min-w-0 flex-1 break-all">{{ offer.contact_email || 'Ek adresleri aç' }}</span><span class="shrink-0 rounded bg-sky-700 px-2 py-1 text-white">Adresler</span></a></div>
                        <button type="button" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-left text-xs font-semibold text-slate-700 dark:border-slate-600 dark:text-slate-200" @click="openNote(offer)">{{ offer.note ? 'Notlar' : 'Not ekle' }}</button>
                        <div class="flex gap-2"><Link :href="`/teklif-takip/${offer.id}/duzenle`" class="flex-1 rounded-lg bg-brand-600 px-3 py-2 text-center text-xs font-semibold text-white">Teklifi aç</Link><button v-if="!offer.deletion_pending" type="button" class="rounded-lg border border-rose-300 px-3 py-2 text-xs font-semibold text-rose-700 dark:border-rose-500/40 dark:text-rose-300" @click="openDeletionRequest(offer)">Silme talebi</button></div>
                    </div>
                </article>
            </div>
            <p v-else class="p-6 text-center text-sm text-slate-500 dark:text-slate-400 md:hidden">{{ tab === 'followups' && !props.followups.length ? 'Şu an takip tarihi gelen veya geciken teklif yok.' : tab === 'weekly' && !props.weeklyOffers.length ? 'Bu hafta gönderilmiş teklif bulunmuyor.' : 'Seçili filtrelerle eşleşen teklif yok.' }}</p>

            <div class="hidden w-full md:block">
                <table class="w-full table-fixed text-left text-xs">
                    <colgroup><col style="width:16%"><col style="width:11%"><col style="width:9%"><col style="width:10%"><col style="width:10%"><col style="width:10%"><col style="width:8%"><col style="width:11%"><col style="width:8%"><col style="width:7%"></colgroup>
                    <thead class="bg-slate-50 text-[10px] uppercase tracking-wide text-slate-500 dark:bg-slate-800/70 dark:text-slate-400"><tr>
                        <th class="relative px-2 py-2.5"><div class="flex items-center justify-between gap-1"><button type="button" class="min-w-0 text-left font-bold" @click="toggleSort('customer_name')">Müşteri / tesis <span>{{ sortIndicator('customer_name') }}</span></button><button type="button" class="shrink-0 rounded p-1 hover:bg-slate-200 dark:hover:bg-slate-700" :class="hasFilter('customer') ? 'text-brand-600' : ''" :aria-expanded="activeFilter === 'customer'" aria-label="Müşteri filtresi" @click.stop="toggleFilter('customer')">⌄</button></div><div v-if="activeFilter === 'customer'" class="absolute left-1 top-full z-40 w-64 rounded-lg border border-slate-200 bg-white p-3 text-left normal-case shadow-xl dark:border-slate-600 dark:bg-slate-800" @click.stop><p class="mb-2 text-xs font-bold text-slate-700 dark:text-slate-200">Müşteri / tesis filtresi</p><input v-model="filters.customer" type="search" placeholder="Unvan ara" class="w-full rounded-md border border-slate-300 bg-white px-2 py-1.5 text-xs dark:border-slate-600 dark:bg-slate-900 dark:text-white"><select v-model="filters.customerType" class="mt-2 w-full rounded-md border border-slate-300 bg-white px-2 py-1.5 text-xs dark:border-slate-600 dark:bg-slate-900 dark:text-white"><option value="">Tüm kayıt türleri</option><option value="existing">Mevcut tesis</option><option value="prospect">Müşteri adayı</option></select><button type="button" class="mt-2 text-xs font-semibold text-brand-700" @click="activeFilter = ''">Kapat</button></div></th>
                        <th class="relative px-2 py-2.5"><div class="flex items-center justify-between gap-1"><button type="button" class="min-w-0 text-left font-bold" @click="toggleSort('tags')">Teklif konusu <span>{{ sortIndicator('tags') }}</span></button><button type="button" class="shrink-0 rounded p-1 hover:bg-slate-200 dark:hover:bg-slate-700" :class="hasFilter('tags') ? 'text-brand-600' : ''" :aria-expanded="activeFilter === 'tags'" aria-label="Teklif konusu filtresi" @click.stop="toggleFilter('tags')">⌄</button></div><div v-if="activeFilter === 'tags'" class="absolute left-1 top-full z-40 w-60 rounded-lg border border-slate-200 bg-white p-3 text-left normal-case shadow-xl dark:border-slate-600 dark:bg-slate-800" @click.stop><p class="mb-2 text-xs font-bold text-slate-700 dark:text-slate-200">Teklif konusu ara</p><input v-model="filters.tag" type="search" placeholder="Konu adını yazın" class="w-full rounded-md border border-slate-300 bg-white px-2 py-1.5 text-xs dark:border-slate-600 dark:bg-slate-900 dark:text-white"><div v-if="filters.tag" class="mt-2 max-h-40 overflow-y-auto rounded-md border border-slate-200 dark:border-slate-700"><button v-for="tag in filteredTagOptions" :key="tag" type="button" class="block w-full px-2 py-1.5 text-left text-xs text-slate-700 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-700" @click="filters.tag = tag; activeFilter = ''">{{ tag }}</button><p v-if="!filteredTagOptions.length" class="px-2 py-2 text-xs text-slate-500">Eşleşen konu yok.</p></div><button v-if="filters.tag" type="button" class="mt-2 text-xs font-semibold text-slate-600 underline dark:text-slate-300" @click="filters.tag = ''">Aramayı temizle</button><button type="button" class="ml-3 mt-2 text-xs font-semibold text-brand-700" @click="activeFilter = ''">Kapat</button></div></th>
                        <th class="relative px-2 py-2.5"><div class="flex items-center justify-between gap-1"><button type="button" class="min-w-0 text-left font-bold" @click="toggleSort('source_type')">Ulaşım kaynağı <span>{{ sortIndicator('source_type') }}</span></button><button type="button" class="shrink-0 rounded p-1 hover:bg-slate-200 dark:hover:bg-slate-700" :class="hasFilter('source') ? 'text-brand-600' : ''" :aria-expanded="activeFilter === 'source'" aria-label="Ulaşım kaynağı filtresi" @click.stop="toggleFilter('source')">⌄</button></div><div v-if="activeFilter === 'source'" class="absolute left-1 top-full z-40 w-52 rounded-lg border border-slate-200 bg-white p-3 text-left normal-case shadow-xl dark:border-slate-600 dark:bg-slate-800" @click.stop><p class="mb-2 text-xs font-bold text-slate-700 dark:text-slate-200">Ulaşım kaynağı</p><select v-model="filters.source" class="w-full rounded-md border border-slate-300 bg-white px-2 py-1.5 text-xs dark:border-slate-600 dark:bg-slate-900 dark:text-white"><option value="">Tüm kaynaklar</option><option v-for="source in sourceOptions" :key="source.value" :value="source.value">{{ source.label }}</option></select><button type="button" class="mt-2 text-xs font-semibold text-brand-700" @click="activeFilter = ''">Kapat</button></div></th>
                        <th class="relative px-2 py-2.5"><div class="flex items-center justify-between gap-1"><button type="button" class="min-w-0 text-left font-bold" @click="toggleSort('sent_date')">Teklif tarihi <span>{{ sortIndicator('sent_date') }}</span></button><button type="button" class="shrink-0 rounded p-1 hover:bg-slate-200 dark:hover:bg-slate-700" :class="hasFilter('sent_date') ? 'text-brand-600' : ''" :aria-expanded="activeFilter === 'sent_date'" aria-label="Teklif tarihi filtresi" @click.stop="toggleFilter('sent_date')">⌄</button></div><div v-if="activeFilter === 'sent_date'" class="absolute left-1 top-full z-40 w-64 rounded-lg border border-slate-200 bg-white p-3 text-left normal-case shadow-xl dark:border-slate-600 dark:bg-slate-800" @click.stop><p class="mb-2 text-xs font-bold text-slate-700 dark:text-slate-200">Teklif gönderim tarihi</p><input v-model="filters.sentFrom" type="date" aria-label="Başlangıç tarihi" class="w-full rounded-md border border-slate-300 bg-white px-2 py-1.5 text-xs dark:border-slate-600 dark:bg-slate-900 dark:text-white"><input v-model="filters.sentTo" type="date" aria-label="Bitiş tarihi" class="mt-2 w-full rounded-md border border-slate-300 bg-white px-2 py-1.5 text-xs dark:border-slate-600 dark:bg-slate-900 dark:text-white"><p class="mb-2 mt-3 text-xs font-bold text-slate-700 dark:text-slate-200">İlk temas tarihine göre filtrele</p><input v-model="filters.inquiryFrom" type="date" aria-label="İlk temas başlangıç tarihi" class="w-full rounded-md border border-slate-300 bg-white px-2 py-1.5 text-xs dark:border-slate-600 dark:bg-slate-900 dark:text-white"><input v-model="filters.inquiryTo" type="date" aria-label="İlk temas bitiş tarihi" class="mt-2 w-full rounded-md border border-slate-300 bg-white px-2 py-1.5 text-xs dark:border-slate-600 dark:bg-slate-900 dark:text-white"><button type="button" class="mt-2 text-xs font-semibold text-brand-700" @click="toggleSort('inquiry_date')">İlk temas tarihine göre sırala</button><button type="button" class="ml-3 mt-2 text-xs font-semibold text-brand-700" @click="activeFilter = ''">Kapat</button></div></th>
                        <th class="relative px-2 py-2.5"><div class="flex items-center justify-between gap-1"><button type="button" class="min-w-0 text-left font-bold" @click="toggleSort('follow_up_date')">Sonraki takip <span>{{ sortIndicator('follow_up_date') }}</span></button><button type="button" class="shrink-0 rounded p-1 hover:bg-slate-200 dark:hover:bg-slate-700" :class="hasFilter('follow_up_date') ? 'text-brand-600' : ''" :aria-expanded="activeFilter === 'follow_up_date'" aria-label="Takip tarihi filtresi" @click.stop="toggleFilter('follow_up_date')">⌄</button></div><div v-if="activeFilter === 'follow_up_date'" class="absolute left-1 top-full z-40 w-64 rounded-lg border border-slate-200 bg-white p-3 text-left normal-case shadow-xl dark:border-slate-600 dark:bg-slate-800" @click.stop><p class="mb-2 text-xs font-bold text-slate-700 dark:text-slate-200">Sonraki takip tarihi</p><input v-model="filters.followFrom" type="date" aria-label="Başlangıç tarihi" class="w-full rounded-md border border-slate-300 bg-white px-2 py-1.5 text-xs dark:border-slate-600 dark:bg-slate-900 dark:text-white"><input v-model="filters.followTo" type="date" aria-label="Bitiş tarihi" class="mt-2 w-full rounded-md border border-slate-300 bg-white px-2 py-1.5 text-xs dark:border-slate-600 dark:bg-slate-900 dark:text-white"><button type="button" class="mt-2 text-xs font-semibold text-brand-700" @click="activeFilter = ''">Kapat</button></div></th>
                        <th class="relative px-2 py-2.5"><div class="flex items-center justify-between gap-1"><button type="button" class="min-w-0 text-left font-bold" @click="toggleSort('preparer')">Sorumlu <span>{{ sortIndicator('preparer') }}</span></button><button type="button" class="shrink-0 rounded p-1 hover:bg-slate-200 dark:hover:bg-slate-700" :class="hasFilter('preparer') ? 'text-brand-600' : ''" :aria-expanded="activeFilter === 'preparer'" aria-label="Sorumlu filtresi" @click.stop="toggleFilter('preparer')">⌄</button></div><div v-if="activeFilter === 'preparer'" class="absolute left-1 top-full z-40 w-56 rounded-lg border border-slate-200 bg-white p-3 text-left normal-case shadow-xl dark:border-slate-600 dark:bg-slate-800" @click.stop><p class="mb-2 text-xs font-bold text-slate-700 dark:text-slate-200">Teklif sorumlusu</p><select v-model="filters.preparer" class="w-full rounded-md border border-slate-300 bg-white px-2 py-1.5 text-xs dark:border-slate-600 dark:bg-slate-900 dark:text-white"><option value="">Tüm sorumlular</option><option v-for="person in preparerOptions" :key="person" :value="person">{{ person }}</option></select><button type="button" class="mt-2 text-xs font-semibold text-brand-700" @click="activeFilter = ''">Kapat</button></div></th>
                        <th class="relative px-2 py-2.5"><div class="flex items-center justify-between gap-1"><button type="button" class="min-w-0 text-left font-bold" @click="toggleSort('status')">Durum <span>{{ sortIndicator('status') }}</span></button><button type="button" class="shrink-0 rounded p-1 hover:bg-slate-200 dark:hover:bg-slate-700" :class="hasFilter('status') ? 'text-brand-600' : ''" :aria-expanded="activeFilter === 'status'" aria-label="Durum filtresi" @click.stop="toggleFilter('status')">⌄</button></div><div v-if="activeFilter === 'status'" class="absolute right-1 top-full z-40 w-48 rounded-lg border border-slate-200 bg-white p-3 text-left normal-case shadow-xl dark:border-slate-600 dark:bg-slate-800" @click.stop><p class="mb-2 text-xs font-bold text-slate-700 dark:text-slate-200">Teklif durumu</p><select v-model="filters.status" class="w-full rounded-md border border-slate-300 bg-white px-2 py-1.5 text-xs dark:border-slate-600 dark:bg-slate-900 dark:text-white"><option value="">Tüm durumlar</option><option v-for="status in statusOptions" :key="status.value" :value="status.value">{{ status.label }}</option></select><button type="button" class="mt-2 text-xs font-semibold text-brand-700" @click="activeFilter = ''">Kapat</button></div></th>
                        <th class="relative px-2 py-2.5"><div class="flex items-center justify-between gap-1"><button type="button" class="min-w-0 text-left font-bold" @click="toggleSort('net_amount')">Fiyat <span>{{ sortIndicator('net_amount') }}</span></button><button type="button" class="shrink-0 rounded p-1 hover:bg-slate-200 dark:hover:bg-slate-700" :class="hasFilter('net_amount') ? 'text-brand-600' : ''" :aria-expanded="activeFilter === 'net_amount'" aria-label="Fiyat filtresi" @click.stop="toggleFilter('net_amount')">⌄</button></div><div v-if="activeFilter === 'net_amount'" class="absolute right-1 top-full z-40 w-56 rounded-lg border border-slate-200 bg-white p-3 text-left normal-case shadow-xl dark:border-slate-600 dark:bg-slate-800" @click.stop><p class="mb-2 text-xs font-bold text-slate-700 dark:text-slate-200">KDV hariç fiyat aralığı</p><input v-model="filters.amountFrom" type="number" min="0" step="0.01" placeholder="En düşük" class="w-full rounded-md border border-slate-300 bg-white px-2 py-1.5 text-xs dark:border-slate-600 dark:bg-slate-900 dark:text-white"><input v-model="filters.amountTo" type="number" min="0" step="0.01" placeholder="En yüksek" class="mt-2 w-full rounded-md border border-slate-300 bg-white px-2 py-1.5 text-xs dark:border-slate-600 dark:bg-slate-900 dark:text-white"><button type="button" class="mt-2 text-xs font-semibold text-brand-700" @click="activeFilter = ''">Kapat</button></div></th>
                        <th class="relative px-2 py-2.5"><div class="flex items-center justify-between gap-1"><button type="button" class="min-w-0 text-left font-bold" @click="toggleSort('note')">Not <span>{{ sortIndicator('note') }}</span></button><button type="button" class="shrink-0 rounded p-1 hover:bg-slate-200 dark:hover:bg-slate-700" :class="hasFilter('note') ? 'text-brand-600' : ''" :aria-expanded="activeFilter === 'note'" aria-label="Not filtresi" @click.stop="toggleFilter('note')">⌄</button></div><div v-if="activeFilter === 'note'" class="absolute right-1 top-full z-40 w-56 rounded-lg border border-slate-200 bg-white p-3 text-left normal-case shadow-xl dark:border-slate-600 dark:bg-slate-800" @click.stop><p class="mb-2 text-xs font-bold text-slate-700 dark:text-slate-200">Not içinde ara</p><input v-model="filters.note" type="search" placeholder="Not metni" class="w-full rounded-md border border-slate-300 bg-white px-2 py-1.5 text-xs dark:border-slate-600 dark:bg-slate-900 dark:text-white"><button type="button" class="mt-2 text-xs font-semibold text-brand-700" @click="activeFilter = ''">Kapat</button></div></th>
                        <th class="px-2 py-2.5 text-right"></th>
                    </tr></thead>
                    <tbody v-if="visibleOffers.length" class="divide-y divide-slate-100 dark:divide-slate-700">
                        <tr v-for="offer in visibleOffers" :key="offer.id" class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="break-words px-2 py-2 align-top"><p class="font-semibold text-slate-900 dark:text-white">{{ offer.customer_name }}</p><p class="mt-0.5 text-[10px] text-slate-500">{{ offer.customer_type === 'prospect' ? 'Müşteri adayı' : 'Tesis' }}</p><div v-if="contactValues(offer, 'phone').length || contactValues(offer, 'email').length" class="mt-1 flex gap-1.5"><a v-if="contactValues(offer, 'phone').length" :href="phoneHref(offer.contact_phone)" @click.prevent="openPhone(offer)" :aria-label="`${offer.contact_name || offer.customer_name} telefon numaralarını aç`" title="Telefon numaraları" class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-emerald-100 text-emerald-700 hover:bg-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300"><svg aria-hidden="true" viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2A19.8 19.8 0 0 1 11.19 18a19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.08 3.18 2 2 0 0 1 4.07 1h3a2 2 0 0 1 2 1.72c.12.96.36 1.9.7 2.79a2 2 0 0 1-.45 2.11L8.05 8.9a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.89.34 1.83.58 2.79.7A2 2 0 0 1 22 16.92Z"/></svg></a><a v-if="contactValues(offer, 'email').length" :href="emailHref(offer.contact_email)" @click.prevent="openEmail(offer)" :aria-label="`${offer.contact_name || offer.customer_name} e-posta adreslerini aç`" title="E-posta adresleri" class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-sky-100 text-sky-700 hover:bg-sky-200 dark:bg-sky-500/15 dark:text-sky-300"><svg aria-hidden="true" viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/></svg></a></div><span v-if="offer.deletion_pending" class="mt-1 inline-block rounded bg-amber-100 px-1.5 py-0.5 text-[9px] font-semibold text-amber-900 dark:bg-amber-500/15 dark:text-amber-200">Silme onayı bekliyor</span></td>
                            <td class="break-words px-2 py-2 align-top"><div class="flex flex-wrap gap-1"><span v-for="tag in offer.tags" :key="tag" class="rounded-full bg-indigo-50 px-1.5 py-0.5 text-[9px] font-semibold text-indigo-700 dark:bg-indigo-500/10 dark:text-indigo-300">{{ tag }}</span></div></td>
                            <td class="break-words px-2 py-2 align-top text-[11px] text-slate-600 dark:text-slate-300">{{ sourceLabel(offer) }}</td>
                            <td class="break-words px-2 py-2 align-top text-slate-600 dark:text-slate-300"><span>{{ formatDay(offer.sent_date) }}</span><span class="mt-0.5 block text-[10px] text-slate-400">İlk temas: {{ formatDay(offer.inquiry_date) }}</span></td>
                            <td class="break-words px-2 py-2 align-top"><span v-if="offer.follow_up_date" :class="offer.follow_up_state === 'overdue' ? 'font-semibold text-rose-600' : offer.follow_up_state === 'today' ? 'font-semibold text-amber-600' : 'text-slate-600 dark:text-slate-300'">{{ formatDay(offer.follow_up_date) }}<span v-if="offer.follow_up_state === 'overdue' || offer.follow_up_state === 'today'" class="block text-[10px]">{{ followUpLabel(offer) }}</span></span><span v-else class="text-slate-400">—</span></td>
                            <td class="break-words px-2 py-2 align-top text-[11px] text-slate-600 dark:text-slate-300">{{ offer.preparer || '—' }}</td>
                            <td class="break-words px-2 py-2 align-top"><span :class="['inline-block rounded-full px-1.5 py-1 text-[10px] font-semibold', statusClass(offer.status)]">{{ statusLabel(offer.status) }}</span></td>
                            <td class="break-words px-2 py-2 align-top"><template v-if="offer.net_amount !== null"><span v-if="revealed.has(offer.id)" class="text-[10px]"><strong class="block">{{ formatMoney(offer.net_amount) }}</strong><span class="block text-slate-500">KDV {{ formatMoney(offer.vat_amount) }}</span><span class="block text-slate-500">Toplam {{ formatMoney(offer.gross_amount) }}</span></span><span v-else class="text-slate-400">••••••</span><button type="button" class="mt-1 text-[10px] font-semibold text-brand-700 underline dark:text-brand-300" :aria-label="revealed.has(offer.id) ? 'Fiyatı gizle' : 'Fiyatı göster'" @click="togglePrice(offer.id)">{{ revealed.has(offer.id) ? 'Gizle' : 'Göster' }}</button></template><span v-else class="text-slate-400">—</span></td>
                            <td class="px-2 py-2 align-top text-[10px]"> <button type="button" class="font-semibold text-brand-700 underline dark:text-brand-300" @click="openNote(offer)">{{ offer.note ? 'Notlar' : 'Not ekle' }}</button></td>
                            <td class="px-2 py-2 text-right align-top"><div class="flex flex-wrap justify-end gap-x-2 gap-y-1"><Link :href="`/teklif-takip/${offer.id}/duzenle`" class="text-[10px] font-semibold text-brand-700 underline dark:text-brand-300">Aç</Link><button v-if="!offer.deletion_pending" type="button" title="Yönetici onayına silme talebi gönder" class="text-[10px] font-semibold text-rose-700 underline dark:text-rose-300" @click="openDeletionRequest(offer)">Sil</button><span v-else class="text-[10px] text-amber-700 dark:text-amber-300">Onay bekliyor</span></div></td>
                        </tr>
                    </tbody>
                </table>
                <p v-if="!visibleOffers.length" class="p-8 text-center text-sm text-slate-500 dark:text-slate-400">{{ tab === 'followups' && !props.followups.length ? 'Şu an takip tarihi gelen veya geciken teklif yok.' : tab === 'weekly' && !props.weeklyOffers.length ? 'Bu hafta gönderilmiş teklif bulunmuyor.' : 'Seçili filtrelerle eşleşen teklif yok.' }}</p>
            </div>
        </section>

        <div v-if="noteTarget" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4" @click.self="noteTarget = null">
            <section role="dialog" aria-modal="true" aria-labelledby="offer-note-view-title" class="w-full max-w-xl rounded-xl bg-white p-5 shadow-2xl dark:bg-slate-900" @keydown.esc="noteTarget = null">
                <div class="flex items-start justify-between gap-3"><div class="min-w-0"><h2 id="offer-note-view-title" class="text-lg font-bold text-slate-900 dark:text-white">Teklif notu</h2><p class="mt-1 truncate text-sm text-slate-500 dark:text-slate-400">{{ noteTarget.customer_name }}</p></div><button type="button" aria-label="Pencereyi kapat" class="rounded-lg px-2 py-1 text-xl text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800" @click="noteTarget = null">×</button></div>
                <div class="mt-4 flex gap-2"><button type="button" :class="['rounded-lg px-3 py-2 text-xs font-semibold', noteMode === 'add' ? 'bg-brand-600 text-white' : 'border dark:border-slate-700']" @click="noteMode = 'add'; noteDraft = ''">Not ekle</button><button v-if="noteTarget.note" type="button" :class="['rounded-lg px-3 py-2 text-xs font-semibold', noteMode === 'edit' ? 'bg-brand-600 text-white' : 'border dark:border-slate-700']" @click="editOfferNote">Mevcut notu düzenle</button></div>
                <textarea v-model="noteDraft" rows="4" maxlength="5000" class="mt-3 w-full rounded-lg border border-slate-300 bg-white p-3 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-800 dark:text-white" :placeholder="noteMode === 'add' ? 'Yeni notu yazın' : 'Notu düzenleyin'"></textarea>
                <div class="mt-2 flex justify-end"><button type="button" :disabled="noteSaving || !noteDraft.trim()" class="rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50" @click="saveOfferNote">{{ noteSaving ? 'Kaydediliyor…' : noteMode === 'add' ? 'Notu ekle' : 'Değişikliği kaydet' }}</button></div>
                <div v-if="noteTarget.note" class="mt-4 rounded-lg bg-slate-50 p-3 dark:bg-slate-800"><p class="text-xs font-bold text-slate-500">Mevcut not</p><p class="mt-1 max-h-36 overflow-y-auto whitespace-pre-wrap break-words text-sm text-slate-800 dark:text-slate-100">{{ noteTarget.note }}</p></div>
                <div class="mt-4 max-h-[35vh] space-y-3 overflow-y-auto border-t border-slate-200 pt-3 dark:border-slate-700"><p class="text-xs font-bold text-slate-500">Not geçmişi</p><article v-for="item in noteTarget.note_history || []" :key="item.id" class="rounded-lg bg-slate-50 p-3 dark:bg-slate-800"><p class="text-[11px] font-semibold text-slate-500">{{ item.changed_by }} · {{ formatDateTime(item.created_at) }} · {{ item.action === 'added' ? 'Not eklendi' : 'Not düzenlendi' }}</p><p v-if="item.previous_note" class="mt-1 whitespace-pre-wrap break-words text-xs text-slate-500">Önceki içerik: {{ item.previous_note }}</p><p class="mt-1 whitespace-pre-wrap break-words text-sm text-slate-800 dark:text-slate-100">{{ item.note }}</p></article><p v-if="!(noteTarget.note_history || []).length" class="text-xs text-slate-500">Eski notların işlem geçmişi tutulmuyordu. Bu tarihten sonraki ekleme ve düzenlemeler kaydedilecek.</p></div>
            </section>
        </div>

        <div v-if="contactTarget" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4" @click.self="contactTarget = null"><section role="dialog" aria-modal="true" class="w-full max-w-md rounded-xl bg-white p-5 shadow-2xl dark:bg-slate-900"><div class="flex justify-between"><div><h2 class="font-bold text-slate-900 dark:text-white">{{ contactMode === 'phone' ? 'Telefon numaraları' : 'E-posta adresleri' }}</h2><p class="mt-1 text-sm text-slate-500">{{ contactTarget.customer_name }}</p></div><button type="button" class="px-2 text-xl" @click="contactTarget = null">×</button></div><div class="mt-4 space-y-2"><template v-for="(value, index) in contactValues(contactTarget, contactMode)" :key="`${contactMode}-${index}`"><a v-if="contactLinksEnabled" :href="contactMode === 'phone' ? phoneHref(value) : emailHref(value)" class="block rounded-lg border p-3 text-sm font-semibold text-brand-700 dark:border-slate-700 dark:text-brand-300">{{ index === 0 ? 'Ana' : `Ek ${index}` }} · {{ value }}</a><p v-else class="rounded-lg border border-slate-200 p-3 text-sm dark:border-slate-700">{{ index === 0 ? 'Ana' : `Ek ${index}` }} · {{ value }}</p></template></div></section></div>

        <div v-if="deletionTarget" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4" @click.self="deletionTarget = null">
            <section role="dialog" aria-modal="true" aria-labelledby="offer-delete-title" class="w-full max-w-lg rounded-xl bg-white p-5 shadow-2xl dark:bg-slate-900">
                <h2 id="offer-delete-title" class="text-lg font-bold text-slate-900 dark:text-white">Teklif için silme talebi</h2>
                <p class="mt-2 text-sm text-slate-600 dark:text-slate-300"><strong>{{ deletionTarget.customer_name }}</strong> kaydı, yönetici onay verene kadar sistemde kalacak.</p>
                <label class="mt-4 block text-sm font-semibold text-slate-700 dark:text-slate-200">Silme notu <span class="text-rose-600">(zorunlu)</span>
                    <textarea v-model="deletionForm.reason" required minlength="3" maxlength="2000" rows="4" class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-3 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white" placeholder="Bu teklif neden silinmeli?"></textarea>
                </label>
                <p v-if="deletionForm.errors.reason" role="alert" class="mt-2 text-sm text-rose-600">{{ deletionForm.errors.reason }}</p>
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold dark:border-slate-600" @click="deletionTarget = null">Vazgeç</button>
                    <button type="button" :disabled="!deletionForm.reason.trim() || deletionForm.processing" class="rounded-lg bg-rose-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50" @click="sendDeletionRequest">{{ deletionForm.processing ? 'Gönderiliyor…' : 'Onaya gönder' }}</button>
                </div>
            </section>
        </div>
    </div>
</template>
