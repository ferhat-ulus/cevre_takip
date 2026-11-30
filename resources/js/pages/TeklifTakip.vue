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
const revealed = ref(new Set());
const dateFormat = new Intl.DateTimeFormat('tr-TR', { day: 'numeric', month: 'short', year: 'numeric' });
const moneyFormat = new Intl.NumberFormat('tr-TR', { style: 'currency', currency: 'TRY' });
const formatDay = value => value ? dateFormat.format(new Date(`${String(value).slice(0, 10)}T12:00:00`)) : '—';
const formatMoney = value => moneyFormat.format(Number(value || 0));
const statusLabel = value => ({ olumlu: 'Olumlu', olumsuz: 'Olumsuz', bekleniyor: 'Bekleniyor', iptal: 'İptal' }[value] || value);
const sourceLabel = offer => `${props.sourceOptions.find(item => item.value === offer.source_type)?.label || '—'}${offer.source_detail ? ` · ${offer.source_detail}` : ''}`;
const statusClass = value => ({ olumlu: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300', olumsuz: 'bg-rose-100 text-rose-800 dark:bg-rose-500/15 dark:text-rose-300', bekleniyor: 'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300', iptal: 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-200' }[value] || 'bg-slate-100 text-slate-700');
const followUpLabel = offer => offer.follow_up_state === 'overdue' ? 'Gecikti' : offer.follow_up_state === 'today' ? 'Bugün takip' : 'Takip';
const filteredOffers = computed(() => props.offers.filter(offer => {
    const q = search.value.trim().toLocaleLowerCase('tr-TR');
    const matchSearch = !q || [offer.customer_name, offer.preparer, ...(offer.tags || [])].some(value => String(value || '').toLocaleLowerCase('tr-TR').includes(q));
    return matchSearch && (!statusFilter.value || offer.status === statusFilter.value) && (!tagFilter.value || offer.tags.includes(tagFilter.value));
}));
const togglePrice = id => {
    const next = new Set(revealed.value);
    next.has(id) ? next.delete(id) : next.add(id);
    revealed.value = next;
};
const rangeText = computed(() => `${formatDay(props.weekStart)} – ${formatDay(props.weekEnd)}`);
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

            <div v-if="tab === 'all'" class="grid gap-2 border-b border-slate-200 p-4 sm:grid-cols-3 dark:border-slate-700">
                <input v-model="search" type="search" placeholder="Tesis, etiket veya sorumlu ara" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white">
                <select v-model="statusFilter" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white"><option value="">Tüm durumlar</option><option v-for="status in statusOptions" :key="status.value" :value="status.value">{{ status.label }}</option></select>
                <select v-model="tagFilter" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white"><option value="">Tüm etiketler</option><option v-for="tag in tags" :key="tag" :value="tag">{{ tag }}</option></select>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[980px] text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500 dark:bg-slate-800/70 dark:text-slate-400"><tr><th class="px-4 py-3">Müşteri / tesis</th><th class="px-4 py-3">Teklif konusu</th><th class="px-4 py-3">Ulaşım kaynağı</th><th class="px-4 py-3">Teklif tarihi</th><th class="px-4 py-3">Sonraki takip</th><th class="px-4 py-3">Sorumlu</th><th class="px-4 py-3">Durum</th><th class="px-4 py-3">Fiyat</th><th class="px-4 py-3"></th></tr></thead>
                    <tbody v-if="(tab === 'followups' ? followups : tab === 'weekly' ? weeklyOffers : filteredOffers).length" class="divide-y divide-slate-100 dark:divide-slate-700">
                        <tr v-for="offer in (tab === 'followups' ? followups : tab === 'weekly' ? weeklyOffers : filteredOffers)" :key="offer.id" class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="px-4 py-3"><p class="font-semibold text-slate-900 dark:text-white">{{ offer.customer_name }}</p><p class="mt-0.5 text-xs text-slate-500">{{ offer.customer_type === 'prospect' ? 'Müşteri adayı' : 'Tesis' }}</p></td>
                            <td class="px-4 py-3"><div class="flex max-w-64 flex-wrap gap-1"><span v-for="tag in offer.tags" :key="tag" class="rounded-full bg-indigo-50 px-2 py-1 text-[10px] font-semibold text-indigo-700 dark:bg-indigo-500/10 dark:text-indigo-300">{{ tag }}</span></div></td>
                            <td class="max-w-48 px-4 py-3 text-xs text-slate-600 dark:text-slate-300">{{ sourceLabel(offer) }}</td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300"><span>{{ formatDay(offer.sent_date) }}</span><span class="mt-0.5 block text-[10px] text-slate-400">İlk temas: {{ formatDay(offer.inquiry_date) }}</span></td>
                            <td class="px-4 py-3"><span v-if="offer.follow_up_date" :class="offer.follow_up_state === 'overdue' ? 'font-semibold text-rose-600' : offer.follow_up_state === 'today' ? 'font-semibold text-amber-600' : 'text-slate-600 dark:text-slate-300'">{{ formatDay(offer.follow_up_date) }}<span v-if="offer.follow_up_state === 'overdue' || offer.follow_up_state === 'today'" class="ml-1 text-[10px]">· {{ followUpLabel(offer) }}</span></span><span v-else class="text-slate-400">—</span></td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">{{ offer.preparer || '—' }}</td>
                            <td class="px-4 py-3"><span :class="['rounded-full px-2.5 py-1 text-xs font-semibold', statusClass(offer.status)]">{{ statusLabel(offer.status) }}</span></td>
                            <td class="px-4 py-3 whitespace-nowrap"><template v-if="offer.net_amount !== null"><span v-if="revealed.has(offer.id)" class="text-xs"><strong>{{ formatMoney(offer.net_amount) }}</strong><span class="block text-slate-500">KDV {{ formatMoney(offer.vat_amount) }} · Toplam {{ formatMoney(offer.gross_amount) }}</span></span><span v-else class="text-slate-400">••••••</span><button type="button" class="ml-2 text-xs font-semibold text-brand-700 underline dark:text-brand-300" :aria-label="revealed.has(offer.id) ? 'Fiyatı gizle' : 'Fiyatı göster'" @click="togglePrice(offer.id)">{{ revealed.has(offer.id) ? 'Gizle' : 'Göster' }}</button></template><span v-else class="text-slate-400">Fiyat yok</span></td>
                            <td class="px-4 py-3 text-right"><Link :href="`/teklif-takip/${offer.id}/duzenle`" class="text-xs font-semibold text-brand-700 underline dark:text-brand-300">Aç</Link></td>
                        </tr>
                    </tbody>
                </table>
                <p v-if="!(tab === 'followups' ? followups : tab === 'weekly' ? weeklyOffers : filteredOffers).length" class="p-8 text-center text-sm text-slate-500 dark:text-slate-400">{{ tab === 'followups' ? 'Şu an takip tarihi gelen veya geciken teklif yok.' : tab === 'weekly' ? 'Bu hafta gönderilmiş teklif bulunmuyor.' : 'Aramanızla eşleşen teklif yok.' }}</p>
            </div>
        </section>
    </div>
</template>
