<script setup>
import { facilityDisplayName } from '../lib/facilityDisplayName';
import { ref, computed } from 'vue';
import { Link, Head } from '@inertiajs/vue3'; // Head import edildi

const props = defineProps({
    firms: Array,
    consultants: Array,
    isAdmin: Boolean
});

const search = ref('');
const selectedConsultant = ref('all');
const selectedState = ref('all'); 
const selectedPermitGroup = ref('all');
const selectedPermitDocumentType = ref('all');
const expandedTopics = ref({});
const overdueCount = computed(() => props.firms.filter(firm => ['missing', 'overdue'].includes(firm.overallState)).length);
const permitGroups = [
    { key: 'ek1-document', scope: 'ek1', hasDocument: true, label: 'Ek-1 · Belgesi olan' },
    { key: 'ek2-document', scope: 'ek2', hasDocument: true, permitStatus: 'not-outside', label: 'Ek-2 · Belgesi olan' },
    { key: 'ek2-document-permit-outside', scope: 'ek2', hasDocument: true, permitStatus: 'outside', label: 'Ek-2 · İzin durumu kapsam dışı' },
    { key: 'outside-document', scope: 'outside', hasDocument: true, label: 'Kapsam dışı · Belgesi olan' },
    { key: 'ek1-no-document', scope: 'ek1', hasDocument: false, label: 'Ek-1 · Belgesi olmayan' },
    { key: 'ek2-no-document', scope: 'ek2', hasDocument: false, label: 'Ek-2 · Belgesi olmayan' },
    { key: 'outside-no-document', scope: 'outside', hasDocument: false, label: 'Kapsam dışı · Belgesi olmayan' },
];
const permitGroupCounts = computed(() => {
    const firms = selectedConsultant.value === 'all'
        ? props.firms
        : props.firms.filter(firm => String(firm.consultant_user_id || '') === selectedConsultant.value);
    return Object.fromEntries(permitGroups.map(group => [group.key, firms.filter(firm =>
        firm.permitScopeGroup === group.scope &&
        firm.hasPermitDocument === group.hasDocument &&
        (!group.permitStatus || firm.permitStatusGroup === group.permitStatus)
    ).length]));
});
const toggleTopics = id => { expandedTopics.value[id] = !expandedTopics.value[id]; };
const scopeLabel = value => ({ 'İZİN EK-1': 'Ek-1', 'İZİN EK-2': 'Ek-2', 'KAPSAMDIŞI': 'Kapsam dışı' }[value] || 'Ek kapsam seçilmemiş');

const currentPage = ref(1);
const itemsPerPage = ref(20); 

const filteredFirms = computed(() => {
    let result = props.firms;
    if (selectedConsultant.value !== 'all') result = result.filter(f => String(f.consultant_user_id || '') === selectedConsultant.value);
    if (selectedPermitGroup.value !== 'all') {
        const group = permitGroups.find(item => item.key === selectedPermitGroup.value);
        if (group) result = result.filter(f =>
            f.permitScopeGroup === group.scope &&
            f.hasPermitDocument === group.hasDocument &&
            (!group.permitStatus || f.permitStatusGroup === group.permitStatus)
        );
    }
    if (selectedPermitDocumentType.value !== 'all') {
        result = result.filter(f => f.permitDocumentType === selectedPermitDocumentType.value);
    }
    if (selectedState.value === 'overdue') result = result.filter(f => ['missing', 'overdue'].includes(f.overallState));
    else if (selectedState.value !== 'all') result = result.filter(f => f.overallState === selectedState.value);
    if (search.value) {
        const q = search.value.toLowerCase();
        result = result.filter(f => f.name.toLowerCase().includes(q) || f.consultant.toLowerCase().includes(q) || f.sector.toLowerCase().includes(q));
    }
    return result;
});

const totalPages = computed(() => itemsPerPage.value === 'all' ? 1 : Math.ceil(filteredFirms.value.length / itemsPerPage.value));
const paginatedFirms = computed(() => {
    if (itemsPerPage.value === 'all') return filteredFirms.value;
    const start = (currentPage.value - 1) * itemsPerPage.value;
    return filteredFirms.value.slice(start, start + parseInt(itemsPerPage.value));
});

const resetPage = () => { currentPage.value = 1; };

const getStatusColor = (state) => {
    if (state === 'missing') return 'bg-red-100 text-red-800 border-red-300 dark:bg-red-500/20 dark:text-red-300 dark:border-red-500/40';
    if (state === 'overdue') return 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-500/10 dark:text-rose-400 dark:border-rose-500/20';
    if (state === 'crit') return 'bg-orange-50 text-orange-700 border-orange-200 dark:bg-orange-500/10 dark:text-orange-400 dark:border-orange-500/20';
    if (state === 'soon') return 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-500/10 dark:text-amber-400 dark:border-amber-500/20';
    if (state === 'muaf') return 'bg-slate-100 text-slate-700 border-slate-300 dark:bg-slate-700/50 dark:text-slate-400 dark:border-slate-600';
    if (state === 'ok') return 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-400 dark:border-emerald-500/20';
    return 'bg-gray-100 text-gray-700 border-gray-200 dark:bg-gray-700/50 dark:text-gray-400 dark:border-gray-600';
};
const getStatusText = (state) => {
    const map = { 'overdue': 'Gecikmiş', 'crit': 'Kritik', 'soon': 'Yaklaşan', 'ok': 'Güncel', 'surec': 'Veri Yok', 'missing': 'Veri Yok', 'noperiod': 'Periyot Yok', 'muaf': 'Kapsam Dışı' };
    return map[state] || state;
};
const getDaysColor = (days, state) => {
    if (days === null) return 'text-slate-500';
    if (days < 0) return 'text-rose-600 dark:text-rose-400 font-bold';
    if (state === 'crit') return 'text-orange-600 dark:text-orange-400 font-bold';
    if (state === 'soon') return 'text-amber-600 dark:text-amber-400 font-bold';
    return 'text-slate-600 dark:text-slate-400';
};
const formatDate = (dateString) => {
    if (!dateString) return '-';
    const date = new Date(dateString);
    if (isNaN(date.getTime())) return dateString;
    return new Intl.DateTimeFormat('tr-TR', { day: '2-digit', month: '2-digit', year: 'numeric' }).format(date);
};
</script>

<template>
    <Head title="İzin & Lisans Süreçleri" /> <!-- BAŞLIK EKLENDİ -->
    
    <div class="w-full space-y-4">
        <div class="flex flex-col md:flex-row md:justify-between md:items-end gap-4">
            <div>
                <h1 class="text-2xl font-extrabold text-slate-900 dark:text-white tracking-tight">İzin & Lisans Süreçleri</h1>
                <p class="text-slate-500 dark:text-slate-400 mt-1 text-xs">Tesislerin çevre izinleri ve il uygunluk durumları.</p>
            </div>
            <div class="flex flex-col sm:flex-row items-center gap-3 w-full md:w-auto">
                <div v-if="isAdmin" class="flex items-center w-full sm:w-auto bg-white dark:bg-[#1e293b] border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 shadow-sm">
                    <span class="text-xs font-semibold text-slate-500 dark:text-slate-400 mr-2 whitespace-nowrap">Danışman:</span>
                    <select v-model="selectedConsultant" @change="resetPage" class="w-full bg-transparent border-none text-sm font-medium text-indigo-600 dark:text-indigo-400 outline-none cursor-pointer">
                        <option value="all" class="dark:bg-gray-800">Tümü (Hepsi)</option>
                        <option v-for="c in consultants" :key="c.id" :value="String(c.id)" class="dark:bg-gray-800">{{ c.name }}</option>
                    </select>
                </div>
                <select v-model="selectedPermitDocumentType" @change="resetPage" aria-label="Belge türüne göre filtrele" class="w-full sm:w-auto rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 outline-none focus:ring-2 focus:ring-indigo-500 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200">
                    <option value="all">Tüm belge türleri</option>
                    <option value="gfb">GFB</option>
                    <option value="permit">Çevre İzin/Lisans</option>
                </select>
                <div class="relative w-full sm:w-64">
                    <svg class="w-4 h-4 absolute left-3 top-2.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                    <input v-model="search" @input="resetPage" type="text" placeholder="Tesis, danışman veya sektör ara..." class="w-full pl-9 pr-4 py-2 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 text-sm focus:ring-2 focus:ring-indigo-500 outline-none transition">
                </div>
            </div>
        </div>

        <div class="flex flex-wrap gap-2">
            <button @click="selectedState = 'all'; resetPage()" :class="['px-4 py-2 rounded-lg text-sm font-semibold transition border', selectedState === 'all' ? 'bg-slate-800 text-white border-slate-800' : 'bg-white text-slate-600 border-slate-300 hover:bg-slate-50 dark:bg-[#1e293b] dark:text-slate-300 dark:border-slate-700']">Tümü ({{ firms.length }})</button>
            <button @click="selectedState = 'overdue'; resetPage()" :class="['px-4 py-2 rounded-lg text-sm font-semibold transition border', selectedState === 'overdue' ? 'bg-rose-600 text-white border-rose-600 shadow-md' : 'bg-rose-50 text-rose-700 border-rose-200 hover:bg-rose-100 dark:bg-rose-900/30 dark:text-rose-400 dark:border-rose-800']">🔴 Gecikmiş ({{ overdueCount }})</button>
            <button @click="selectedState = 'crit'; resetPage()" :class="['px-4 py-2 rounded-lg text-sm font-semibold transition border', selectedState === 'crit' ? 'bg-orange-500 text-white border-orange-500 shadow-md' : 'bg-orange-50 text-orange-700 border-orange-200 hover:bg-orange-100 dark:bg-orange-900/30 dark:text-orange-400 dark:border-orange-800']">🟠 Kritik (60 Gün)</button>
            <button @click="selectedState = 'soon'; resetPage()" :class="['px-4 py-2 rounded-lg text-sm font-semibold transition border', selectedState === 'soon' ? 'bg-amber-500 text-white border-amber-500 shadow-md' : 'bg-amber-50 text-amber-700 border-amber-200 hover:bg-amber-100 dark:bg-amber-900/30 dark:text-amber-400 dark:border-amber-800']">🟡 Yaklaşan (90 Gün)</button>
        </div>

        <section class="rounded-xl border border-slate-200 bg-white p-3 shadow-sm dark:border-slate-700 dark:bg-[#1e293b]">
            <div class="mb-2 flex flex-wrap items-center justify-between gap-2"><div><h2 class="text-sm font-bold text-slate-900 dark:text-white">Ek kapsamı ve izin belgesi dağılımı</h2><p class="text-[11px] text-slate-500 dark:text-slate-400">Ek-2 belge sayıları, Çevre İzin durumuna göre iki ayrı kartta gösterilir. Sayıya dokunarak tesisleri doğrulayın.</p></div><button v-if="selectedPermitGroup !== 'all'" class="rounded-md border border-slate-300 px-2.5 py-1.5 text-xs font-semibold dark:border-slate-600" @click="selectedPermitGroup = 'all'; resetPage()">Seçimi temizle</button></div>
            <div class="grid grid-cols-2 gap-2 sm:grid-cols-4 xl:grid-cols-7">
                <button v-for="group in permitGroups" :key="group.key" type="button" :aria-pressed="selectedPermitGroup === group.key" :class="['rounded-lg border p-2.5 text-left transition', selectedPermitGroup === group.key ? 'border-indigo-500 bg-indigo-50 ring-1 ring-indigo-400 dark:bg-indigo-500/15' : 'border-slate-200 bg-slate-50 hover:border-indigo-300 dark:border-slate-700 dark:bg-slate-800/60 dark:hover:border-indigo-500']" @click="selectedPermitGroup = selectedPermitGroup === group.key ? 'all' : group.key; resetPage()"><span class="block text-[10px] font-semibold leading-snug text-slate-600 dark:text-slate-300">{{ group.label }}</span><span class="mt-1 block text-xl font-extrabold text-slate-900 dark:text-white">{{ permitGroupCounts[group.key] || 0 }}</span></button>
            </div>
            <p v-if="selectedPermitGroup !== 'all'" class="mt-2 text-xs text-indigo-700 dark:text-indigo-300">{{ permitGroups.find(group => group.key === selectedPermitGroup)?.label }} listesi · {{ filteredFirms.length }} tesis</p>
        </section>

        <div class="bg-white dark:bg-[#1e293b] rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden flex flex-col">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50 dark:bg-slate-800/50 text-slate-500 dark:text-slate-400 text-[11px] uppercase tracking-wider font-semibold">
                            <th class="px-4 py-3">Tesis Adı</th>
                            <th class="px-4 py-3">Danışman</th>
                            <th class="px-4 py-3">Çevre İzin Durumu</th>
                            <th class="px-4 py-3">İl Uygunluk Durumu</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700/50">
                        <template v-for="firm in paginatedFirms" :key="firm.id">
                        <tr class="hover:bg-slate-50/80 dark:hover:bg-slate-800/50 transition-colors text-xs">
                            <td class="px-4 py-3">
                                <Link :href="`/firma/${firm.id}`" class="block max-w-[230px] break-words text-[11px] font-bold leading-tight text-indigo-600 hover:underline dark:text-indigo-400">{{ facilityDisplayName(firm.name) }}</Link>
                                <div class="mt-1 text-[9px] text-slate-500">{{ firm.sector }}</div>
                                <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                                    <span class="rounded-full border border-indigo-200 bg-indigo-50 px-1.5 py-0.5 text-[9px] font-bold text-indigo-700 dark:border-indigo-500/30 dark:bg-indigo-500/10 dark:text-indigo-300">{{ scopeLabel(firm.permitScope) }}</span>
                                    <span :class="['rounded-full border px-1.5 py-0.5 text-[9px] font-bold', firm.hasPermitDocument ? 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300' : 'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300']">{{ firm.hasPermitDocument ? `${firm.permitDocumentType === 'gfb' ? 'GFB' : 'Çevre İzin/Lisans'} var${firm.permitDocumentDate ? ` · ${formatDate(firm.permitDocumentDate)}` : ''}` : (firm.permitDocumentType === 'gfb' ? 'GFB tarihi yok' : 'Belge yok') }}</span>
                                    <button v-if="firm.permitTopics?.length || firm.licenseTopics?.length" type="button" class="rounded px-1 py-0.5 text-[9px] font-semibold text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-700" :aria-expanded="Boolean(expandedTopics[firm.id])" @click="toggleTopics(firm.id)">
                                        Konular {{ (firm.permitTopics?.length || 0) + (firm.licenseTopics?.length || 0) }} {{ expandedTopics[firm.id] ? '▴' : '▾' }}
                                    </button>
                                    <span v-else class="text-[9px] text-slate-400">Konu seçilmemiş</span>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-400 font-medium">{{ firm.consultant }}</td>
                            <td class="px-4 py-3">
                                <div class="flex items-center space-x-2">
                                    <span :class="['px-2 py-0.5 rounded-full text-[10px] font-bold border', getStatusColor(firm.izin.state)]">{{ getStatusText(firm.izin.state) }}</span>
                                    <span v-if="firm.izin.due" class="text-[11px]">
                                        {{ formatDate(firm.izin.due) }}
                                        <span v-if="firm.izin.days !== null" :class="getDaysColor(firm.izin.days, firm.izin.state)">({{ firm.izin.days }} gün)</span>
                                    </span>
                                </div>
                                <div v-if="firm.izin.label" class="text-[10px] text-slate-400 mt-1 truncate max-w-[200px]" :title="firm.izin.label">{{ firm.izin.label }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex items-center space-x-2">
                                    <span :class="['px-2 py-0.5 rounded-full text-[10px] font-bold border', getStatusColor(firm.ilUygunluk.state)]">{{ getStatusText(firm.ilUygunluk.state) }}</span>
                                    <span v-if="firm.ilUygunluk.due" class="text-[11px]">
                                        {{ formatDate(firm.ilUygunluk.due) }}
                                        <span v-if="firm.ilUygunluk.days !== null" :class="getDaysColor(firm.ilUygunluk.days, firm.ilUygunluk.state)">({{ firm.ilUygunluk.days }} gün)</span>
                                    </span>
                                </div>
                                <div v-if="firm.ilUygunluk.label" class="text-[10px] text-slate-400 mt-1 truncate max-w-[200px]" :title="firm.ilUygunluk.label">{{ firm.ilUygunluk.label }}</div>
                            </td>
                        </tr>
                        <tr v-if="expandedTopics[firm.id]" class="bg-slate-50/70 dark:bg-slate-800/30">
                            <td colspan="4" class="px-4 py-2.5">
                                <div class="grid gap-2 sm:grid-cols-2">
                                    <div class="rounded-md border border-slate-200 bg-white/70 p-2 dark:border-slate-700 dark:bg-slate-900/30">
                                        <p class="mb-1 text-[9px] font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400">Çevre izin konuları</p>
                                        <ul v-if="firm.permitTopics?.length" class="space-y-0.5 text-[10px] leading-snug text-slate-700 dark:text-slate-200"><li v-for="topic in firm.permitTopics" :key="topic">• {{ topic }}</li></ul>
                                        <p v-else class="text-[10px] text-slate-400">Konu seçilmemiş</p>
                                    </div>
                                    <div class="rounded-md border border-slate-200 bg-white/70 p-2 dark:border-slate-700 dark:bg-slate-900/30">
                                        <p class="mb-1 text-[9px] font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400">Lisans konuları</p>
                                        <ul v-if="firm.licenseTopics?.length" class="space-y-0.5 text-[10px] leading-snug text-slate-700 dark:text-slate-200"><li v-for="topic in firm.licenseTopics" :key="topic">• {{ topic }}</li></ul>
                                        <p v-else class="text-[10px] text-slate-400">Konu seçilmemiş</p>
                                    </div>
                                </div>
                            </td>
                        </tr>
                        </template>
                    </tbody>
                </table>
            </div>
            <div class="px-4 py-3 border-t border-slate-200 dark:border-slate-700 flex flex-col sm:flex-row items-center justify-between bg-slate-50/50 dark:bg-slate-800/30 gap-4">
                <div class="flex items-center space-x-2">
                    <span class="text-xs text-slate-500 dark:text-slate-400">Sayfa başına:</span>
                    <select v-model="itemsPerPage" @change="resetPage" class="bg-white dark:bg-slate-700 border border-slate-300 dark:border-slate-600 text-slate-700 dark:text-slate-200 text-xs rounded-md py-1 px-2 outline-none cursor-pointer">
                        <option :value="20">20</option><option :value="50">50</option><option :value="100">100</option><option value="all">Tümü</option>
                    </select>
                    <span class="text-xs text-slate-500 dark:text-slate-400 ml-2">Toplam <strong>{{ filteredFirms.length }}</strong> kayıt</span>
                </div>
                <div v-if="itemsPerPage !== 'all' && totalPages > 1" class="flex space-x-2">
                    <button @click="currentPage--" :disabled="currentPage === 1" class="px-3 py-1.5 rounded bg-white dark:bg-slate-700 border border-slate-300 dark:border-slate-600 text-xs font-medium disabled:opacity-50 hover:bg-slate-50 dark:hover:bg-slate-600">Önceki</button>
                    <div class="flex items-center px-3 text-xs font-medium text-slate-600 dark:text-slate-300">{{ currentPage }} / {{ totalPages }}</div>
                    <button @click="currentPage++" :disabled="currentPage === totalPages" class="px-3 py-1.5 rounded bg-white dark:bg-slate-700 border border-slate-300 dark:border-slate-600 text-xs font-medium disabled:opacity-50 hover:bg-slate-50 dark:hover:bg-slate-600">Sonraki</button>
                </div>
            </div>
        </div>
    </div>
</template>
