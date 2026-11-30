<script setup>
import { computed, ref } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import PlatformLayout from '@/layouts/PlatformLayout.vue';

defineOptions({ layout: PlatformLayout });
const props = defineProps({ weekStart: String, weekEnd: String, weekSentCount: Number, followupDueCount: Number, followupOverdueCount: Number, followups: Array, weeklyOffers: Array, offers: Array, tags: Array, sourceOptions: Array, statusOptions: Array });
const page = usePage();
const tab = ref('followups');
const search = ref('');
const statusFilter = ref('');
const tagFilter = ref('');
const sourceFilter = ref('');
const preparerFilter = ref('');
const customerTypeFilter = ref('');
const dateField = ref('sent_date');
const dateFrom = ref('');
const dateTo = ref('');
const amountFrom = ref('');
const amountTo = ref('');
const sortBy = ref('sent_date');
const sortDirection = ref('desc');
const revealed = ref(new Set());
const dateFormat = new Intl.DateTimeFormat('tr-TR', { day: 'numeric', month: 'short', year: 'numeric' });
const moneyFormat = new Intl.NumberFormat('tr-TR', { style: 'currency', currency: 'TRY' });
const formatDay = value => value ? dateFormat.format(new Date(`${String(value).slice(0, 10)}T12:00:00`)) : '—';
const formatMoney = value => moneyFormat.format(Number(value || 0));
const statusLabel = value => ({ olumlu: 'Olumlu', olumsuz: 'Olumsuz', bekleniyor: 'Bekleniyor', iptal: 'İptal' }[value] || value);
const sourceLabel = offer => `${props.sourceOptions.find(item => item.value === offer.source_type)?.label || '—'}${offer.source_detail ? ` · ${offer.source_detail}` : ''}`;
const statusClass = value => ({ olumlu: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300', olumsuz: 'bg-rose-100 text-rose-800 dark:bg-rose-500/15 dark:text-rose-300', bekleniyor: 'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300', iptal: 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-200' }[value] || 'bg-slate-100 text-slate-700');
const followUpLabel = offer => offer.follow_up_state === 'overdue' ? 'Gecikti' : offer.follow_up_state === 'today' ? 'Bugün takip' : 'Takip';
const preparerOptions = computed(() => [...new Set(props.offers.map(offer => offer.preparer).filter(Boolean))].sort((a, b) => a.localeCompare(b, 'tr-TR')));
const visibleOffers = computed(() => {
    const rows = tab.value === 'followups' ? props.followups : tab.value === 'weekly' ? props.weeklyOffers : props.offers;
    const q = search.value.trim().toLocaleLowerCase('tr-TR');
    const filtered = rows.filter(offer => {
        const tags = offer.tags || [];
        const searchable = [offer.customer_name, offer.preparer, offer.source_detail, offer.note, offer.status, offer.net_amount, ...tags];
        const matchSearch = !q || searchable.some(value => String(value || '').toLocaleLowerCase('tr-TR').includes(q));
        const selectedDate = offer[dateField.value];
        const dateMatches = (!dateFrom.value && !dateTo.value) || (selectedDate && (!dateFrom.value || selectedDate >= dateFrom.value) && (!dateTo.value || selectedDate <= dateTo.value));
        const amount = offer.net_amount === null || offer.net_amount === undefined ? null : Number(offer.net_amount);
        const amountMatches = (!amountFrom.value && !amountTo.value) || (amount !== null && (!amountFrom.value || amount >= Number(amountFrom.value)) && (!amountTo.value || amount <= Number(amountTo.value)));
        return matchSearch
            && (!statusFilter.value || offer.status === statusFilter.value)
            && (!tagFilter.value || tags.includes(tagFilter.value))
            && (!sourceFilter.value || offer.source_type === sourceFilter.value)
            && (!preparerFilter.value || offer.preparer === preparerFilter.value)
            && (!customerTypeFilter.value || offer.customer_type === customerTypeFilter.value)
            && dateMatches && amountMatches;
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
const rangeText = computed(() => `${formatDay(props.weekStart)} – ${formatDay(props.weekEnd)}`);
const resetFilters = () => {
    search.value = ''; statusFilter.value = ''; tagFilter.value = ''; sourceFilter.value = '';
    preparerFilter.value = ''; customerTypeFilter.value = ''; dateFrom.value = ''; dateTo.value = '';
    amountFrom.value = ''; amountTo.value = '';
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

        <section class="grid gap-3 sm:grid-cols-3">
            <button type="button" class="rounded-xl border border-slate-200 bg-white p-4 text-left shadow-sm transition hover:border-brand-400 dark:border-slate-700 dark:bg-[#1e293b]" @click="tab = 'weekly'"><p class="text-sm text-slate-500 dark:text-slate-400">Bu hafta gönderilen</p><p class="mt-1 text-2xl font-extrabold text-slate-900 dark:text-white">{{ weekSentCount }}</p><p class="mt-1 text-xs text-slate-500">{{ rangeText }}</p></button>
            <button type="button" class="rounded-xl border border-slate-200 bg-white p-4 text-left shadow-sm transition hover:border-amber-400 dark:border-slate-700 dark:bg-[#1e293b]" @click="tab = 'followups'"><p class="text-sm text-slate-500 dark:text-slate-400">Takip tarihi bugün</p><p class="mt-1 text-2xl font-extrabold text-amber-600">{{ followupDueCount }}</p><p class="mt-1 text-xs text-slate-500">Yanıt beklenen teklifler</p></button>
            <button type="button" class="rounded-xl border border-slate-200 bg-white p-4 text-left shadow-sm transition hover:border-rose-400 dark:border-slate-700 dark:bg-[#1e293b]" @click="tab = 'followups'"><p class="text-sm text-slate-500 dark:text-slate-400">Takibi geciken</p><p class="mt-1 text-2xl font-extrabold text-rose-600">{{ followupOverdueCount }}</p><p class="mt-1 text-xs text-slate-500">Tarihi geçmiş teklifler</p></button>
        </section>

        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-[#1e293b]">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 p-4 dark:border-slate-700">
                <div><h2 class="font-bold text-slate-900 dark:text-white">Teklif listesi</h2><p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Fiyatlar başlangıçta gizlidir; görmek için göz simgesini seçin.</p></div>
                <div class="flex flex-wrap gap-2" role="tablist" aria-label="Teklif listesi görünümü">
                    <button v-for="item in [{ key: 'followups', label: 'Takip gerekenler' }, { key: 'weekly', label: 'Bu hafta gönderilen' }, { key: 'all', label: 'Tüm teklifler' }]" :key="item.key" type="button" :aria-selected="tab === item.key" :class="['rounded-lg px-3 py-2 text-xs font-semibold', tab === item.key ? 'bg-brand-600 text-white' : 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200']" @click="tab = item.key">{{ item.label }}</button>
                </div>
            </div>

            <div class="space-y-3 border-b border-slate-200 p-4 dark:border-slate-700">
                <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                    <input v-model="search" type="search" placeholder="Unvan, not veya bilgi ara" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white">
                    <select v-model="statusFilter" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white"><option value="">Tüm durumlar</option><option v-for="status in statusOptions" :key="status.value" :value="status.value">{{ status.label }}</option></select>
                    <select v-model="tagFilter" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white"><option value="">Tüm teklif konuları</option><option v-for="tag in tags" :key="tag" :value="tag">{{ tag }}</option></select>
                    <select v-model="sourceFilter" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white"><option value="">Tüm ulaşım kaynakları</option><option v-for="source in sourceOptions" :key="source.value" :value="source.value">{{ source.label }}</option></select>
                    <select v-model="preparerFilter" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white"><option value="">Tüm teklif sorumluları</option><option v-for="person in preparerOptions" :key="person" :value="person">{{ person }}</option></select>
                    <select v-model="customerTypeFilter" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white"><option value="">Mevcut tesis ve adaylar</option><option value="existing">Mevcut tesis</option><option value="prospect">Müşteri adayı</option></select>
                    <select v-model="dateField" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white"><option value="sent_date">Teklif gönderim tarihine göre</option><option value="inquiry_date">İlk temas tarihine göre</option><option value="follow_up_date">Takip tarihine göre</option></select>
                    <div class="grid grid-cols-2 gap-2"><input v-model="dateFrom" type="date" aria-label="Başlangıç tarihi" class="min-w-0 rounded-lg border border-slate-300 bg-white px-2 py-2 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white"><input v-model="dateTo" type="date" aria-label="Bitiş tarihi" class="min-w-0 rounded-lg border border-slate-300 bg-white px-2 py-2 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white"></div>
                    <input v-model="amountFrom" type="number" min="0" step="0.01" placeholder="En düşük fiyat (KDV hariç)" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white">
                    <input v-model="amountTo" type="number" min="0" step="0.01" placeholder="En yüksek fiyat (KDV hariç)" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white">
                    <select v-model="sortBy" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white"><option value="sent_date">Teklif tarihine göre sırala</option><option value="inquiry_date">İlk temas tarihine göre sırala</option><option value="follow_up_date">Takip tarihine göre sırala</option><option value="customer_name">Unvana göre sırala</option><option value="tags">Teklif konusuna göre sırala</option><option value="source_type">Ulaşım kaynağına göre sırala</option><option value="preparer">Sorumluya göre sırala</option><option value="status">Duruma göre sırala</option><option value="net_amount">Fiyata göre sırala</option><option value="note">Nota göre sırala</option></select>
                    <div class="flex gap-2"><select v-model="sortDirection" aria-label="Sıralama yönü" class="min-w-0 flex-1 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white"><option value="desc">Azalan / yeni önce</option><option value="asc">Artan / eski önce</option></select><button type="button" class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold dark:border-slate-600" @click="resetFilters">Temizle</button></div>
                </div>
                <p class="text-xs text-slate-500 dark:text-slate-400">{{ visibleOffers.length }} kayıt gösteriliyor · filtreler seçili görünümde uygulanır.</p>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[1180px] text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500 dark:bg-slate-800/70 dark:text-slate-400"><tr><th class="px-4 py-3">Müşteri / tesis</th><th class="px-4 py-3">Teklif konusu</th><th class="px-4 py-3">Ulaşım kaynağı</th><th class="px-4 py-3">Teklif tarihi</th><th class="px-4 py-3">Sonraki takip</th><th class="px-4 py-3">Sorumlu</th><th class="px-4 py-3">Durum</th><th class="px-4 py-3">Fiyat</th><th class="px-4 py-3">Not</th><th class="px-4 py-3"></th></tr></thead>
                    <tbody v-if="visibleOffers.length" class="divide-y divide-slate-100 dark:divide-slate-700">
                        <tr v-for="offer in visibleOffers" :key="offer.id" class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="px-4 py-3"><p class="font-semibold text-slate-900 dark:text-white">{{ offer.customer_name }}</p><p class="mt-0.5 text-xs text-slate-500">{{ offer.customer_type === 'prospect' ? 'Müşteri adayı' : 'Tesis' }}</p></td>
                            <td class="px-4 py-3"><div class="flex max-w-64 flex-wrap gap-1"><span v-for="tag in offer.tags" :key="tag" class="rounded-full bg-indigo-50 px-2 py-1 text-[10px] font-semibold text-indigo-700 dark:bg-indigo-500/10 dark:text-indigo-300">{{ tag }}</span></div></td>
                            <td class="max-w-48 px-4 py-3 text-xs text-slate-600 dark:text-slate-300">{{ sourceLabel(offer) }}</td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300"><span>{{ formatDay(offer.sent_date) }}</span><span class="mt-0.5 block text-[10px] text-slate-400">İlk temas: {{ formatDay(offer.inquiry_date) }}</span></td>
                            <td class="px-4 py-3"><span v-if="offer.follow_up_date" :class="offer.follow_up_state === 'overdue' ? 'font-semibold text-rose-600' : offer.follow_up_state === 'today' ? 'font-semibold text-amber-600' : 'text-slate-600 dark:text-slate-300'">{{ formatDay(offer.follow_up_date) }}<span v-if="offer.follow_up_state === 'overdue' || offer.follow_up_state === 'today'" class="ml-1 text-[10px]">· {{ followUpLabel(offer) }}</span></span><span v-else class="text-slate-400">—</span></td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">{{ offer.preparer || '—' }}</td>
                            <td class="px-4 py-3"><span :class="['rounded-full px-2.5 py-1 text-xs font-semibold', statusClass(offer.status)]">{{ statusLabel(offer.status) }}</span></td>
                            <td class="px-4 py-3 whitespace-nowrap"><template v-if="offer.net_amount !== null"><span v-if="revealed.has(offer.id)" class="text-xs"><strong>{{ formatMoney(offer.net_amount) }}</strong><span class="block text-slate-500">KDV {{ formatMoney(offer.vat_amount) }} · Toplam {{ formatMoney(offer.gross_amount) }}</span></span><span v-else class="text-slate-400">••••••</span><button type="button" class="ml-2 text-xs font-semibold text-brand-700 underline dark:text-brand-300" :aria-label="revealed.has(offer.id) ? 'Fiyatı gizle' : 'Fiyatı göster'" @click="togglePrice(offer.id)">{{ revealed.has(offer.id) ? 'Gizle' : 'Göster' }}</button></template><span v-else class="text-slate-400">Fiyat yok</span></td>
                            <td class="max-w-64 px-4 py-3 text-xs text-slate-600 dark:text-slate-300"><span :title="offer.note || ''">{{ offer.note || '—' }}</span></td>
                            <td class="px-4 py-3 text-right"><Link :href="`/teklif-takip/${offer.id}/duzenle`" class="text-xs font-semibold text-brand-700 underline dark:text-brand-300">Aç</Link></td>
                        </tr>
                    </tbody>
                </table>
                <p v-if="!visibleOffers.length" class="p-8 text-center text-sm text-slate-500 dark:text-slate-400">{{ tab === 'followups' && !props.followups.length ? 'Şu an takip tarihi gelen veya geciken teklif yok.' : tab === 'weekly' && !props.weeklyOffers.length ? 'Bu hafta gönderilmiş teklif bulunmuyor.' : 'Seçili filtrelerle eşleşen teklif yok.' }}</p>
            </div>
        </section>
    </div>
</template>
