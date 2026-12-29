<script setup>
import PortalAnnouncement from '../components/PortalAnnouncement.vue';
import { facilityDisplayName } from '../lib/facilityDisplayName';
import { computed, ref } from 'vue';
import { Link, usePage, Head, router } from '@inertiajs/vue3';

const props = defineProps({
    announcements: { type: Array, default: () => [] },
    stats: Object,
    firmSummary: Object,
    consultants: Array,
    calendarReminder: Object,
    wastewaterReminders: Array,
    visitPlanningReminder: Object,
    visitPlanningExemptFirms: { type: Array, default: () => [] },
    pendingVisitApprovalCount: { type: Number, default: 0 },
});

const page = usePage();
const isAdmin = computed(() => page.props.auth?.user?.role === 'admin');
const openConsultant = ref(null);
const showAllMissingVisits = ref(false);
const openVisitPlanningConsultant = ref(null);
const updatingWarningFirm = ref(null);
const warningUpdateError = ref('');

async function setWarningExemption(firm, exempt) {
    if (!isAdmin.value || updatingWarningFirm.value) return;
    updatingWarningFirm.value = firm.id;
    warningUpdateError.value = '';
    try {
        const response = await fetch(`/api/firmalar/${encodeURIComponent(firm.id)}/takvim-uyari-muafiyeti`, {
            method: 'PATCH',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content },
            body: JSON.stringify({ exempt }),
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data.message || 'Uyarı ayarı kaydedilemedi.');
        await new Promise(resolve => router.reload({ only: ['visitPlanningReminder', 'visitPlanningExemptFirms'], onFinish: resolve }));
    } catch (error) { warningUpdateError.value = error.message || 'Uyarı ayarı kaydedilemedi.'; }
    finally { updatingWarningFirm.value = null; }
}

const ozet = computed(() => ({
    gecikmis: props.stats?.overdue || 0,
    kritik: props.stats?.crit || 0,
    yaklasan: props.stats?.soon || 0,
    veriYok: props.stats?.missing || 0,
}));

const danismanlar = computed(() => props.consultants || []);
const kendiIsleri = computed(() => danismanlar.value[0]?.tasks || []);

const toggleConsultant = (name) => {
    openConsultant.value = openConsultant.value === name ? null : name;
};

const toggleVisitPlanningConsultant = (id) => {
    openVisitPlanningConsultant.value = openVisitPlanningConsultant.value === id ? null : id;
};

const getStatusColor = (state) => {
    if (state === 'overdue') return 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-500/10 dark:text-rose-400 dark:border-rose-500/20';
    if (state === 'crit') return 'bg-orange-50 text-orange-700 border-orange-200 dark:bg-orange-500/10 dark:text-orange-400 dark:border-orange-500/20';
    if (state === 'soon') return 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-500/10 dark:text-amber-400 dark:border-amber-500/20';
    return 'bg-gray-100 text-gray-700 border-gray-200 dark:bg-gray-700/50 dark:text-gray-400 dark:border-gray-600';
};

const kalanSure = (days) => (days === null || days === undefined ? 'Belirsiz' : `${days} gün`);
</script>

<template>
    <Head title="Genel Bakış" />

    <div class="w-full space-y-4">
        <div>
            <h1 class="text-xl font-extrabold text-slate-900 dark:text-white tracking-tight">Genel Bakış</h1>
            <p class="text-slate-500 dark:text-slate-400 mt-0.5 text-xs">Çalışılan tesislerin kapsamı ve danışmanların tarihi belli iş yükü.</p>
        </div>

        <div v-if="isAdmin && calendarReminder?.visible" class="flex flex-col gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-100 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="font-bold">{{ calendarReminder.year }} resmî tatil takvimi tamamlanmalı</p>
                <p class="mt-0.5 text-xs sm:text-sm">{{ calendarReminder.message }}</p>
            </div>
            <Link href="/takvim-ayarlari" class="shrink-0 rounded-lg bg-amber-700 px-3 py-2 text-xs font-semibold text-white hover:bg-amber-800">Takvimi Düzenle</Link>
        </div>

        <div v-if="isAdmin && pendingVisitApprovalCount" class="flex flex-col gap-3 rounded-xl border border-orange-300 bg-orange-50 p-4 text-sm text-orange-950 dark:border-orange-500/40 dark:bg-orange-500/10 dark:text-orange-100 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="font-bold">Ziyaret takviminde yönetici onayı bekleyen atama var</p>
                <p class="mt-0.5 text-xs sm:text-sm">{{ pendingVisitApprovalCount }} aynı gün atama isteği notuyla birlikte incelemenizi bekliyor.</p>
            </div>
            <Link href="/ziyaret-takvimi" class="shrink-0 rounded-lg bg-orange-700 px-3 py-2 text-xs font-semibold text-white hover:bg-orange-800">İstekleri İncele</Link>
        </div>

        <div v-if="visitPlanningReminder?.visible" class="flex flex-col gap-3 rounded-xl border border-indigo-200 bg-indigo-50 p-4 text-sm text-indigo-950 dark:border-indigo-500/30 dark:bg-indigo-500/10 dark:text-indigo-100 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="font-bold">{{ visitPlanningReminder.monthLabel }} takvim planı tamamlanmalı</p>
                <div class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs sm:text-sm">
                    <button type="button" class="font-semibold underline decoration-dotted underline-offset-2 hover:text-indigo-700 dark:hover:text-indigo-200" :aria-expanded="showAllMissingVisits" @click="showAllMissingVisits = !showAllMissingVisits">
                        {{ visitPlanningReminder.missingCount }} tesis için takvim girişi bekleniyor
                    </button>
                    <template v-if="isAdmin && visitPlanningReminder.consultants?.length">
                        <span aria-hidden="true">·</span>
                        <button
                            v-for="consultant in visitPlanningReminder.consultants"
                            :key="consultant.id"
                            type="button"
                            class="underline decoration-dotted underline-offset-2 hover:text-indigo-700 dark:hover:text-indigo-200"
                            :aria-expanded="openVisitPlanningConsultant === consultant.id"
                            @click="toggleVisitPlanningConsultant(consultant.id)"
                        >
                            {{ consultant.name }} ({{ consultant.missingCount }})
                        </button>
                    </template>
                </div>
                <ul v-if="showAllMissingVisits" class="mt-2 space-y-1 border-l-2 border-indigo-300 pl-3 text-xs dark:border-indigo-400/50">
                    <li v-for="firm in visitPlanningReminder.firms" :key="firm.id" class="flex flex-wrap items-center gap-2">
                        <span>{{ facilityDisplayName(firm.name) }}</span>
                        <button v-if="isAdmin" type="button" :disabled="!!updatingWarningFirm" class="rounded border border-indigo-300 px-2 py-0.5 font-semibold disabled:opacity-50 dark:border-indigo-700" @click="setWarningExemption(firm, true)">Yönetici uyarısından çıkar</button>
                    </li>
                </ul>
                <div v-if="isAdmin && visitPlanningReminder.consultants?.some(consultant => openVisitPlanningConsultant === consultant.id)" class="mt-2 space-y-2">
                    <ul
                        v-for="consultant in visitPlanningReminder.consultants.filter(item => openVisitPlanningConsultant === item.id)"
                        :key="consultant.id"
                        class="space-y-1 border-l-2 border-indigo-300 pl-3 text-xs dark:border-indigo-400/50"
                    >
                        <li v-for="firm in consultant.firms" :key="firm.id" class="flex flex-wrap items-center gap-2">
                            <span>{{ facilityDisplayName(firm.name) }}</span>
                            <button type="button" :disabled="!!updatingWarningFirm" class="rounded border border-indigo-300 px-2 py-0.5 font-semibold disabled:opacity-50 dark:border-indigo-700" @click="setWarningExemption(firm, true)">Yönetici uyarısından çıkar</button>
                        </li>
                    </ul>
                </div>
            </div>
            <Link href="/ziyaret-takvimi" class="shrink-0 rounded-lg bg-indigo-700 px-3 py-2 text-xs font-semibold text-white hover:bg-indigo-800">Takvime Git</Link>
        </div>

        <details v-if="isAdmin && visitPlanningExemptFirms.length" class="rounded-xl border border-slate-200 bg-white p-3 text-sm dark:border-slate-700 dark:bg-slate-800">
            <summary class="cursor-pointer font-semibold">Yönetici takvim uyarısından çıkarılan tesisler · {{ visitPlanningExemptFirms.length }}</summary>
            <p class="mt-2 text-xs text-slate-500">Bu tesisler yalnızca yönetici uyarısında gösterilmez. Ziyaret planlanabilir.</p>
            <ul class="mt-2 space-y-2">
                <li v-for="firm in visitPlanningExemptFirms" :key="firm.id" class="flex flex-wrap items-center justify-between gap-2">
                    <span>{{ facilityDisplayName(firm.name) }}</span>
                    <button type="button" :disabled="!!updatingWarningFirm" class="rounded border border-slate-300 px-2 py-1 text-xs dark:border-slate-600" @click="setWarningExemption(firm, false)">Uyarıya geri al</button>
                </li>
            </ul>
        </details>
        <p v-if="isAdmin && warningUpdateError" role="alert" class="text-sm text-rose-600 dark:text-rose-300">{{ warningUpdateError }}</p>

        <PortalAnnouncement v-for="announcement in announcements.filter(item => !item.acknowledgedAt)" :key="announcement.key" :announcement="announcement" />

        <section v-if="wastewaterReminders?.length" class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100">
            <h2 class="font-bold">Atıksu görüşü doğrulaması</h2>
            <ul class="mt-2 space-y-1">
                <li v-for="reminder in wastewaterReminders" :key="reminder.id">
                    <Link :href="`/firma/${reminder.id}`" class="underline">{{ facilityDisplayName(reminder.name) }}</Link>
                    · {{ reminder.label }}
                </li>
            </ul>
        </section>

        <section aria-label="Tesis dağılımı" class="grid grid-cols-2 xl:grid-cols-4 gap-2">
            <div class="flex items-center justify-between gap-2 bg-white dark:bg-[#1e293b] rounded-lg px-3 py-2 border border-slate-200 dark:border-slate-700">
                <p class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Toplam Tesis</p>
                <p class="text-lg font-bold text-slate-800 dark:text-white">{{ firmSummary?.total ?? 0 }}</p>
            </div>
            <div class="flex items-center justify-between gap-2 bg-white dark:bg-[#1e293b] rounded-lg px-3 py-2 border border-slate-200 dark:border-slate-700">
                <p class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Ek-1</p>
                <p class="text-lg font-bold text-indigo-600 dark:text-indigo-400">{{ firmSummary?.ek1 ?? 0 }}</p>
            </div>
            <div class="flex items-center justify-between gap-2 bg-white dark:bg-[#1e293b] rounded-lg px-3 py-2 border border-slate-200 dark:border-slate-700">
                <p class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Ek-2</p>
                <p class="text-lg font-bold text-sky-600 dark:text-sky-400">{{ firmSummary?.ek2 ?? 0 }}</p>
            </div>
            <div class="flex items-center justify-between gap-2 bg-white dark:bg-[#1e293b] rounded-lg px-3 py-2 border border-slate-200 dark:border-slate-700">
                <p class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Kapsam Dışı</p>
                <p class="text-lg font-bold text-slate-600 dark:text-slate-300">{{ firmSummary?.scopeOutside ?? 0 }}</p>
            </div>
        </section>

        <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
            <div class="bg-white dark:bg-[#1e293b] rounded-lg p-3 border border-slate-200 dark:border-slate-700">
                <p class="text-xs font-semibold text-slate-500 dark:text-slate-400 mb-1">Gecikmiş İşler</p>
                <p class="text-2xl font-bold text-slate-800 dark:text-white">{{ ozet.gecikmis }}</p>
            </div>
            <div class="bg-white dark:bg-[#1e293b] rounded-lg p-3 border border-slate-200 dark:border-slate-700">
                <p class="text-xs font-semibold text-slate-500 dark:text-slate-400 mb-1">Kritik</p>
                <p class="text-2xl font-bold text-slate-800 dark:text-white">{{ ozet.kritik }}</p>
            </div>
            <div class="bg-white dark:bg-[#1e293b] rounded-lg p-3 border border-slate-200 dark:border-slate-700">
                <p class="text-xs font-semibold text-slate-500 dark:text-slate-400 mb-1">Yaklaşan</p>
                <p class="text-2xl font-bold text-slate-800 dark:text-white">{{ ozet.yaklasan }}</p>
            </div>
            <div class="bg-white dark:bg-[#1e293b] rounded-lg p-3 border border-slate-200 dark:border-slate-700">
                <p class="text-xs font-semibold text-slate-500 dark:text-slate-400 mb-1">Veri Yok</p>
                <p class="text-2xl font-bold text-slate-800 dark:text-white">{{ ozet.veriYok }}</p>
            </div>
        </div>

        <div v-if="isAdmin" class="bg-white dark:bg-[#1e293b] rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
            <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-800/30">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-bold text-slate-800 dark:text-white">Danışman yükü</h2>
                        <p class="mt-0.5 text-[11px] text-slate-500">Satıra tıklayınca o danışmanın tarihi belli en acil işleri açılır. Veri yok kayıtları bu listeye girmez.</p>
                    </div>
                    <Link href="/raporlar" class="shrink-0 text-xs font-semibold text-indigo-600 hover:text-indigo-700 dark:text-indigo-400">Tüm işler</Link>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50 dark:bg-slate-800/50 text-slate-500 dark:text-slate-400 text-[11px] uppercase tracking-wider font-semibold">
                            <th class="px-4 py-2.5">Danışman</th>
                            <th class="px-4 py-2.5 text-right">Tesis</th>
                            <th class="px-4 py-2.5 text-right">Gecikmiş</th>
                            <th class="px-4 py-2.5 text-right">Kritik</th>
                            <th class="px-4 py-2.5 text-right">Yaklaşan</th>
                            <th class="px-4 py-2.5 text-right">Veri yok</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700/50">
                        <template v-for="danisman in danismanlar" :key="danisman.name">
                            <tr class="cursor-pointer text-xs hover:bg-slate-50/80 dark:hover:bg-slate-800/50" @click="toggleConsultant(danisman.name)">
                                <td class="px-4 py-2.5 font-semibold text-slate-800 dark:text-slate-200">
                                    <button type="button" class="text-left" :aria-expanded="openConsultant === danisman.name">
                                        {{ danisman.name }}
                                    </button>
                                </td>
                                <td class="px-4 py-2.5 text-right text-slate-600 dark:text-slate-300">{{ danisman.firmCount }}</td>
                                <td class="px-4 py-2.5 text-right font-semibold text-rose-700 dark:text-rose-400">{{ danisman.overdue }}</td>
                                <td class="px-4 py-2.5 text-right font-semibold text-orange-700 dark:text-orange-400">{{ danisman.crit }}</td>
                                <td class="px-4 py-2.5 text-right font-semibold text-amber-700 dark:text-amber-400">{{ danisman.soon }}</td>
                                <td class="px-4 py-2.5 text-right text-slate-600 dark:text-slate-300">{{ danisman.missing }}</td>
                            </tr>
                            <tr v-if="openConsultant === danisman.name">
                                <td colspan="6" class="bg-slate-50 px-4 py-3 dark:bg-slate-800/40">
                                    <p v-if="danisman.tasks.length === 0" class="text-xs text-slate-500">Tarihi belli öncelikli iş yok.</p>
                                    <table v-else class="w-full text-left text-xs">
                                        <thead>
                                            <tr class="text-[11px] uppercase tracking-wider text-slate-500">
                                                <th class="py-1 pr-3 font-semibold">Tesis</th>
                                                <th class="py-1 pr-3 font-semibold">Konu</th>
                                                <th class="py-1 pr-3 font-semibold">Kalan süre</th>
                                                <th class="py-1 pr-3 font-semibold">Durum</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr v-for="is in danisman.tasks" :key="`${is.firm_id}-${is.konu}`" class="border-t border-slate-200 dark:border-slate-700">
                                                <td class="py-2 pr-3 font-semibold text-slate-800 dark:text-slate-200">
                                                    <Link :href="`/firma/${is.firm_id}`" class="hover:text-indigo-600 dark:hover:text-indigo-400">{{ facilityDisplayName(is.firma) }}</Link>
                                                </td>
                                                <td class="py-2 pr-3 text-slate-600 dark:text-slate-300">{{ is.konu }}</td>
                                                <td class="py-2 pr-3 font-semibold text-slate-700 dark:text-slate-200">{{ kalanSure(is.days) }}</td>
                                                <td class="py-2">
                                                    <span :class="['rounded-full border px-2 py-0.5 text-[10px] font-bold', getStatusColor(is.state)]">{{ is.durum }}</span>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </td>
                            </tr>
                        </template>
                        <tr v-if="danismanlar.length === 0">
                            <td colspan="6" class="px-4 py-6 text-center text-xs text-slate-500">Çalışılan tesis yok.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div v-else class="bg-white dark:bg-[#1e293b] rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
            <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-800/30">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-bold text-slate-800 dark:text-white">Öncelikli işler</h2>
                        <p class="mt-0.5 text-[11px] text-slate-500">Tarihi belli en acil işler. Veri yok kayıtları sayı olarak üstte durur.</p>
                    </div>
                    <Link href="/raporlar" class="shrink-0 text-xs font-semibold text-indigo-600 hover:text-indigo-700 dark:text-indigo-400">Tüm işler</Link>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50 dark:bg-slate-800/50 text-slate-500 dark:text-slate-400 text-[11px] uppercase tracking-wider font-semibold">
                            <th class="px-4 py-2.5">Tesis</th>
                            <th class="px-4 py-2.5">Konu</th>
                            <th class="px-4 py-2.5">Kalan süre</th>
                            <th class="px-4 py-2.5">Durum</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700/50">
                        <tr v-for="is in kendiIsleri" :key="`${is.firm_id}-${is.konu}`" class="text-xs">
                            <td class="px-4 py-2.5 font-semibold text-slate-800 dark:text-slate-200">
                                <Link :href="`/firma/${is.firm_id}`" class="hover:text-indigo-600 dark:hover:text-indigo-400">{{ facilityDisplayName(is.firma) }}</Link>
                            </td>
                            <td class="px-4 py-2.5 text-slate-600 dark:text-slate-300">{{ is.konu }}</td>
                            <td class="px-4 py-2.5 font-semibold text-slate-700 dark:text-slate-200">{{ kalanSure(is.days) }}</td>
                            <td class="px-4 py-2.5">
                                <span :class="['rounded-full border px-2 py-0.5 text-[10px] font-bold', getStatusColor(is.state)]">{{ is.durum }}</span>
                            </td>
                        </tr>
                        <tr v-if="kendiIsleri.length === 0">
                            <td colspan="4" class="px-4 py-6 text-center text-xs text-slate-500">Tarihi belli öncelikli iş yok.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
