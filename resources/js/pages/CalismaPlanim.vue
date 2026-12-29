<script setup>
import { computed, ref, watch } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import PortalAnnouncement from '../components/PortalAnnouncement.vue';

const props = defineProps({ initialDate: { type: String, required: true }, plans: { type: Array, default: () => [] }, announcements: { type: Array, default: () => [] } });
const cursor = ref(new Date(`${props.initialDate}T12:00:00`));
const plans = ref([...props.plans]);
const view = ref('month');
const showForm = ref(false);
const saving = ref(false);
const loading = ref(false);
const error = ref('');
const toast = ref('');
const currentUser = usePage().props.auth?.user;
const isAdmin = currentUser?.role === 'admin';
const canTransfer = isAdmin || currentUser?.module_accesses?.environment === 'advisor';
const transferPlan = ref(null);
const facilityQuery = ref('');
const facilityMatches = ref([]);
const chosenFacility = ref(null);
const transferError = ref('');
const transferConflict = ref('');
const approvalNote = ref('');
const transferring = ref(false);
let searchTimer;
let searchSequence = 0;
watch(facilityQuery, (value) => {
    clearTimeout(searchTimer);
    const sequence = ++searchSequence;
    facilityMatches.value = [];
    chosenFacility.value = null;
    if (value.trim().length < 2) return;
    searchTimer = setTimeout(async () => {
        try {
            const response = await fetch(`/api/calisma-planim/tesis-arama?q=${encodeURIComponent(value.trim())}`, { headers: { Accept: 'application/json' } });
            const data = await response.json();
            if (sequence === searchSequence && response.ok) facilityMatches.value = data.facilities || [];
        } catch { /* Search can be retried by typing again. */ }
    }, 250);
});
function openTransfer(plan) {
    const saved = plans.value.find(item => item.id === plan.id);
    if (!saved) return;
    if (['plan_date', 'plan_time', 'title', 'notes', 'facility_label'].some(key => (plan[key] || '') !== (saved[key] || ''))) {
        error.value = 'Önce plan değişikliklerini kaydedin, ardından aktarın.';
        return;
    }
    transferPlan.value = saved;
    facilityQuery.value = plan.facility_label || '';
    chosenFacility.value = null;
    facilityMatches.value = [];
    transferError.value = ''; transferConflict.value = ''; approvalNote.value = '';
}
async function transferVisit(override = false) {
    if (!transferPlan.value || !chosenFacility.value || transferring.value) return;
    if (transferConflict.value && !isAdmin && !approvalNote.value.trim()) {
        transferError.value = 'Yöneticiye gönderilecek açıklamayı yazın.'; return;
    }
    transferring.value = true; transferError.value = '';
    try {
        const response = await fetch(`/api/calisma-planim/${transferPlan.value.id}/ziyarete-aktar`, {
            method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
            body: JSON.stringify({
                firm_id: chosenFacility.value.id, approval_note: approvalNote.value.trim() || null,
                request_approval: Boolean(transferConflict.value && !isAdmin),
                admin_override: Boolean(override && isAdmin),
            }),
        });
        const data = await response.json();
        if (!response.ok) {
            if (data.same_day_conflict || data.monthly_limit_conflict) transferConflict.value = data.same_day_conflict ? 'same_day' : 'monthly';
            else transferConflict.value = '';
            transferError.value = data.error || data.message || 'Aktarım yapılamadı.'; return;
        }
        if (data.plan) {
            const index = plans.value.findIndex(item => item.id === data.plan.id);
            if (index >= 0) plans.value.splice(index, 1, data.plan);
            if (form.value.id === data.plan.id) form.value = { ...data.plan };
        }
        transferPlan.value = null;
        showToast(data.approval_requested ? 'Ziyaret talebi yönetici onayına gönderildi.' : 'Ziyaret takvimine aktarıldı.');
    } catch { transferError.value = 'Aktarım sırasında bağlantı hatası oluştu.'; }
    finally { transferring.value = false; }
}
const today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Istanbul' }).format(new Date());
const form = ref({ id: null, plan_date: today, plan_time: '', title: '', notes: '', facility_label: '', is_completed: false });
const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content;
const monthTitle = computed(() => new Intl.DateTimeFormat('tr-TR', { month: 'long', year: 'numeric' }).format(cursor.value));
const monthStart = computed(() => new Date(cursor.value.getFullYear(), cursor.value.getMonth(), 1));
const monthEnd = computed(() => new Date(cursor.value.getFullYear(), cursor.value.getMonth() + 1, 0));
const monthPlans = computed(() => plans.value.filter((plan) => plan.plan_date.startsWith(`${cursor.value.getFullYear()}-${String(cursor.value.getMonth() + 1).padStart(2, '0')}`)).sort(sortPlans));
const todayPlans = computed(() => plans.value.filter((plan) => plan.plan_date === today).sort(sortPlans));
const completedCount = computed(() => monthPlans.value.filter((plan) => plan.is_completed).length);
const pendingCount = computed(() => monthPlans.value.length - completedCount.value);
const weekdays = ['Pzt', 'Sal', 'Çar', 'Per', 'Cum', 'Cmt', 'Paz'];
const calendarDays = computed(() => {
    const first = monthStart.value;
    const start = new Date(first);
    start.setDate(first.getDate() - ((first.getDay() + 6) % 7));
    return Array.from({ length: 42 }, (_, index) => {
        const date = new Date(start);
        date.setDate(start.getDate() + index);
        const key = dateKey(date);
        return { key, number: date.getDate(), isCurrentMonth: date.getMonth() === cursor.value.getMonth(), isToday: key === today, plans: plans.value.filter((plan) => plan.plan_date === key).sort(sortPlans) };
    });
});

function dateKey(date) {
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}
function sortPlans(a, b) { return a.plan_date.localeCompare(b.plan_date) || (a.plan_time || '99:99').localeCompare(b.plan_time || '99:99'); }
function dateLabel(value, options = { day: 'numeric', month: 'long' }) { return new Intl.DateTimeFormat('tr-TR', { ...options, timeZone: 'Europe/Istanbul' }).format(new Date(`${value}T12:00:00`)); }
function plansForDay(key) { return plans.value.filter((plan) => plan.plan_date === key).sort(sortPlans); }
function openNew(date = today) {
    form.value = { id: null, plan_date: date, plan_time: '', title: '', notes: '', facility_label: '', is_completed: false };
    error.value = ''; showForm.value = true;
}
function openEdit(plan) { form.value = { ...plan }; error.value = ''; showForm.value = true; }
function visibleRange(date) {
    const first = new Date(date.getFullYear(), date.getMonth(), 1);
    first.setDate(first.getDate() - ((first.getDay() + 6) % 7));
    const last = new Date(first);
    last.setDate(first.getDate() + 41);
    return { from: dateKey(first), to: dateKey(last) };
}
async function loadMonth() {
    const range = visibleRange(cursor.value);
    loading.value = true;
    try {
        const response = await fetch(`/api/calisma-planim?from=${range.from}&to=${range.to}`, { headers: { Accept: 'application/json' } });
        const data = await response.json();
        if (!response.ok) throw new Error(data.message || 'Planlar yüklenemedi.');
        const outsideRange = plans.value.filter((plan) => plan.plan_date < range.from || plan.plan_date > range.to);
        plans.value = [...outsideRange, ...(data.plans || [])];
    } catch (err) { showToast(err.message); }
    finally { loading.value = false; }
}
async function savePlan() {
    saving.value = true; error.value = '';
    try {
        const response = await fetch(form.value.id ? `/api/calisma-planim/${form.value.id}` : '/api/calisma-planim', {
            method: form.value.id ? 'PUT' : 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
            body: JSON.stringify({ ...form.value, plan_time: form.value.plan_time || null, notes: form.value.notes || null, facility_label: form.value.facility_label || null }),
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data.message || Object.values(data.errors || {})[0]?.[0] || 'Plan kaydedilemedi.');
        const index = plans.value.findIndex((plan) => plan.id === data.plan.id);
        if (index >= 0) plans.value.splice(index, 1, data.plan); else plans.value.push(data.plan);
        cursor.value = new Date(`${data.plan.plan_date}T12:00:00`); showForm.value = false;
        showToast(form.value.id ? 'Plan güncellendi.' : 'Plan eklendi.');
    } catch (err) { error.value = err.message; }
    finally { saving.value = false; }
}
async function toggleDone(plan) {
    const previous = plan.is_completed; plan.is_completed = !previous;
    try {
        const response = await fetch(`/api/calisma-planim/${plan.id}`, { method: 'PUT', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() }, body: JSON.stringify({ ...plan, is_completed: plan.is_completed }) });
        const data = await response.json(); if (!response.ok) throw new Error(data.message || 'Durum güncellenemedi.');
        Object.assign(plan, data.plan);
    } catch (err) { plan.is_completed = previous; showToast(err.message); }
}
async function removePlan(plan) {
    if (!window.confirm(`“${plan.title}” planı silinsin mi?`)) return;
    try {
        const response = await fetch(`/api/calisma-planim/${plan.id}`, { method: 'DELETE', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() } });
        if (!response.ok) throw new Error('Plan silinemedi.');
        plans.value = plans.value.filter((item) => item.id !== plan.id); showForm.value = false; showToast('Plan silindi.');
    } catch (err) { showToast(err.message); }
}
function shiftMonth(amount) { cursor.value = new Date(cursor.value.getFullYear(), cursor.value.getMonth() + amount, 1); }
function backToToday() { cursor.value = new Date(`${today}T12:00:00`); }
let toastTimer;
function showToast(message) { toast.value = message; clearTimeout(toastTimer); toastTimer = setTimeout(() => { toast.value = ''; }, 2600); }
watch(cursor, loadMonth);
loadMonth();
</script>

<template>
    <Head title="Çalışma Planım" />
    <div class="mx-auto max-w-7xl space-y-5">
        <PortalAnnouncement v-for="announcement in announcements.filter(item => !item.acknowledgedAt)" :key="announcement.key" :announcement="announcement" />
        <header class="flex flex-wrap items-start justify-between gap-4">
            <div><p class="text-xs font-bold uppercase tracking-widest text-indigo-600 dark:text-indigo-300">Kişisel alan</p><h1 class="mt-1 text-2xl font-extrabold tracking-tight text-slate-900 dark:text-white">Çalışma Planım</h1><p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Kendi işlerini planla ve tamamladıklarını işaretle.</p></div>
            <button type="button" class="rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-indigo-700" @click="openNew()">＋ Plan ekle</button>
        </header>

        <div class="flex items-start gap-3 rounded-xl border border-emerald-300/60 bg-emerald-50 px-4 py-3 text-sm text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200">
            <span class="mt-0.5 h-2.5 w-2.5 shrink-0 rounded-full bg-emerald-500"></span><p><strong>Kişisel plan.</strong> Buradaki kayıtlar yalnızca sizin hesabınızda görünür; resmi ziyaret takvimini, atamaları veya bakanlık aktarımını değiştirmez.</p>
        </div>

        <div class="flex flex-wrap gap-2 text-sm">
            <div class="rounded-lg border border-slate-200 bg-white px-3 py-2 dark:border-slate-700 dark:bg-[#1e293b]"><strong class="text-slate-900 dark:text-white">{{ monthPlans.length }}</strong> plan</div>
            <div class="rounded-lg border border-slate-200 bg-white px-3 py-2 dark:border-slate-700 dark:bg-[#1e293b]"><strong class="text-emerald-600">{{ completedCount }}</strong> tamamlandı</div>
            <div class="rounded-lg border border-slate-200 bg-white px-3 py-2 dark:border-slate-700 dark:bg-[#1e293b]"><strong class="text-amber-600">{{ pendingCount }}</strong> bekliyor</div>
        </div>

        <div class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_300px]">
            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-[#1e293b]">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 p-4 dark:border-slate-700">
                    <div class="flex items-center gap-2"><button type="button" aria-label="Önceki ay" class="h-9 w-9 rounded-lg border border-slate-200 text-lg hover:bg-slate-100 dark:border-slate-600 dark:hover:bg-slate-700" @click="shiftMonth(-1)">‹</button><h2 class="min-w-40 text-center text-lg font-bold capitalize text-slate-900 dark:text-white">{{ monthTitle }}</h2><button type="button" aria-label="Sonraki ay" class="h-9 w-9 rounded-lg border border-slate-200 text-lg hover:bg-slate-100 dark:border-slate-600 dark:hover:bg-slate-700" @click="shiftMonth(1)">›</button><button type="button" class="ml-1 rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold dark:border-slate-600" @click="backToToday">Bugün</button></div>
                    <div class="flex items-center gap-2"><span v-if="loading" class="text-xs text-slate-500">Yükleniyor…</span><div class="flex rounded-lg bg-slate-100 p-1 dark:bg-slate-800"><button v-for="option in [{ key: 'month', label: 'Ay' }, { key: 'list', label: 'Liste' }]" :key="option.key" type="button" :class="['rounded-md px-3 py-1.5 text-xs font-semibold', view === option.key ? 'bg-white text-indigo-700 shadow dark:bg-slate-600 dark:text-white' : 'text-slate-500 dark:text-slate-400']" @click="view = option.key">{{ option.label }}</button></div></div>
                </div>
                <template v-if="view === 'month'">
                    <div class="grid grid-cols-7 border-b border-slate-200 dark:border-slate-700"> <div v-for="day in weekdays" :key="day" class="px-1 py-2 text-right text-[11px] font-bold text-slate-500 sm:px-3">{{ day }}</div></div>
                    <div class="grid grid-cols-7">
                        <div v-for="day in calendarDays" :key="day.key" :class="['min-h-24 cursor-pointer border-b border-r border-slate-100 p-1 last:border-r-0 hover:bg-indigo-50/60 dark:border-slate-700 dark:hover:bg-indigo-950/30 sm:min-h-28 sm:p-2', !day.isCurrentMonth ? 'bg-slate-50/70 dark:bg-slate-900/20' : '']" @click="openNew(day.key)">
                            <button type="button" :class="['ml-auto mb-1 grid h-6 w-6 place-items-center rounded-full text-xs', day.isToday ? 'bg-indigo-600 font-bold text-white' : day.isCurrentMonth ? 'text-slate-700 dark:text-slate-200' : 'text-slate-400']" :aria-label="`Yeni plan: ${dateLabel(day.key)}`" @click.stop="openNew(day.key)">{{ day.number }}</button>
                            <button v-for="plan in day.plans.slice(0, 3)" :key="plan.id" type="button" :title="plan.title" :class="['mb-1 block w-full truncate rounded-md border-l-[3px] px-1.5 py-1 text-left text-[10px] leading-tight sm:text-xs', plan.is_completed ? 'border-emerald-500 bg-emerald-50 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-200' : 'border-indigo-500 bg-indigo-50 text-indigo-800 dark:bg-indigo-950/50 dark:text-indigo-200']" @click.stop="openEdit(plan)"><span v-if="plan.plan_time">{{ plan.plan_time }} · </span>{{ plan.title }}</button>
                            <p v-if="day.plans.length > 3" class="pl-1 text-[10px] text-slate-500">+{{ day.plans.length - 3 }} plan daha</p>
                        </div>
                    </div>
                </template>
                <div v-else class="divide-y divide-slate-100 px-4 dark:divide-slate-700">
                    <div v-for="plan in monthPlans" :key="plan.id" class="flex items-start gap-3 py-3"><input type="checkbox" :checked="plan.is_completed" class="mt-1 h-4 w-4 accent-emerald-600" :aria-label="`${plan.title} tamamlandı`" @change="toggleDone(plan)"><div class="min-w-0 flex-1"><div class="text-xs font-semibold text-indigo-600 dark:text-indigo-300">{{ dateLabel(plan.plan_date, { weekday: 'long', day: 'numeric', month: 'long' }) }}<span v-if="plan.plan_time"> · {{ plan.plan_time }}</span></div><button type="button" :class="['mt-0.5 text-left font-semibold', plan.is_completed ? 'text-slate-400 line-through' : 'text-slate-900 dark:text-white']" @click="openEdit(plan)">{{ plan.title }}</button><p v-if="plan.facility_label" class="text-xs text-slate-500">{{ plan.facility_label }}</p></div><button type="button" class="text-xs text-slate-500 hover:text-indigo-600" @click="openEdit(plan)">Düzenle</button></div>
                    <p v-if="!monthPlans.length" class="py-10 text-center text-sm text-slate-500">Bu ay henüz plan yok. Takvimde bir güne tıklayarak veya “Plan ekle” ile başlayabilirsin.</p>
                </div>
                <div class="flex flex-wrap gap-4 border-t border-slate-100 px-4 py-3 text-xs text-slate-500 dark:border-slate-700"><span><i class="mr-1 inline-block h-2 w-2 rounded-full bg-indigo-500"></i>Planlandı</span><span><i class="mr-1 inline-block h-2 w-2 rounded-full bg-emerald-500"></i>Tamamlandı</span><span>Güne tıkla: hızlı plan ekle · Plana tıkla: düzenle</span></div>
            </section>

            <aside class="h-fit rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-[#1e293b]">
                <h2 class="font-bold text-slate-900 dark:text-white">Bugünün planı</h2><p class="mb-3 text-xs capitalize text-slate-500">{{ dateLabel(today, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }) }}</p>
                <div v-for="plan in todayPlans" :key="plan.id" class="flex gap-2 border-t border-slate-100 py-3 dark:border-slate-700"><input type="checkbox" :checked="plan.is_completed" class="mt-0.5 h-4 w-4 accent-emerald-600" :aria-label="`${plan.title} tamamlandı`" @change="toggleDone(plan)"><button type="button" class="min-w-0 flex-1 text-left" @click="openEdit(plan)"><span :class="['block text-sm font-semibold', plan.is_completed ? 'text-slate-400 line-through' : 'text-slate-800 dark:text-slate-100']">{{ plan.title }}</span><span class="mt-1 block text-xs text-slate-500">{{ plan.plan_time || 'Saat belirtilmedi' }}<template v-if="plan.facility_label"> · {{ plan.facility_label }}</template></span></button></div>
                <p v-if="!todayPlans.length" class="rounded-lg bg-slate-50 p-3 text-sm text-slate-500 dark:bg-slate-800">Bugün için plan yok.</p>
                <button type="button" class="mt-3 w-full rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-700" @click="openNew()">＋ Bugüne plan ekle</button>
                <p class="mt-4 border-t border-slate-100 pt-3 text-xs leading-relaxed text-slate-500 dark:border-slate-700">Kişisel çalışma düzeni içindir. Ziyaret takvimi ve resmi atamalarla bağlantısı yoktur.</p>
            </aside>
        </div>

        <div v-if="showForm" class="fixed inset-0 z-50 grid place-items-center overflow-y-auto bg-slate-950/60 p-4" @click.self="showForm = false">
            <form class="my-auto w-full max-w-lg space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-2xl dark:border-slate-700 dark:bg-[#1e293b]" @submit.prevent="savePlan">
                <div><h2 class="text-lg font-bold text-slate-900 dark:text-white">{{ form.id ? 'Planı düzenle' : 'Yeni kişisel plan' }}</h2><p class="mt-1 text-xs text-slate-500">Bu kayıt yalnızca sizin çalışma planınızda görünür.</p></div>
                <label class="block text-sm font-semibold">Plan başlığı *<input v-model="form.title" required maxlength="120" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal dark:border-slate-600 dark:bg-slate-900" placeholder="Örn. Aylık raporu gözden geçir"></label>
                <div class="grid grid-cols-2 gap-3"><label class="block text-sm font-semibold">Tarih *<input v-model="form.plan_date" type="date" required class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal dark:border-slate-600 dark:bg-slate-900"></label><label class="block text-sm font-semibold">Saat<input v-model="form.plan_time" type="time" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal dark:border-slate-600 dark:bg-slate-900"></label></div>
                <label class="block text-sm font-semibold">Not <textarea v-model="form.notes" maxlength="2000" rows="3" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal dark:border-slate-600 dark:bg-slate-900" placeholder="Kendin için kısa bir hatırlatma"></textarea></label>
                <label class="block text-sm font-semibold">Tesis (isteğe bağlı)<input v-model="form.facility_label" maxlength="180" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal dark:border-slate-600 dark:bg-slate-900" placeholder="Yalnızca kişisel not olarak kullanılır"></label>
                <label v-if="form.id" class="flex items-center gap-2 text-sm"><input v-model="form.is_completed" type="checkbox" class="h-4 w-4 accent-emerald-600">Tamamlandı</label>
                <div v-if="form.id" class="rounded-lg border border-slate-200 p-3 dark:border-slate-700">
                    <p v-if="form.visit_transfer_status === 'transferred'" class="text-sm font-semibold text-emerald-700 dark:text-emerald-300">Ziyaret takvimine aktarıldı</p>
                    <p v-else-if="form.visit_transfer_status === 'pending'" class="text-sm font-semibold text-amber-700 dark:text-amber-300">Ziyaret için yönetici onayı bekleniyor</p>
                    <template v-else>
                        <button v-if="canTransfer" type="button" class="rounded-lg border border-indigo-400 px-3 py-2 text-sm font-semibold text-indigo-700 dark:text-indigo-300" @click="openTransfer(form)">Ziyaret takvimine aktar</button>
                        <p class="mt-1 text-xs text-slate-500">Tesis seçerek ziyaret kurallarına göre aktarabilirsiniz.</p>
                    </template>
                </div>
                <p v-if="error" class="rounded-lg bg-red-50 p-2 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-300">{{ error }}</p>
                <div class="flex items-center justify-between border-t border-slate-100 pt-4 dark:border-slate-700"><button v-if="form.id" type="button" class="text-sm font-semibold text-red-600" @click="removePlan(form)">Planı sil</button><span v-else></span><div class="flex gap-2"><button type="button" class="rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-600" @click="showForm = false">Vazgeç</button><button type="submit" :disabled="saving" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-bold text-white disabled:opacity-60">{{ saving ? 'Kaydediliyor…' : 'Kaydet' }}</button></div></div>
            </form>
        </div>
        <div v-if="transferPlan" class="fixed inset-0 z-[55] grid place-items-center overflow-y-auto bg-slate-950/60 p-4" @click.self="!transferring && (transferPlan = null)">
            <form class="my-auto w-full max-w-md space-y-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-xl dark:border-slate-700 dark:bg-[#1e293b]" @submit.prevent="transferVisit(false)">
                <h2 class="text-lg font-bold text-slate-900 dark:text-white">Ziyaret takvimine aktar</h2>
                <p class="text-sm text-slate-500">{{ transferPlan.title }} · {{ dateLabel(transferPlan.plan_date, { day: 'numeric', month: 'long', year: 'numeric' }) }}</p>
                <label class="block text-sm font-semibold">Tesis ara
                    <input v-model="facilityQuery" autocomplete="off" placeholder="Tesis adının bir kısmını yazın"
                           class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal dark:border-slate-600 dark:bg-slate-900">
                </label>
                <div v-if="facilityMatches.length && !chosenFacility" class="max-h-44 overflow-y-auto rounded-lg border border-slate-200 dark:border-slate-600">
                    <button v-for="facility in facilityMatches" :key="facility.id" type="button"
                            class="block w-full px-3 py-2 text-left text-sm hover:bg-indigo-50 dark:hover:bg-slate-700"
                            @click="chosenFacility = facility; transferConflict = ''; transferError = ''">{{ facility.name }}</button>
                </div>
                <p v-if="chosenFacility" class="rounded-lg bg-emerald-50 p-2 text-sm text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">Seçilen tesis · {{ chosenFacility.name }}</p>
                <p v-else class="text-xs text-slate-500">Yalnızca size atanmış aktif tesisler listelenir.</p>
                <label v-if="transferConflict && !isAdmin" class="block text-sm font-semibold">Yöneticiye açıklama *
                    <textarea v-model="approvalNote" required maxlength="2000" rows="3" class="mt-1 w-full rounded-lg border border-slate-300 p-2 font-normal dark:border-slate-600 dark:bg-slate-900"></textarea>
                </label>
                <p v-if="transferError" role="alert" class="text-sm text-rose-700 dark:text-rose-300">{{ transferError }}</p>
                <div class="flex flex-wrap justify-end gap-2">
                    <button type="button" :disabled="transferring" class="rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-600" @click="transferPlan = null; facilityQuery = ''">Vazgeç</button>
                    <button v-if="transferConflict === 'same_day' && isAdmin" type="button" :disabled="transferring || !chosenFacility"
                            class="rounded-lg bg-amber-700 px-3 py-2 text-sm font-semibold text-white disabled:opacity-50" @click="transferVisit(true)">Çakışmayı onayla ve aktar</button>
                    <button v-else type="submit" :disabled="transferring || !chosenFacility"
                            class="rounded-lg bg-indigo-600 px-3 py-2 text-sm font-semibold text-white disabled:opacity-50">
                        {{ transferring ? 'İşleniyor…' : transferConflict && !isAdmin ? 'Yöneticiye gönder' : 'Aktar' }}
                    </button>
                </div>
            </form>
        </div>
        <div v-if="toast" class="fixed bottom-5 left-1/2 z-[60] -translate-x-1/2 rounded-xl border border-emerald-700 bg-emerald-950 px-4 py-2 text-sm text-emerald-100 shadow-lg">{{ toast }}</div>
    </div>
</template>
