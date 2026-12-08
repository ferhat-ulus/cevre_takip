<script setup>
import { computed, reactive, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import PlatformLayout from '@/layouts/PlatformLayout.vue';

defineOptions({ layout: PlatformLayout });

const props = defineProps({
    period: { type: String, required: true },
    firms: { type: Array, default: () => [] },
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
    firm_id: '', period_month: props.period, due_days: '', net_amount: '',
    invoice_issued: false, invoice_number: '', invoice_date: '', note: '',
});
const selectedFirmId = reactive({ value: props.firms[0]?.id || '' });
const topicSelection = reactive({ permit_topic_keys: [], license_topic_keys: [] });
const selectedFirm = computed(() => props.firms.find((firm) => String(firm.id) === String(selectedFirmId.value)) || null);
watch(selectedFirm, (firm) => {
    topicSelection.permit_topic_keys = [...(firm?.topics?.permit_topic_keys || [])];
    topicSelection.license_topic_keys = [...(firm?.topics?.license_topic_keys || [])];
}, { immediate: true });

const paymentForms = reactive({});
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
const changePeriod = (event) => router.get('/muhasebe', { period: event.target.value }, { preserveState: true, preserveScroll: true });
const submitReceivable = () => entry.post('/api/muhasebe/vadeler', { preserveScroll: true, onSuccess: () => entry.reset('firm_id', 'due_days', 'net_amount', 'invoice_issued', 'invoice_number', 'invoice_date', 'note') });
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
    <div class="space-y-5 text-slate-100">
        <section class="rounded-2xl border border-slate-700 bg-[#1e293b] p-5 sm:p-6">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.18em] text-emerald-400">Ulus Çevre</p>
                    <h1 class="mt-1 text-2xl font-extrabold">Muhasebe Takibi</h1>
                    <p class="mt-1 text-sm text-slate-400">Aylık vade, tahsilat ve çevre izin/lisans konuları</p>
                </div>
                <label class="text-sm text-slate-300">Dönem
                    <input :value="period" type="month" class="ml-2 rounded-lg border border-slate-600 bg-slate-800 px-3 py-2 text-white" @change="changePeriod">
                </label>
            </div>
            <div class="mt-4 rounded-lg border border-amber-500/30 bg-amber-500/10 p-3 text-sm text-amber-100">
                Yeni yönetmelik hesabı 1 Ocak 2027 döneminden itibaren uygulanacak. Yeni tarife değerleri yayımlanana kadar sistem tahmini asgari tutar üretmez. Geçmiş dönem tutarları korunur.
            </div>
        </section>

        <section class="grid gap-3 sm:grid-cols-3">
            <div v-for="card in [
                { label: 'Beklenen (KDV hariç)', value: summary.expected_net },
                { label: 'Tahsil edilen (KDV hariç)', value: summary.collected_net },
                { label: 'Kalan (KDV hariç)', value: summary.remaining_net },
            ]" :key="card.label" class="rounded-xl border border-slate-700 bg-[#1e293b] p-4">
                <p class="text-xs font-semibold text-slate-400">{{ card.label }}</p>
                <p class="mt-1 text-xl font-bold">{{ money(card.value) }}</p>
            </div>
        </section>

        <section class="rounded-2xl border border-slate-700 bg-[#1e293b] p-5">
            <h2 class="text-lg font-bold">Aylık vade kaydı</h2>
            <p class="mt-1 text-sm text-slate-400">Vade süresini gün olarak girin. Son ödeme tarihi, fatura kesim tarihine bu gün sayısı eklenerek hesaplanır.</p>
            <form class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4" @submit.prevent="submitReceivable">
                <label class="text-xs font-semibold text-slate-300">Tesis
                    <select v-model="entry.firm_id" required class="mt-1 w-full rounded-lg border border-slate-600 bg-slate-800 px-3 py-2 text-sm text-white">
                        <option value="" disabled>Tesis seçin</option>
                        <option v-for="firm in firms" :key="firm.id" :value="firm.id">{{ firm.name }}</option>
                    </select>
                </label>
                <label class="text-xs font-semibold text-slate-300">Hizmet ayı
                    <input v-model="entry.period_month" required type="month" class="mt-1 w-full rounded-lg border border-slate-600 bg-slate-800 px-3 py-2 text-sm text-white">
                </label>
                <label class="text-xs font-semibold text-slate-300">Vade süresi (gün)
                    <input v-model="entry.due_days" required min="0" max="3650" step="1" type="number" placeholder="Örn. 30" class="mt-1 w-full rounded-lg border border-slate-600 bg-slate-800 px-3 py-2 text-sm text-white">
                </label>
                <label class="text-xs font-semibold text-slate-300">Aylık tutar (KDV hariç)
                    <input v-model="entry.net_amount" required min="0.01" step="0.01" type="number" class="mt-1 w-full rounded-lg border border-slate-600 bg-slate-800 px-3 py-2 text-sm text-white">
                </label>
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
                    <button :disabled="entry.processing" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-bold text-white hover:bg-emerald-500 disabled:opacity-50">Vade kaydet</button>
                </div>
            </form>
        </section>

        <section class="rounded-2xl border border-slate-700 bg-[#1e293b] p-5">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <div><h2 class="text-lg font-bold">{{ period }} vade ve tahsilatlar</h2><p class="text-sm text-slate-400">{{ receivables.length }} tesis kaydı</p></div>
            </div>
            <div v-if="!receivables.length" class="rounded-lg border border-dashed border-slate-600 p-8 text-center text-sm text-slate-400">Bu dönem için henüz vade kaydı yok. Tahsilat girişi, kayıt oluşturulduktan sonra ilgili tesis kartındaki “Tahsilat ekle” alanından yapılır.</div>
            <div v-else class="space-y-3">
                <article v-for="record in receivables" :key="record.id" class="rounded-xl border border-slate-700 bg-slate-900/30 p-4">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0"><h3 class="break-words font-bold">{{ record.firm_name }}</h3><p class="mt-1 text-xs text-slate-400">{{ record.invoice_date ? `Fatura kesim: ${day(record.invoice_date)} · ` : '' }}Vade {{ record.due_days === null ? 'süresi belirtilmemiş' : `${record.due_days} gün` }} · Son ödeme {{ record.due_date ? day(record.due_date) : 'fatura kesilince hesaplanacak' }} · {{ record.invoice_issued ? `Fatura ${record.invoice_number || ''}` : 'Fatura bilgisi girilmedi' }}</p></div>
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

        <section class="rounded-2xl border border-slate-700 bg-[#1e293b] p-5">
            <h2 class="text-lg font-bold">İzin/lisans konuları eşitleme</h2>
            <p class="mt-1 text-sm text-slate-400">Sadece bu konu listeleri ortaklaşır. Onaylanmamış değişiklikler muhasebe hesaplarında kullanılmaz.</p>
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
        </section>
    </div>
</template>
