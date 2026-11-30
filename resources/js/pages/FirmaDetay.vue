<script setup>
import PortalAnnouncement from '../components/PortalAnnouncement.vue';
import { facilityDisplayName } from '../lib/facilityDisplayName';
import { ref, computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';

const props = defineProps({
    announcements: { type: Array, default: () => [] },
    firm: Object,
    consultants: { type: Array, default: () => [] },
    evaluations: Object,
    canVerifyWastewater: Boolean,
    wastewaterVerification: Object,
    meta: Object,
    canEdit: Boolean,
    canManageEngagement: Boolean
});

const form = ref(JSON.parse(JSON.stringify(props.firm)));
form.value.profile = form.value.profile || {};
form.value.profile.izinBelgeTuru = form.value.profile.izinBelgeTuru || 'izin';
form.value.profile.permitTopicKeys = form.value.profile.permitTopicKeys || [];
form.value.profile.licenseTopicKeys = form.value.profile.licenseTopicKeys || [];
const engagement = ref({
    contract_date: props.firm.contractDate || '',
    started_at: props.firm.serviceStartedAt || '',
    ended_at: props.firm.serviceEndedAt || '',
});
const isSaving = ref(false);
const isSavingConsultant = ref(false);
const isSavingEngagement = ref(false);
const engagementError = ref('');
const consultantError = ref('');
const wastewaterSaving = ref(false);
const wastewaterError = ref('');

async function saveWastewaterVerification(action) {
    wastewaterSaving.value = true;
    wastewaterError.value = '';
    try {
        const response = await fetch(`/api/firms/${props.firm.id}/wastewater-verification`, {
            method: 'PUT',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content,
            },
            body: JSON.stringify({ action }),
        });
        if (!response.ok) {
            const result = await response.json();
            throw new Error(result.message || 'Doğrulama kaydedilemedi.');
        }
        router.reload({
            only: ['wastewaterVerification', 'canVerifyWastewater', 'evaluations'],
            onFinish: () => { wastewaterSaving.value = false; },
        });
    } catch (error) {
        wastewaterError.value = error.message;
        wastewaterSaving.value = false;
    }
}

const goBack = () => {
    const historyIndex = window.navigation?.currentEntry?.index;
    const hasPreviousPage = typeof historyIndex === 'number'
        ? historyIndex > 0
        : window.history.length > 1;

    if (hasPreviousPage) {
        window.history.back();
        return;
    }

    router.visit('/tesisler');
};

const groupedObligations = computed(() => {
    const groups = {};
    props.meta.obligations.forEach(obl => {
        if (!groups[obl.g]) groups[obl.g] = [];
        groups[obl.g].push(obl);
    });
    return groups;
});

const groupTopics = (topics = []) => topics.reduce((groups, topic) => {
    (groups[topic.group] ||= []).push(topic);
    return groups;
}, {});
const groupedPermitTopics = computed(() => groupTopics(props.meta?.permitTopics));
const groupedLicenseTopics = computed(() => groupTopics(props.meta?.licenseTopics));
const selectedPermitTopics = computed(() => (props.meta?.permitTopics || []).filter(topic => form.value.profile.permitTopicKeys.includes(topic.key)));
const selectedLicenseTopics = computed(() => (props.meta?.licenseTopics || []).filter(topic => form.value.profile.licenseTopicKeys.includes(topic.key)));

const getStatusColor = (state) => {
    if (state === 'missing') return 'text-red-700 dark:text-red-300 font-bold';
    if (state === 'overdue') return 'text-rose-600 dark:text-rose-400';
    if (state === 'crit') return 'text-orange-600 dark:text-orange-400';
    if (state === 'soon') return 'text-amber-600 dark:text-amber-400';
    if (state === 'ok') return 'text-emerald-600 dark:text-emerald-400';
    return 'text-slate-500 dark:text-slate-400';
};

// Tarihi GG.AA.YYYY formatına çevirir
const formatDate = (dateString) => {
    if (!dateString) return '-';
    const date = new Date(dateString);
    if (isNaN(date.getTime())) return dateString;
    return new Intl.DateTimeFormat('tr-TR', { day: '2-digit', month: '2-digit', year: 'numeric' }).format(date);
};

const formatDay = (value) => {
    if (!value) return '—';
    const [year, month, day] = String(value).slice(0, 10).split('-');
    return day && month && year ? `${day}.${month}.${year}` : value;
};

const isGfbPermit = computed(() => form.value.profile?.izinBelgeTuru === 'gfb');
const gfbCalculatedDate = (days) => {
    const value = form.value.profile?.gfbTarihi;
    if (!value) return '';
    const [year, month, day] = value.slice(0, 10).split('-').map(Number);
    const date = new Date(Date.UTC(year, month - 1, day + days));
    return `${date.getUTCFullYear()}-${String(date.getUTCMonth() + 1).padStart(2, '0')}-${String(date.getUTCDate()).padStart(2, '0')}`;
};
const gfbCalculatedExpiry = () => {
    const value = form.value.profile?.gfbTarihi;
    if (!value) return '';
    const [year, month, day] = value.slice(0, 10).split('-').map(Number);
    const date = new Date(Date.UTC(year, month - 1, day));
    date.setUTCFullYear(date.getUTCFullYear() + 1);
    return `${date.getUTCFullYear()}-${String(date.getUTCMonth() + 1).padStart(2, '0')}-${String(date.getUTCDate()).padStart(2, '0')}`;
};

const engagementPeriod = computed(() => {
    const start = formatDay(props.firm.serviceStartedAt);
    const end = props.firm.serviceEndedAt ? formatDay(props.firm.serviceEndedAt) : 'devam ediyor';
    return `${start} — ${end}`;
});

const saveEngagement = async () => {
    if (!props.canManageEngagement) return;
    isSavingEngagement.value = true;
    engagementError.value = '';
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

    try {
        const response = await fetch(`/api/firms/${props.firm.id}/engagement`, {
            method: 'PUT',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
            body: JSON.stringify({
                contract_date: engagement.value.contract_date || null,
                started_at: engagement.value.started_at || null,
                ended_at: engagement.value.ended_at || null,
            }),
        });
        const data = await response.json();
        if (response.ok) {
            window.location.reload();
        } else {
            engagementError.value = data.error || 'Çalışma dönemi kaydedilemedi.';
            isSavingEngagement.value = false;
        }
    } catch (err) {
        engagementError.value = 'Sunucuya bağlanılamadı.';
        isSavingEngagement.value = false;
    }
};

const save = async () => {
    if (!props.canEdit) return;
    isSaving.value = true;
    
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    
    try {
        const response = await fetch(`/api/firms/${props.firm.id}`, {
            method: 'PUT',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            },
            body: JSON.stringify({
                sector: form.value.sector,
                note: form.value.note,
                profile: form.value.profile,
                items: form.value.items,
            })
        });

        const data = await response.json();

        if (response.ok) {
            window.location.reload();
        } else {
            alert(data.error || data.message || 'Kaydetme sırasında bir hata oluştu.');
            isSaving.value = false;
        }
    } catch (err) {
        alert('Sunucuya bağlanılamadı. Lütfen tekrar deneyin.');
        isSaving.value = false;
    }
};

const saveConsultantAssignment = async () => {
    if (!props.canManageEngagement) return;

    isSavingConsultant.value = true;
    consultantError.value = '';
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

    try {
        const response = await fetch(`/api/firms/${props.firm.id}`, {
            method: 'PUT',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify({ consultant_user_id: form.value.consultant_user_id || null }),
        });
        const data = await response.json();

        if (response.ok) {
            window.location.reload();
        } else {
            consultantError.value = data.error || data.message || 'Danışman ataması kaydedilemedi.';
            isSavingConsultant.value = false;
        }
    } catch (err) {
        consultantError.value = 'Sunucuya bağlanılamadı.';
        isSavingConsultant.value = false;
    }
};

const changeItemState = (key, state) => {
    form.value.items[key].s = state;
    if (state !== 'secim') delete form.value.items[key].v;
    // Sadece 'Girilmedi' seçilirse tarihi sil. 'Kapsam Dışı' seçilirse tarihi koru.
    if (state === 'girilmedi') {
        form.value.items[key].d = null;
    }
};
</script>

<template>
    <Head :title="facilityDisplayName(firm.name) + ' - Detay'" />

    <div class="w-full space-y-6 pb-20">
        
        <!-- Üst Başlık ve Geri Dön -->
        <div class="flex flex-col md:flex-row justify-between items-start md:items-center bg-white dark:bg-[#1e293b] p-4 md:p-5 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 gap-4">
            
            <div class="flex items-start md:items-center space-x-3 w-full md:w-auto md:flex-1 min-w-0">
                <button type="button" @click="goBack" aria-label="Önceki sayfaya dön" title="Önceki sayfaya dön" class="p-2.5 bg-slate-100 dark:bg-slate-700 rounded-xl hover:bg-slate-200 dark:hover:bg-slate-600 transition-colors shrink-0 text-slate-600 dark:text-slate-300 mt-1 md:mt-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path></svg>
                </button>
                
                <div class="min-w-0 flex-1">
                    <h1 class="text-lg md:text-xl font-bold text-slate-900 dark:text-white tracking-tight line-clamp-2 leading-tight break-words">
                        {{ facilityDisplayName(firm.name) }}
                    </h1>
                    <div class="flex flex-wrap items-center gap-2 mt-2">
                        <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-semibold bg-indigo-50 text-indigo-700 border border-indigo-100 dark:bg-indigo-500/10 dark:text-indigo-400 dark:border-indigo-500/20">
                            <svg class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path></svg>
                            {{ firm.consultant }}
                        </span>
                        <span v-if="firm.serviceEndedAt || firm.status === 'sonlandi' || firm.status === 'arsiv'" class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-semibold bg-slate-200 text-slate-700 border border-slate-300 dark:bg-slate-700 dark:text-slate-200 dark:border-slate-600">
                            Çalışma sonlandı
                        </span>
                        <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-semibold bg-slate-100 text-slate-700 border border-slate-200 dark:bg-slate-700/50 dark:text-slate-300 dark:border-slate-600">
                            <svg class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path></svg>
                            {{ firm.sector || 'Belirtilmemiş' }}
                        </span>
                    </div>
                </div>
            </div>

            <button v-if="canEdit" @click="save" :disabled="isSaving" class="w-full md:w-auto shrink-0 bg-indigo-600 hover:bg-indigo-700 text-white px-5 py-2.5 rounded-xl text-sm font-semibold shadow-sm transition-all disabled:opacity-50 flex items-center justify-center space-x-2">
                <svg v-if="isSaving" class="animate-spin -ml-1 mr-2 h-4 w-4 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                <span>{{ isSaving ? 'Kaydediliyor...' : 'Değişiklikleri Kaydet' }}</span>
            </button>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-4 gap-6">
            
            <!-- SOL TARAF: Profil Bilgileri -->
            <div class="lg:col-span-1 space-y-6">
                <div class="bg-white dark:bg-[#1e293b] p-5 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700">
                    <h3 class="text-lg font-bold text-slate-800 dark:text-white mb-1 border-b pb-2 dark:border-slate-700">Çalışma dönemi</h3>
                    <p class="mt-3 text-[11px] text-slate-500">Sözleşme {{ formatDay(firm.contractDate) }} · Aralık {{ engagementPeriod }}</p>
                    <p v-if="!canManageEngagement" class="mt-2 text-[11px] text-slate-500">Tarihleri yalnızca yönetici değiştirebilir.</p>
                    <div v-else class="mt-4 space-y-3 text-sm">
                        <p v-if="engagementError" class="rounded-lg border border-rose-200 bg-rose-50 p-2 text-xs text-rose-700">{{ engagementError }}</p>
                        <div>
                            <label class="mb-1 block text-xs font-medium dark:text-slate-400" for="contract-date">Sözleşme tarihi</label>
                            <input id="contract-date" v-model="engagement.contract_date" type="date" class="w-full rounded-md border border-slate-300 bg-slate-50 p-2 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white">
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium dark:text-slate-400" for="service-start">Çalışmaya başlama</label>
                            <input id="service-start" v-model="engagement.started_at" type="date" class="w-full rounded-md border border-slate-300 bg-slate-50 p-2 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white">
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium dark:text-slate-400" for="service-end">Çalışma bitişi</label>
                            <input id="service-end" v-model="engagement.ended_at" type="date" class="w-full rounded-md border border-slate-300 bg-slate-50 p-2 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white">
                        </div>
                        <button type="button" @click="saveEngagement" :disabled="isSavingEngagement" class="w-full rounded-lg bg-slate-800 px-3 py-2 text-xs font-semibold text-white hover:bg-slate-900 disabled:opacity-50 dark:bg-slate-700 dark:hover:bg-slate-600">
                            {{ isSavingEngagement ? 'Kaydediliyor...' : 'Dönemi kaydet' }}
                        </button>
                    </div>
                </div>
                <div class="bg-white dark:bg-[#1e293b] p-5 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700">
                    <h3 class="text-lg font-bold text-slate-800 dark:text-white mb-4 border-b pb-2 dark:border-slate-700">Tesis Profili</h3>
                    <div class="mb-5 space-y-3 border-b border-slate-200 pb-5 dark:border-slate-700">
                        <h4 class="text-sm font-semibold text-slate-800 dark:text-slate-200">Cari ve iletişim bilgileri</h4>
                        <label class="block text-xs font-medium dark:text-slate-400">Vergi dairesi<input v-model="form.profile.taxOffice" :disabled="!canEdit" class="mt-1 w-full rounded-md border border-slate-300 bg-slate-50 p-2 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white disabled:opacity-60"></label>
                        <label class="block text-xs font-medium dark:text-slate-400">Vergi numarası<input v-model="form.profile.taxNumber" :disabled="!canEdit" class="mt-1 w-full rounded-md border border-slate-300 bg-slate-50 p-2 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white disabled:opacity-60"></label>
                        <label class="block text-xs font-medium dark:text-slate-400">İletişim kişisi<input v-model="form.profile.contactName" :disabled="!canEdit" class="mt-1 w-full rounded-md border border-slate-300 bg-slate-50 p-2 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white disabled:opacity-60"></label>
                        <label class="block text-xs font-medium dark:text-slate-400">Telefon<input v-model="form.profile.phone" type="tel" :disabled="!canEdit" class="mt-1 w-full rounded-md border border-slate-300 bg-slate-50 p-2 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white disabled:opacity-60"></label>
                        <label class="block text-xs font-medium dark:text-slate-400">E-posta<input v-model="form.profile.email" type="email" :disabled="!canEdit" class="mt-1 w-full rounded-md border border-slate-300 bg-slate-50 p-2 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white disabled:opacity-60"></label>
                        <label class="block text-xs font-medium dark:text-slate-400">Adres<textarea v-model="form.profile.address" rows="3" :disabled="!canEdit" class="mt-1 w-full resize-y rounded-md border border-slate-300 bg-slate-50 p-2 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white disabled:opacity-60"></textarea></label>
                    </div>
                    
                    <div class="space-y-4 text-sm">
                        <div v-if="canManageEngagement">
                            <label class="block text-xs font-medium mb-1 dark:text-slate-400">Sorumlu Danışman</label>
                            <select v-model="form.consultant_user_id" class="w-full rounded-md border border-slate-300 dark:border-slate-600 bg-slate-50 dark:bg-slate-800 p-2 dark:text-white text-sm">
                                <option value="">Atanmamış bırak</option>
                                <option v-for="consultant in consultants" :key="consultant.id" :value="consultant.id">
                                    {{ consultant.name }} — {{ consultant.username }}
                                </option>
                            </select>
                            <p v-if="consultantError" class="mt-2 rounded-lg border border-rose-200 bg-rose-50 p-2 text-xs text-rose-700">{{ consultantError }}</p>
                            <p class="mt-1 text-[10px] text-slate-500">Atama değişikliği kayıt altına alınır; danışman yalnızca kendisine atanmış tesisleri görür.</p>
                            <button type="button" @click="saveConsultantAssignment" :disabled="isSavingConsultant" class="mt-3 w-full rounded-lg bg-indigo-600 px-3 py-2 text-xs font-semibold text-white hover:bg-indigo-700 disabled:opacity-50">
                                {{ isSavingConsultant ? 'Kaydediliyor...' : 'Danışmanı kaydet' }}
                            </button>
                        </div>

                        <div>
                            <label class="block text-xs font-medium mb-1 dark:text-slate-400">Sektör</label>
                            <input type="text" v-model="form.sector" :disabled="!canEdit" class="w-full rounded-md border border-slate-300 dark:border-slate-600 bg-slate-50 dark:bg-slate-800 p-2 dark:text-white text-sm disabled:opacity-60 uppercase">
                        </div>

                        <div>
                            <label class="block text-xs font-medium mb-1 dark:text-slate-400">Genel tesis notu</label>
                            <textarea v-model="form.note" :disabled="!canEdit" rows="4" maxlength="5000" placeholder="Tesise ilişkin genel not ekleyin..." class="w-full resize-y rounded-md border border-slate-300 bg-slate-50 p-2 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white disabled:opacity-60"></textarea>
                            <p class="mt-1 text-[10px] text-slate-500">Bu not yalnızca tesis detayından düzenlenir.</p>
                        </div>

                        <div>
                            <label class="block text-xs font-medium mb-1 dark:text-slate-400">ÇED Kararı</label>
                            <select v-model="form.profile.cedKarari" :disabled="!canEdit" class="w-full rounded-md border border-slate-300 dark:border-slate-600 bg-slate-50 dark:bg-slate-800 p-2 dark:text-white text-sm disabled:opacity-60">
                                <option value="">Seçiniz...</option>
                                <option value="ÇED KAPSAMDIŞI">ÇED KAPSAMDIŞI</option>
                                <option value="ÇED KAPSAMDIŞI-SINIR">ÇED KAPSAMDIŞI-SINIR</option>
                                <option value="ÇED GEREKLİ DEĞİLDİR">ÇED GEREKLİ DEĞİLDİR</option>
                                <option value="ÇED OLUMLU">ÇED OLUMLU</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium mb-1 dark:text-slate-400">ÇED Tarihi</label>
                            <input type="date" v-model="form.profile.cedTarihi" :disabled="!canEdit" class="w-full rounded-md border border-slate-300 dark:border-slate-600 bg-slate-50 dark:bg-slate-800 p-2 dark:text-white text-sm disabled:opacity-60">
                        </div>
                        <div>
                            <label class="block text-xs font-medium mb-1 dark:text-slate-400">Atıksu Kurumu</label>
                            <select v-model="form.profile.atiksuKurum" :disabled="!canEdit" class="w-full rounded-md border border-slate-300 dark:border-slate-600 bg-slate-50 dark:bg-slate-800 p-2 dark:text-white text-sm disabled:opacity-60">
                                <option value="">Seçiniz...</option>
                                <option value="KANALİZASYON İDARESİ">KANALİZASYON İDARESİ</option>
                                <option value="OSB">OSB</option>
                                <option value="ALICI ORTAM">ALICI ORTAM</option>
                                <option value="VİDANJÖR">VİDANJÖR</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium mb-1 dark:text-slate-400">ÇİLY Ek Kapsamı</label>
                            <select v-model="form.profile.izinKonusu" :disabled="!canEdit" class="w-full rounded-md border border-slate-300 dark:border-slate-600 bg-slate-50 dark:bg-slate-800 p-2 dark:text-white text-sm disabled:opacity-60">
                                <option value="">Seçiniz...</option>
                                <option value="İZİN EK-1">İZİN EK-1</option>
                                <option value="İZİN EK-2">İZİN EK-2</option>
                                <option value="KAPSAMDIŞI">KAPSAMDIŞI</option>
                            </select>
                        </div>

                        <div class="rounded-xl border border-slate-200 dark:border-slate-700 p-3">
                            <div class="flex items-center justify-between gap-2">
                                <h4 class="text-sm font-semibold text-slate-800 dark:text-slate-200">Çevre İzin Konuları</h4>
                                <span class="rounded-full bg-indigo-50 px-2 py-0.5 text-[10px] font-semibold text-indigo-700 dark:bg-indigo-500/10 dark:text-indigo-300">{{ form.profile.permitTopicKeys.length }} seçili</span>
                            </div>
                            <p class="mt-1 text-[10px] text-slate-500 dark:text-slate-400">GFB aşamasında seçilen konular izin aşamasına aktarılmak üzere kayıtta tutulur.</p>
                            <details class="group mt-2">
                                <summary class="cursor-pointer select-none rounded-lg bg-slate-50 px-3 py-2 text-xs font-medium text-indigo-700 hover:bg-slate-100 dark:bg-slate-800 dark:text-indigo-300 dark:hover:bg-slate-700">İzin konularını seç / düzenle</summary>
                                <div class="mt-2 space-y-3">
                                    <div v-for="(topics, groupName) in groupedPermitTopics" :key="groupName">
                                        <p class="mb-1 text-[10px] font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ groupName }}</p>
                                        <label v-for="topic in topics" :key="topic.key" class="flex items-start gap-2 rounded-md px-2 py-1.5 text-xs text-slate-700 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800">
                                            <input v-model="form.profile.permitTopicKeys" type="checkbox" :value="topic.key" :disabled="!canEdit" class="mt-0.5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 disabled:opacity-60">
                                            <span>{{ topic.label }}</span>
                                        </label>
                                    </div>
                                </div>
                            </details>
                            <div v-if="selectedPermitTopics.length" class="mt-2 flex flex-wrap gap-1">
                                <span v-for="topic in selectedPermitTopics" :key="topic.key" class="rounded bg-indigo-50 px-2 py-1 text-[10px] text-indigo-800 dark:bg-indigo-500/10 dark:text-indigo-200">{{ topic.label }}</span>
                            </div>
                        </div>

                        <div class="rounded-xl border border-slate-200 dark:border-slate-700 p-3">
                            <div class="flex items-center justify-between gap-2">
                                <h4 class="text-sm font-semibold text-slate-800 dark:text-slate-200">Çevre Lisans Konuları</h4>
                                <span class="rounded-full bg-indigo-50 px-2 py-0.5 text-[10px] font-semibold text-indigo-700 dark:bg-indigo-500/10 dark:text-indigo-300">{{ form.profile.licenseTopicKeys.length }} seçili</span>
                            </div>
                            <p class="mt-1 text-[10px] text-slate-500 dark:text-slate-400">Birden fazla konu seçilebilir; yenileme dönemlerinde seçimleri güncelleyebilirsiniz.</p>
                            <details class="group mt-2">
                                <summary class="cursor-pointer select-none rounded-lg bg-slate-50 px-3 py-2 text-xs font-medium text-indigo-700 hover:bg-slate-100 dark:bg-slate-800 dark:text-indigo-300 dark:hover:bg-slate-700">Lisans konularını seç / düzenle</summary>
                                <div class="mt-2 space-y-3">
                                    <div v-for="(topics, groupName) in groupedLicenseTopics" :key="groupName">
                                        <p class="mb-1 text-[10px] font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ groupName }}</p>
                                        <label v-for="topic in topics" :key="topic.key" class="flex items-start gap-2 rounded-md px-2 py-1.5 text-xs text-slate-700 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800">
                                            <input v-model="form.profile.licenseTopicKeys" type="checkbox" :value="topic.key" :disabled="!canEdit" class="mt-0.5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 disabled:opacity-60">
                                            <span>{{ topic.label }}</span>
                                        </label>
                                    </div>
                                </div>
                            </details>
                            <div v-if="selectedLicenseTopics.length" class="mt-2 flex flex-wrap gap-1">
                                <span v-for="topic in selectedLicenseTopics" :key="topic.key" class="rounded bg-indigo-50 px-2 py-1 text-[10px] text-indigo-800 dark:bg-indigo-500/10 dark:text-indigo-200">{{ topic.label }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SAĞ TARAF: Konular -->
            <div class="lg:col-span-3 space-y-6">
                <div v-for="(obls, groupName) in groupedObligations" :key="groupName" class="bg-white dark:bg-[#1e293b] rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
                    <div class="bg-slate-50 dark:bg-slate-800/50 px-5 py-3 border-b border-slate-200 dark:border-slate-700">
                        <h3 class="text-md font-bold text-indigo-700 dark:text-indigo-400">{{ groupName }}</h3>
                    </div>
                    
                    <div class="divide-y divide-slate-100 dark:divide-slate-700/50">
                        <div v-for="obl in obls" :key="obl.k" class="p-4 grid grid-cols-1 lg:grid-cols-12 gap-4 items-center hover:bg-slate-50/50 dark:hover:bg-slate-800/20 transition-colors">
                            
                            <div class="lg:col-span-4">
                                <div class="font-semibold text-sm text-slate-800 dark:text-slate-200">
                                    <select v-if="obl.k === 'izin'" v-model="form.profile.izinBelgeTuru" :disabled="!canEdit" aria-label="Çevre izin belge türü" class="permit-type-select max-w-full cursor-pointer rounded-md border-0 bg-transparent p-0 pr-6 font-semibold text-sm text-slate-800 focus:ring-2 focus:ring-indigo-500 dark:text-slate-200 disabled:cursor-default disabled:opacity-100">
                                        <option value="gfb">Geçici Faaliyet Belgesi (GFB)</option>
                                        <option value="izin">Çevre İzin/Lisans</option>
                                    </select>
                                    <span v-else>{{ obl.n }}</span>
                                </div>
                                <div class="flex flex-wrap items-center gap-2 mt-1">
                                    <span v-if="obl.k !== 'atiksuGorus' || !wastewaterVerification" :class="['text-xs font-bold', getStatusColor(evaluations[obl.k]?.state)]">
                                        {{ meta.stateL[evaluations[obl.k]?.state] || 'Bilinmiyor' }}
                                    </span>
                                    
                                    <span v-if="evaluations[obl.k]?.days !== null && evaluations[obl.k]?.days !== undefined" class="text-[10px] text-slate-500">
                                        ({{ Math.round(evaluations[obl.k].days) }} gün)
                                    </span>
                                    <span v-if="evaluations[obl.k]?.due" class="text-[10px] text-slate-500 font-semibold">
                                        - Son Tarih: {{ formatDate(evaluations[obl.k].due) }}
                                    </span>
                                </div>
                                <div v-if="evaluations[obl.k]?.label" class="text-[10px] text-slate-400 mt-1 line-clamp-1" :title="evaluations[obl.k].label">
                                    {{ evaluations[obl.k].label }}
                                </div>
                            </div>

                            <div v-if="obl.k === 'izin'" class="lg:col-span-8 flex flex-wrap gap-2 items-center">
                                <input v-if="isGfbPermit" type="date" v-model="form.profile.gfbTarihi" :disabled="!canEdit" aria-label="Geçici Faaliyet Belgesi tarihi" class="rounded-md border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 p-1.5 text-xs dark:text-white disabled:opacity-60 w-36">
                                <template v-else>
                                    <select :value="form.items[obl.k]?.s || ''" @change="changeItemState(obl.k, $event.target.value)" :disabled="!canEdit" class="w-32 rounded-md border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 p-1.5 text-xs dark:text-white disabled:opacity-60">
                                        <option value="">Girilmedi</option>
                                        <option value="tarih">Tarih</option>
                                        <option value="muaf">Kapsam Dışı</option>
                                        <option v-if="form.items[obl.k]?.s === 'secim'" value="secim">{{ form.items[obl.k].v }}</option>
                                    </select>
                                    <input v-if="form.items[obl.k]?.s === 'tarih' || form.items[obl.k]?.s === 'muaf'" type="date" v-model="form.items[obl.k].d" :disabled="!canEdit" class="rounded-md border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 p-1.5 text-xs dark:text-white disabled:opacity-60 w-36" :title="form.items[obl.k]?.s === 'muaf' ? 'Opsiyonel Tarih' : 'Tarih'">
                                </template>
                                <input type="text" v-model="form.items[obl.k].note" :disabled="!canEdit" placeholder="Not ekle..." class="flex-1 min-w-[150px] rounded-md border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 p-1.5 text-xs dark:text-white disabled:opacity-60">
                                <div v-if="isGfbPermit" class="w-full rounded-md border border-amber-200 bg-amber-50 p-2 text-xs text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-200">
                                    GFB geçerlilik süresi 1 yıldır. Çevre İzin/Lisans başvuru son günü GFB tarihinden 180 gün sonra hesaplanır; uyarılar bu son tarihe 60 ve 30 gün kala başlar.
                                    <span v-if="form.profile.gfbTarihi" class="block mt-1">Başvuru son günü: <strong>{{ formatDay(gfbCalculatedDate(180)) }}</strong> · GFB bitişi: <strong>{{ formatDay(gfbCalculatedExpiry()) }}</strong></span>
                                </div>
                            </div>
                            <div v-else class="lg:col-span-8 flex flex-wrap gap-2 items-center">
                                
                                <select :value="form.items[obl.k]?.s || ''" @change="changeItemState(obl.k, $event.target.value)" :disabled="!canEdit" class="w-32 rounded-md border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 p-1.5 text-xs dark:text-white disabled:opacity-60">
                                    <option value="">Girilmedi</option>
                                    <option value="tarih">Tarih</option>
                                    <option value="muaf">Kapsam Dışı</option>
                                    <option v-if="form.items[obl.k]?.s === 'secim'" value="secim">{{ form.items[obl.k].v }}</option>
                                </select>

                                <!-- DÜZELTME: Kütle Denge dahil her şey için artık her zaman tam tarih (type="date") kullanılacak -->
                                <input v-if="form.items[obl.k]?.s === 'tarih' || form.items[obl.k]?.s === 'muaf'" 
                                       type="date" 
                                       v-model="form.items[obl.k].d" 
                                       :disabled="!canEdit" 
                                       class="rounded-md border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 p-1.5 text-xs dark:text-white disabled:opacity-60 w-36" 
                                       :title="form.items[obl.k]?.s === 'muaf' ? 'Opsiyonel Tarih' : 'Tarih'">
                                
                                <input type="text" v-model="form.items[obl.k].note" :disabled="!canEdit" placeholder="Not ekle..." class="flex-1 min-w-[150px] rounded-md border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 p-1.5 text-xs dark:text-white disabled:opacity-60">
                                <template v-if="obl.k === 'atiksuGorus'">
                                    <PortalAnnouncement v-for="announcement in announcements.filter(item => !item.acknowledgedAt)" :key="announcement.key" :announcement="announcement" class="w-full" />
                                </template>
                                <p v-if="obl.k === 'ilUygunluk'" class="w-full text-[10px] text-slate-500 dark:text-slate-400">
                                    Çevre izin bitiş tarihinden önceki son 1 yıl içinde alınan İl Uygunluk yazısı gecikme uyarısını kaldırır.
                                </p>
                                <div v-if="obl.k === 'atiksuGorus' && canVerifyWastewater" class="w-full space-y-2 text-xs">
                                    <p v-if="wastewaterVerification?.confirmedAt">
                                        Son doğrulama {{ formatDate(wastewaterVerification.confirmedAt) }} · {{ wastewaterVerification.confirmedBy }}
                                        <span v-if="wastewaterVerification.due"> · Sonraki doğrulama {{ formatDate(wastewaterVerification.due) }}</span>
                                    </p>
                                    <div v-if="canEdit" class="flex flex-wrap gap-2">
                                        <button v-if="!wastewaterVerification" type="button" :disabled="wastewaterSaving" @click="saveWastewaterVerification('enable')" class="rounded border px-2 py-1 font-semibold">Yıllık doğrulamayı aç</button>
                                        <template v-else>
                                            <button type="button" :disabled="wastewaterSaving" @click="saveWastewaterVerification('confirm')" class="rounded bg-indigo-600 px-2 py-1 font-semibold text-white">Geçerliliği doğrula</button>
                                            <button type="button" :disabled="wastewaterSaving" @click="saveWastewaterVerification('disable')" class="rounded border px-2 py-1">Yenileme takibine dön</button>
                                        </template>
                                    </div>
                                    <p v-if="wastewaterError" role="alert" class="text-rose-600">{{ wastewaterError }}</p>
                                </div>
                            </div>

                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<style>
.permit-type-select option {
    background-color: #fff;
    color: #0f172a;
}
.dark .permit-type-select {
    color-scheme: dark;
}
.dark .permit-type-select option {
    background-color: #1e293b;
    color: #e2e8f0;
}
</style>
