<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import PlatformLayout from '@/layouts/PlatformLayout.vue';

defineOptions({ layout: PlatformLayout });
const props = defineProps({ offer: Object, priceHistory: Array, revisionHistory: Array, firms: Array, preparers: Array, tags: Array, sourceOptions: Array, statusOptions: Array, cdhsPricing: Object, blockedDates: Array, followUpRules: Object });
const page = usePage();
const isAdmin = computed(() => page.props.auth?.user?.role === 'admin');
const isEditing = computed(() => Boolean(props.offer?.id));
const updateConfirmation = ref(false);
const noteModalOpen = ref(false);
const taxBypassConfirmation = ref(false);
const form = useForm(props.offer ? { ...props.offer } : {
    firm_id: null, customer_type: 'prospect', customer_name: '', tax_office: '', tax_number: '',
    contact_name: '', contact_phone: '', contact_email: '', additional_phones: [], additional_emails: [], address: '', tags: [],
    source_type: 'web', source_detail: '', inquiry_date: (() => { const d = new Date(); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; })(),
    sent_date: '', follow_up_date: '', preparer_id: page.props.auth?.user?.id || null, status: 'bekleniyor', net_amount: '', note: '', sync_firm_name: false,
    cdhs_pricing_snapshot: null, cdhs_permit_scope: 'other', cdhs_permit_topic_keys: [], cdhs_license_topic_keys: [], allow_missing_tax_info: false,
});
form.allow_missing_tax_info ||= false;
form.additional_phones ||= [];
form.additional_emails ||= [];
function formatTurkishPhone(value) {
    let digits = String(value ?? '').replace(/\D/g, '');
    if (digits.startsWith('0090') && digits.length === 14) digits = `0${digits.slice(4)}`;
    else if (digits.startsWith('90') && digits.length === 12) digits = `0${digits.slice(2)}`;
    else if (/^[5]\d{9}$/.test(digits) || /^[2-4]\d{9}$/.test(digits)) digits = `0${digits}`;
    digits = digits.slice(0, 11);
    if (!digits) return '';
    return [digits.slice(0, 4), digits.slice(4, 7), digits.slice(7, 9), digits.slice(9, 11)].filter(Boolean).join(' ');
}
if (form.contact_phone) form.contact_phone = formatTurkishPhone(form.contact_phone);
function formatPhoneInput(event) {
    const input = event.target;
    const digitsBeforeCursor = input.value.slice(0, input.selectionStart ?? input.value.length).replace(/\D/g, '').length;
    const formatted = formatTurkishPhone(input.value);
    form.contact_phone = formatted;
    input.value = formatted;
    let cursor = 0;
    let digitsSeen = 0;
    while (cursor < formatted.length && digitsSeen < digitsBeforeCursor) {
        if (/\d/.test(formatted[cursor])) digitsSeen++;
        cursor++;
    }
    input.setSelectionRange(cursor, cursor);
}
function formatAdditionalPhoneInput(event, index) {
    form.additional_phones[index] = formatTurkishPhone(event.target.value);
    event.target.value = form.additional_phones[index];
}
const addAdditionalPhone = () => form.additional_phones.push('');
const removeAdditionalPhone = index => form.additional_phones.splice(index, 1);
const addAdditionalEmail = () => form.additional_emails.push('');
const removeAdditionalEmail = index => form.additional_emails.splice(index, 1);
const followUpTouched = ref(false);
const priceRevealed = ref(!isEditing.value);
const firmQuery = ref('');
const tagQuery = ref('');
const filteredTags = computed(() => {
    const query = tagQuery.value.trim().toLocaleLowerCase('tr-TR');
    return props.tags.filter(tag => !query || tag.toLocaleLowerCase('tr-TR').includes(query));
});
const firmOptions = computed(() => {
    const query = firmQuery.value.trim().toLocaleLowerCase('tr-TR');
    return props.firms.filter(firm => !query || firm.name.toLocaleLowerCase('tr-TR').includes(query)).slice(0, 80);
});
const isCdhsOffer = computed(() => (form.tags || []).includes('ÇDHS'));
const cdhsScopeOptions = [
    { value: 'ek1', label: 'Ek-1' }, { value: 'ek2', label: 'Ek-2' }, { value: 'other', label: 'Diğer' },
];
const cdhsMinimum = computed(() => {
    if (!props.cdhsPricing) return null;
    const scope = form.cdhs_permit_scope || 'other';
    const rate = Number(props.cdhsPricing.base_percentages?.[scope] ?? 50);
    const base = Math.round(Number(props.cdhsPricing.net_monthly_minimum_wage) * rate) / 100;
    let addition = 0;
    if (['ek1', 'ek2'].includes(scope)) {
        for (const [kind, keys] of [['permits', form.cdhs_permit_topic_keys], ['licenses', form.cdhs_license_topic_keys]]) {
            const topics = props.cdhsPricing[kind] || [];
            for (const key of keys || []) {
                const topic = topics.find(item => item.key === key);
                const fee = topic?.fees?.[scope] || topic?.fees?.standard;
                if (fee) addition += Math.round(Number(fee.net) * Number(props.cdhsPricing.topic_fee_percent) + Number.EPSILON) / 100;
            }
        }
    }
    return { scope, rate, base, addition: Math.round(addition * 100) / 100, total: Math.round((base + addition) * 100) / 100 };
});
const cdhsScopeLabel = computed(() => cdhsScopeOptions.find(option => option.value === form.cdhs_permit_scope)?.label || 'Diğer');
const cdhsMinimumLines = computed(() => {
    if (!cdhsMinimum.value || !['ek1', 'ek2'].includes(form.cdhs_permit_scope)) return [];
    const lines = [];
    for (const [kind, keys, label] of [['permits', form.cdhs_permit_topic_keys, 'İzin'], ['licenses', form.cdhs_license_topic_keys, 'Lisans']]) {
        for (const key of keys || []) {
            const topic = (props.cdhsPricing?.[kind] || []).find(item => item.key === key);
            const fee = topic?.fees?.[form.cdhs_permit_scope] || topic?.fees?.standard;
            if (topic && fee) lines.push({ label: `${label}: ${topic.label}`, amount: Math.round(Number(fee.net) * Number(props.cdhsPricing.topic_fee_percent)) / 100 });
        }
    }
    return lines;
});
const cdhsSignature = computed(() => JSON.stringify([isCdhsOffer.value, form.cdhs_permit_scope, form.cdhs_permit_topic_keys, form.cdhs_license_topic_keys]));
const lastAutomaticAmount = ref(props.offer?.cdhs_pricing_snapshot?.minimum_net_amount ?? null);
watch(cdhsSignature, () => {
    if (!isCdhsOffer.value || !cdhsMinimum.value) return;
    const current = form.net_amount === '' || form.net_amount === null ? null : Number(form.net_amount);
    if (current === null || (lastAutomaticAmount.value !== null && Math.abs(current - Number(lastAutomaticAmount.value)) < 0.005)) {
        form.net_amount = cdhsMinimum.value.total.toFixed(2);
        lastAutomaticAmount.value = cdhsMinimum.value.total;
    }
}, { immediate: true });
const belowCdhsMinimum = computed(() => isCdhsOffer.value && cdhsMinimum.value && Number(form.net_amount || 0) + 0.00001 < cdhsMinimum.value.total);
const vatAmount = computed(() => form.net_amount === '' || form.net_amount === null ? null : Math.round(Number(form.net_amount || 0) * 20) / 100);
const grossAmount = computed(() => vatAmount.value === null ? null : Math.round((Number(form.net_amount || 0) + vatAmount.value) * 100) / 100);
const sourceDetailLabel = computed(() => ({ person: 'Kişi adı', business: 'İşletme adı', other: 'Kaynak açıklaması' }[form.source_type] || 'Kaynak ayrıntısı'));
watch(() => form.source_type, sourceType => {
    if (!['person', 'business', 'other'].includes(sourceType)) form.source_detail = '';
});
const savedSourceLabel = computed(() => {
    const source = props.sourceOptions.find(item => item.value === props.offer?.source_type)?.label || '—';
    return props.offer?.source_detail ? `${source} · ${props.offer.source_detail}` : source;
});
const savedPreparerName = computed(() => props.preparers.find(person => String(person.id) === String(props.offer?.preparer_id))?.name || '—');
const savedVatAmount = computed(() => props.offer?.net_amount === null || props.offer?.net_amount === undefined ? null : Math.round(Number(props.offer.net_amount) * 20) / 100);
const savedGrossAmount = computed(() => savedVatAmount.value === null ? null : Math.round((Number(props.offer.net_amount) + savedVatAmount.value) * 100) / 100);
const formatDay = value => value ? new Intl.DateTimeFormat('tr-TR', { day: 'numeric', month: 'long', year: 'numeric' }).format(new Date(`${String(value).slice(0, 10)}T12:00:00`)) : 'Teklif tarihi girilmedi';
const positiveMissing = computed(() => {
    if (!['olumlu', 'sozlesme_yenileme'].includes(form.status)) return [];
    const required = [
        ['customer_name', 'Unvan'], ['contact_name', 'İletişim kişisi'], ['contact_phone', 'Telefon'],
        ['contact_email', 'E-posta'], ['address', 'Adres'],
    ];
    return required.filter(([key]) => !String(form[key] ?? '').trim()).map(([, label]) => label);
});
const missingTaxInfo = computed(() => ['olumlu', 'sozlesme_yenileme'].includes(form.status)
    ? [['tax_office', 'Vergi dairesi'], ['tax_number', 'Vergi numarası']].filter(([key]) => !String(form[key] ?? '').trim()).map(([, label]) => label)
    : []);
watch(() => form.status, status => {
    if (!['olumlu', 'sozlesme_yenileme'].includes(status)) form.allow_missing_tax_info = false;
});
const revisionFieldLabels = {
    firm_id: 'Mevcut tesis bağlantısı', customer_type: 'Müşteri türü', customer_name: 'Ticari unvan',
    tax_office: 'Vergi dairesi', tax_number: 'Vergi numarası', contact_name: 'İletişim kişisi',
    contact_phone: 'Telefon', contact_email: 'E-posta', address: 'Adres', tags: 'Teklif konuları',
    source_type: 'Ulaşım kaynağı', source_detail: 'Kaynak açıklaması', inquiry_date: 'İlk temas tarihi',
    sent_date: 'Teklif gönderim tarihi', follow_up_date: 'Sonraki takip tarihi', preparer_id: 'Teklifi hazırlayan kişi',
    status: 'Teklif durumu', net_amount: 'Teklif tutarı', note: 'Teklif notu',
    cdhs_permit_scope: 'ÇDHS tesis kapsamı', cdhs_permit_topic_keys: 'Çevre izin konuları',
    cdhs_license_topic_keys: 'Çevre lisans konuları',
};
const comparable = (key, value) => {
    if (['tags', 'cdhs_permit_topic_keys', 'cdhs_license_topic_keys'].includes(key)) return JSON.stringify([...(value || [])].sort());
    if (key === 'net_amount') return value === null || value === '' ? '' : Number(value).toFixed(2);
    if (key === 'firm_id' || key === 'preparer_id') return value === null || value === '' ? '' : String(value);
    return String(value ?? '').trim();
};
const changedFields = computed(() => Object.keys(revisionFieldLabels).filter(key =>
    comparable(key, form[key]) !== comparable(key, props.offer?.[key]),
));
const effectiveChangedFields = computed(() => [
    ...changedFields.value,
    ...(form.sync_firm_name && form.firm_id ? ['sync_firm_name'] : []),
]);
const revisionHistory = computed(() => props.revisionHistory || []);
const latestRevision = computed(() => revisionHistory.value[0] || null);
const revisionDate = value => value ? new Intl.DateTimeFormat('tr-TR', {
    dateStyle: 'medium', timeStyle: 'short',
}).format(new Date(value)) : 'Tarih bilgisi yok';
const legacyUpdatedAt = computed(() => {
    const created = props.offer?.created_at ? new Date(props.offer.created_at).getTime() : 0;
    const updated = props.offer?.updated_at ? new Date(props.offer.updated_at).getTime() : 0;
    return updated > created + 1000 ? props.offer.updated_at : null;
});

const followUpBusinessDays = computed(() => (form.tags || []).some(tag => (props.followUpRules?.special_tags || []).includes(tag))
    ? Number(props.followUpRules?.special_days || 3)
    : Number(props.followUpRules?.default_days || 5));
const addBusinessDays = (date, count) => {
    if (!date) return '';
    const next = new Date(`${date}T00:00:00Z`);
    let remaining = count;
    while (remaining > 0) {
        next.setUTCDate(next.getUTCDate() + 1);
        const day = next.getUTCDay();
        const value = `${next.getUTCFullYear()}-${String(next.getUTCMonth() + 1).padStart(2, '0')}-${String(next.getUTCDate()).padStart(2, '0')}`;
        if (day === 0 || day === 6 || (props.blockedDates || []).includes(value)) continue;
        remaining--;
    }
    return `${next.getUTCFullYear()}-${String(next.getUTCMonth() + 1).padStart(2, '0')}-${String(next.getUTCDate()).padStart(2, '0')}`;
};
watch(() => form.sent_date, (date, previous) => {
    if (!date || !previous || !followUpTouched.value) form.follow_up_date = date ? addBusinessDays(date, followUpBusinessDays.value) : '';
});
watch(() => (form.tags || []).join('|'), () => {
    if (!followUpTouched.value && form.sent_date) form.follow_up_date = addBusinessDays(form.sent_date, followUpBusinessDays.value);
});

const chooseFirm = () => {
    const firm = props.firms.find(item => String(item.id) === String(form.firm_id));
    if (!firm) return;
    form.customer_type = 'existing';
    form.customer_name = firm.name || '';
    form.tax_office = firm.tax_office || '';
    form.tax_number = firm.tax_number || '';
    form.contact_name = firm.contact_name || '';
    form.contact_phone = formatTurkishPhone(firm.contact_phone || '');
    form.contact_email = firm.contact_email || '';
    form.additional_phones = [];
    form.additional_emails = [];
    form.address = firm.address || '';
    form.cdhs_permit_scope = firm.permit_scope || 'other';
    form.cdhs_permit_topic_keys = [...(firm.permit_topic_keys || [])];
    form.cdhs_license_topic_keys = [...(firm.license_topic_keys || [])];
};
const chooseProspect = () => {
    form.firm_id = null;
    form.customer_type = 'prospect';
};
const setSentToday = () => {
    const now = new Date();
    form.sent_date = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
    followUpTouched.value = false;
    form.follow_up_date = addBusinessDays(form.sent_date, followUpBusinessDays.value);
};
const saveOffer = () => {
    if (missingTaxInfo.value.length && !form.allow_missing_tax_info) {
        taxBypassConfirmation.value = true;
        return;
    }
    if (form.sent_date && !form.follow_up_date) form.follow_up_date = addBusinessDays(form.sent_date, followUpBusinessDays.value);
    if (isEditing.value) form.put(`/api/teklifler/${props.offer.id}`);
    else form.post('/api/teklifler');
};
const confirmTaxBypass = () => {
    form.allow_missing_tax_info = true;
    taxBypassConfirmation.value = false;
    saveOffer();
};
const submit = () => {
    if (isEditing.value) {
        updateConfirmation.value = true;
        return;
    }
    saveOffer();
};
const formatMoney = value => new Intl.NumberFormat('tr-TR', { style: 'currency', currency: 'TRY' }).format(Number(value || 0));
const useCdhsMinimum = () => {
    if (!cdhsMinimum.value) return;
    form.net_amount = cdhsMinimum.value.total.toFixed(2);
    lastAutomaticAmount.value = cdhsMinimum.value.total;
};
</script>

<template>
    <Head :title="isEditing ? 'Teklifi Düzenle' : 'Yeni Teklif'" />
    <div class="mx-auto max-w-4xl space-y-5">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div><p class="text-xs font-bold uppercase tracking-widest text-brand-700 dark:text-brand-400">Teklif Takip</p><h1 class="mt-1 text-2xl font-extrabold text-slate-900 dark:text-white">{{ isEditing ? 'Teklif kaydını düzenle' : 'Yeni teklif kaydı' }}</h1><p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Cari bilgiler olumlu sonuç aşamasına kadar boş bırakılabilir.</p></div>
            <Link href="/teklif-takip" class="rounded-lg border border-slate-300 px-4 py-2 font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-800">Listeye dön</Link>
        </header>
        <p v-if="page.props.flash?.success" class="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">{{ page.props.flash.success }}</p>

        <article v-if="isEditing && offer" aria-label="Teklif kartı" class="overflow-hidden rounded-xl border border-brand-200 bg-white shadow-sm dark:border-brand-500/30 dark:bg-[#1e293b]">
            <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-200 bg-brand-50/70 p-5 dark:border-slate-700 dark:bg-brand-500/5">
                <div><p class="text-xs font-bold uppercase tracking-widest text-brand-700 dark:text-brand-300">Teklif kartı</p><h2 class="mt-1 text-lg font-extrabold text-slate-900 dark:text-white">{{ offer.customer_name }}</h2></div>
                <span class="rounded-full bg-white px-3 py-1 text-xs font-bold text-slate-700 shadow-sm dark:bg-slate-800 dark:text-slate-200">{{ statusOptions.find(item => item.value === offer.status)?.label || offer.status }}</span>
            </div>
            <div class="grid gap-5 p-5 sm:grid-cols-2">
                <section><h3 class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Teklif konusu</h3><div class="mt-2 flex flex-wrap gap-1.5"><span v-for="tag in offer.tags || []" :key="tag" class="rounded-full bg-indigo-50 px-2.5 py-1 text-xs font-semibold text-indigo-700 dark:bg-indigo-500/10 dark:text-indigo-300">{{ tag }}</span><span v-if="!offer.tags?.length" class="text-sm text-slate-400">—</span></div></section>
                <section><h3 class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Fiyatlandırma</h3><div class="mt-2 flex items-center gap-3"><div class="min-w-0 flex-1"><p class="text-xs text-slate-500 dark:text-slate-400">KDV hariç</p><p class="mt-0.5 font-bold text-slate-900 dark:text-white">{{ priceRevealed ? (offer.net_amount === null ? 'Fiyat girilmedi' : formatMoney(offer.net_amount)) : '••••••' }}</p></div><div class="min-w-0 flex-1"><p class="text-xs text-slate-500 dark:text-slate-400">%20 KDV</p><p class="mt-0.5 font-semibold text-slate-700 dark:text-slate-200">{{ priceRevealed ? (savedVatAmount === null ? '—' : formatMoney(savedVatAmount)) : '••••' }}</p></div><div class="min-w-0 flex-1"><p class="text-xs text-slate-500 dark:text-slate-400">KDV dâhil</p><p class="mt-0.5 font-semibold text-slate-700 dark:text-slate-200">{{ priceRevealed ? (savedGrossAmount === null ? '—' : formatMoney(savedGrossAmount)) : '••••' }}</p></div></div><button v-if="offer.net_amount !== null" type="button" class="mt-2 text-xs font-semibold text-brand-700 underline dark:text-brand-300" @click="priceRevealed = !priceRevealed">{{ priceRevealed ? 'Fiyatı gizle' : 'Fiyatı göster' }}</button><div v-if="priceRevealed && offer.cdhs_pricing_snapshot" class="mt-3 space-y-1 border-t border-slate-200 pt-2 text-xs text-slate-600 dark:border-slate-700 dark:text-slate-300"><p>{{ offer.cdhs_pricing_snapshot.year }} tarifesi · {{ offer.cdhs_pricing_snapshot.scope === 'ek1' ? 'Ek-1' : offer.cdhs_pricing_snapshot.scope === 'ek2' ? 'Ek-2' : 'Diğer' }} · Asgari ücretin %{{ offer.cdhs_pricing_snapshot.base_percentage }}’i: {{ formatMoney(offer.cdhs_pricing_snapshot.base_amount) }}</p><p v-for="(item, index) in offer.cdhs_pricing_snapshot.topic_additions" :key="index">{{ item.type }}: {{ item.label }} · %{{ item.percentage }}: {{ formatMoney(item.amount) }}</p><p class="font-semibold">Asgari teklif: {{ formatMoney(offer.cdhs_pricing_snapshot.minimum_net_amount) }} (KDV hariç)</p></div></section>
                <section><h3 class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Ulaşım şekli</h3><p class="mt-1 text-sm font-medium text-slate-800 dark:text-slate-100">{{ savedSourceLabel }}</p></section>
                <section><h3 class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Tekliflendiren kişi</h3><p class="mt-1 text-sm font-medium text-slate-800 dark:text-slate-100">{{ savedPreparerName }}</p></section>
                <section class="sm:col-span-2"><h3 class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Teklif tarihi</h3><p class="mt-1 text-sm font-medium text-slate-800 dark:text-slate-100">{{ formatDay(offer.sent_date) }}</p></section>
                <section v-if="offer.note" class="sm:col-span-2"><h3 class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Not</h3><button type="button" class="mt-1 text-sm font-semibold text-brand-700 underline dark:text-brand-300" @click="noteModalOpen = true">Kaydedilmiş notu aç</button></section>
            </div>
        </article>

        <form class="space-y-5" @submit.prevent="submit">
            <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-[#1e293b]">
                <h2 class="font-bold text-slate-900 dark:text-white">Müşteri ve cari bilgiler</h2>
                <div class="mt-4 flex flex-wrap gap-2">
                    <button type="button" :class="['rounded-lg px-3 py-2 text-sm font-semibold', form.customer_type === 'existing' ? 'bg-brand-600 text-white' : 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200']" @click="form.customer_type = 'existing'; form.firm_id = null">Mevcut tesis</button>
                    <button type="button" :class="['rounded-lg px-3 py-2 text-sm font-semibold', form.customer_type === 'prospect' ? 'bg-brand-600 text-white' : 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200']" @click="chooseProspect">Yeni müşteri adayı</button>
                </div>
                <div v-if="form.customer_type === 'existing'" class="mt-4 grid gap-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
                    <label class="text-xs font-semibold text-slate-600 dark:text-slate-300">Tesis ara<input v-model="firmQuery" type="search" placeholder="Tesis adının bir kısmını yazın" class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-2.5 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white"></label>
                    <label class="text-xs font-semibold text-slate-600 dark:text-slate-300">Mevcut tesis<select v-model="form.firm_id" class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-2.5 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white" @change="chooseFirm"><option :value="null">Tesis seçin</option><option v-for="firm in firmOptions" :key="firm.id" :value="firm.id">{{ firm.name }}</option></select></label>
                </div>
                <p v-if="form.errors.firm_id" class="mt-2 text-xs text-rose-600">Mevcut tesis seçin veya yeni müşteri adayı seçeneğine geçin.</p>
                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                    <label class="text-xs font-semibold text-slate-600 dark:text-slate-300 sm:col-span-2">Ticari unvan <span class="text-rose-600">*</span><input v-model="form.customer_name" maxlength="255" class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-2.5 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white"></label>
                    <label class="text-xs font-semibold text-slate-600 dark:text-slate-300">Vergi dairesi<input v-model="form.tax_office" class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-2.5 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white"></label>
                    <label class="text-xs font-semibold text-slate-600 dark:text-slate-300">Vergi numarası<input v-model="form.tax_number" class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-2.5 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white"></label>
                    <label class="text-xs font-semibold text-slate-600 dark:text-slate-300">İletişim kişisi<input v-model="form.contact_name" class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-2.5 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white"></label>
                    <div class="text-xs font-semibold text-slate-600 dark:text-slate-300"><label>Telefon (cep veya sabit, ana)<input v-model="form.contact_phone" type="tel" inputmode="tel" maxlength="14" autocomplete="tel-national" placeholder="0535 111 12 34 / 0212 123 45 67" title="Cep telefonu veya şehir kodlu sabit hat girin. +90 ile başlayan numaralar yapıştırıldığında düzenlenir." @input="formatPhoneInput" class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-2.5 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white"></label><span class="mt-1 block text-[11px] font-normal text-slate-500">Örnek: 0535 111 12 34 veya 0212 123 45 67 · İlk numara ana iletişim numarası olur.</span><label v-for="(phone, index) in form.additional_phones" :key="`phone-${index}`" class="mt-2 block">Ek telefon {{ index + 1 }}<span class="mt-1 flex gap-2"><input :value="phone" type="tel" inputmode="tel" maxlength="14" placeholder="0535 111 12 34 / 0212 123 45 67" @input="formatAdditionalPhoneInput($event, index)" class="min-w-0 flex-1 rounded-lg border border-slate-300 bg-white p-2.5 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white"><button type="button" class="rounded border px-2" @click="removeAdditionalPhone(index)">Kaldır</button></span></label><button type="button" class="mt-2 text-xs font-semibold text-brand-700 dark:text-brand-300" @click="addAdditionalPhone">+ Ek telefon</button><span v-if="form.errors.contact_phone" class="mt-1 block text-xs font-normal text-rose-600">{{ form.errors.contact_phone }}</span></div>
                    <div class="text-xs font-semibold text-slate-600 dark:text-slate-300"><label>E-posta (ana)<input v-model="form.contact_email" type="email" class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-2.5 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white"></label><label v-for="(email, index) in form.additional_emails" :key="`email-${index}`" class="mt-2 block">Ek e-posta {{ index + 1 }}<span class="mt-1 flex gap-2"><input v-model="form.additional_emails[index]" type="email" class="min-w-0 flex-1 rounded-lg border border-slate-300 bg-white p-2.5 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white"><button type="button" class="rounded border px-2" @click="removeAdditionalEmail(index)">Kaldır</button></span></label><button type="button" class="mt-2 text-xs font-semibold text-brand-700 dark:text-brand-300" @click="addAdditionalEmail">+ Ek e-posta</button></div>
                    <label class="text-xs font-semibold text-slate-600 dark:text-slate-300 sm:col-span-2">Adres<textarea v-model="form.address" rows="2" class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-2.5 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white"></textarea></label>
                </div>
                <p v-if="form.firm_id" class="mt-3 text-xs text-slate-500 dark:text-slate-400">Unvan düzeltmesi varsayılan olarak yalnızca bu teklif kaydında kalır.</p>
                <label v-if="form.firm_id" class="mt-3 flex items-start gap-2 rounded-lg border border-slate-200 p-3 text-sm text-slate-700 dark:border-slate-700 dark:text-slate-200"><input v-model="form.sync_firm_name" type="checkbox" class="mt-0.5 rounded"><span>Unvan düzeltmesini bağlı tesis kaydına da uygula.</span></label>
                <p v-if="form.firm_id && ['olumlu', 'sozlesme_yenileme'].includes(form.status)" class="mt-3 rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800 dark:bg-emerald-500/10 dark:text-emerald-200">Olumlu veya sözleşme yenileme sonucu kaydedildiğinde tamamlanan cari, iletişim ve adres bilgileri bağlı tesis kaydına aktarılır. Unvan yalnızca yukarıdaki seçenek işaretliyse güncellenir.</p>
                <p v-if="form.errors.customer_name" class="mt-2 text-xs text-rose-600">{{ form.errors.customer_name }}</p>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-[#1e293b]">
                <h2 class="font-bold text-slate-900 dark:text-white">Teklif konusu ve kaynak</h2>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">En az bir konu etiketi seçilmelidir.</p>
                <input v-model="tagQuery" type="search" placeholder="Etiketlerde ara" class="mt-3 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white">
                <div class="mt-3 grid max-h-48 grid-cols-2 gap-1.5 overflow-y-auto rounded-lg border border-slate-200 p-2 sm:grid-cols-3 lg:grid-cols-4 dark:border-slate-700">
                    <label v-for="tag in filteredTags" :key="tag" class="flex min-w-0 cursor-pointer items-center gap-1.5 rounded-md bg-slate-50 px-2 py-1.5 text-[11px] leading-tight text-slate-700 hover:bg-indigo-50 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700"><input v-model="form.tags" type="checkbox" :value="tag" class="shrink-0 rounded"><span class="min-w-0">{{ tag }}</span></label>
                </div>
                <p v-if="form.errors.tags" class="mt-2 text-xs text-rose-600">En az bir geçerli etiket seçin.</p>
                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                    <label class="text-xs font-semibold text-slate-600 dark:text-slate-300">Ulaşım kaynağı<select v-model="form.source_type" class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-2.5 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white"><option v-for="source in sourceOptions" :key="source.value" :value="source.value">{{ source.label }}</option></select></label>
                    <label v-if="['person', 'business', 'other'].includes(form.source_type)" class="text-xs font-semibold text-slate-600 dark:text-slate-300">{{ sourceDetailLabel }}<input v-model="form.source_detail" required class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-2.5 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white"></label>
                </div>
                <p v-if="form.errors.source_detail" class="mt-2 text-xs text-rose-600">{{ form.errors.source_detail }}</p>
                <div class="mt-4 rounded-lg border border-slate-200 p-3 dark:border-slate-700">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div><p class="text-xs font-semibold text-slate-700 dark:text-slate-200">Teklif notu <span class="font-normal">(isteğe bağlı)</span></p><p class="mt-1 max-w-xl truncate text-xs text-slate-500 dark:text-slate-400">{{ form.note || 'Henüz not eklenmedi.' }}</p></div>
                        <button type="button" class="shrink-0 rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-800" @click="noteModalOpen = true">{{ form.note ? 'Notu düzenle' : 'Not ekle' }}</button>
                    </div>
                    <p class="mt-2 text-right text-[11px] text-slate-500">{{ (form.note || '').length }}/5000</p>
                </div>
                <p v-if="form.errors.note" class="mt-2 text-xs text-rose-600">{{ form.errors.note }}</p>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-[#1e293b]">
                <h2 class="font-bold text-slate-900 dark:text-white">Teklif tarihleri</h2>
                <div class="mt-4 grid gap-3 sm:grid-cols-3">
                    <label class="text-xs font-semibold text-slate-600 dark:text-slate-300">İlk temas tarihi *<input v-model="form.inquiry_date" type="date" required class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-2.5 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white"></label>
                    <label class="text-xs font-semibold text-slate-600 dark:text-slate-300">Teklif gönderim tarihi<input v-model="form.sent_date" type="date" class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-2.5 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white"></label>
                    <label class="text-xs font-semibold text-slate-600 dark:text-slate-300">Sonraki takip tarihi<input v-model="form.follow_up_date" type="date" :min="form.sent_date || undefined" @input="followUpTouched = true" class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-2.5 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white"><span v-if="form.sent_date" class="mt-1 block font-normal">{{ followUpBusinessDays }} iş günü sonra hatırlatma önerilir; hafta sonları ve resmî tatiller sayılmaz.</span></label>
                    <button v-if="!form.sent_date" type="button" class="text-left text-xs font-semibold text-brand-700 underline dark:text-brand-300" @click="setSentToday">Teklif bugün gönderildi olarak işaretle</button>
                    <label v-if="isAdmin" class="text-xs font-semibold text-slate-600 dark:text-slate-300 sm:col-span-2">Teklifi hazırlayan kişi<select v-model="form.preparer_id" required class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-2.5 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white"><option :value="null" disabled>Kişi seçin</option><option v-for="person in preparers" :key="person.id" :value="person.id">{{ person.name }}</option></select></label>
                </div>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-[#1e293b]">
                <h2 class="font-bold text-slate-900 dark:text-white">Fiyat ve sonuç</h2>
                <div v-if="isCdhsOffer" class="mt-4 space-y-4 rounded-lg border border-indigo-200 bg-indigo-50/70 p-4 dark:border-indigo-500/30 dark:bg-indigo-500/5">
                    <div><h3 class="font-semibold text-slate-900 dark:text-white">ÇDHS asgari ücret hesabı · {{ cdhsPricing.year }}</h3><p class="mt-1 text-xs text-slate-600 dark:text-slate-300">KDV hariç aylık net asgari ücret {{ formatMoney(cdhsPricing.net_monthly_minimum_wage) }} üzerinden hesaplanır. Seçimler yalnızca bu teklif kaydında saklanır.</p></div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">Tesis ek kapsamı<select v-model="form.cdhs_permit_scope" class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-2.5 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white"><option v-for="option in cdhsScopeOptions" :key="option.value" :value="option.value">{{ option.label }}</option></select></label>
                    <div v-if="['ek1', 'ek2'].includes(form.cdhs_permit_scope)" class="grid gap-3 sm:grid-cols-2">
                        <section class="min-w-0"><h4 class="text-xs font-semibold text-slate-600 dark:text-slate-300">İzin konuları <span class="font-normal">({{ form.cdhs_permit_topic_keys.length }} seçili)</span></h4><div class="mt-1 max-h-56 space-y-1 overflow-y-auto rounded-lg border border-slate-300 bg-white p-2 dark:border-slate-600 dark:bg-slate-800"><label v-for="topic in cdhsPricing.permits" :key="topic.key" class="flex cursor-pointer items-start gap-2 rounded-md px-2 py-1.5 text-xs text-slate-700 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-700"><input v-model="form.cdhs_permit_topic_keys" type="checkbox" :value="topic.key" class="mt-0.5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"><span>{{ topic.label }}</span></label></div></section>
                        <section class="min-w-0"><h4 class="text-xs font-semibold text-slate-600 dark:text-slate-300">Lisans konuları <span class="font-normal">({{ form.cdhs_license_topic_keys.length }} seçili)</span></h4><div class="mt-1 max-h-56 space-y-1 overflow-y-auto rounded-lg border border-slate-300 bg-white p-2 dark:border-slate-600 dark:bg-slate-800"><label v-for="topic in cdhsPricing.licenses" :key="topic.key" class="flex cursor-pointer items-start gap-2 rounded-md px-2 py-1.5 text-xs text-slate-700 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-700"><input v-model="form.cdhs_license_topic_keys" type="checkbox" :value="topic.key" class="mt-0.5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"><span>{{ topic.label }}</span></label></div></section>
                    </div>
                    <div v-if="cdhsMinimum" class="rounded-lg bg-white p-3 text-sm dark:bg-slate-900/50"><div class="flex flex-wrap items-center justify-between gap-2"><span>{{ cdhsScopeLabel }} asgari ücreti · %{{ cdhsMinimum.rate }}</span><strong>{{ formatMoney(cdhsMinimum.base) }}</strong></div><div v-for="(item, index) in cdhsMinimumLines" :key="index" class="mt-1 flex flex-wrap justify-between gap-2 text-xs text-slate-600 dark:text-slate-300"><span>{{ item.label }} · konu bedelinin %5’i</span><span>{{ formatMoney(item.amount) }}</span></div><div class="mt-2 flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 pt-2 font-bold dark:border-slate-700"><span>Asgari teklif tutarı (KDV hariç)</span><span>{{ formatMoney(cdhsMinimum.total) }}</span></div><button type="button" class="mt-2 text-xs font-semibold text-brand-700 underline dark:text-brand-300" @click="useCdhsMinimum">Asgari tutarı uygula</button></div>
                    <p v-if="form.errors.cdhs_permit_scope" class="text-xs text-rose-600">{{ form.errors.cdhs_permit_scope }}</p>
                </div>
                <div class="mt-4 grid gap-3 sm:grid-cols-3">
                    <div class="text-xs font-semibold text-slate-600 dark:text-slate-300">
                        <div class="flex items-center justify-between gap-2"><label for="offer-net-amount">KDV hariç tutar</label><button v-if="isEditing && form.net_amount !== null && form.net_amount !== ''" type="button" class="text-brand-700 underline dark:text-brand-300" :aria-label="priceRevealed ? 'Fiyatı gizle' : 'Fiyatı göster'" @click="priceRevealed = !priceRevealed">{{ priceRevealed ? 'Gizle' : 'Fiyatı göster' }}</button></div>
                        <input v-if="priceRevealed || !isEditing || form.net_amount === null || form.net_amount === ''" id="offer-net-amount" v-model="form.net_amount" type="number" min="0" step="0.01" class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-2.5 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white">
                        <div v-else class="mt-1 rounded-lg border border-slate-300 bg-slate-50 p-2.5 text-sm tracking-widest text-slate-400 dark:border-slate-600 dark:bg-slate-800">••••••</div>
                    </div>
                    <div class="rounded-lg bg-slate-50 p-3 dark:bg-slate-800"><p class="text-xs text-slate-500">%20 KDV</p><p class="mt-1 font-semibold text-slate-800 dark:text-white">{{ vatAmount === null ? '—' : formatMoney(vatAmount) }}</p></div>
                    <div class="rounded-lg bg-slate-50 p-3 dark:bg-slate-800"><p class="text-xs text-slate-500">KDV dâhil toplam</p><p class="mt-1 font-semibold text-slate-800 dark:text-white">{{ grossAmount === null ? '—' : formatMoney(grossAmount) }}</p></div>
                    <label class="text-xs font-semibold text-slate-600 dark:text-slate-300 sm:col-span-2">Durum<select v-model="form.status" class="mt-1 w-full rounded-lg border border-slate-300 bg-white p-2.5 text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white"><option v-for="status in statusOptions" :key="status.value" :value="status.value">{{ status.label }}</option></select></label>
                </div>
                <p v-if="belowCdhsMinimum" class="mt-3 rounded-lg border border-rose-300 bg-rose-50 p-3 text-sm text-rose-800 dark:border-rose-500/40 dark:bg-rose-500/10 dark:text-rose-200">Girilen tutar ÇDHS asgari tutarının altında. En az {{ formatMoney(cdhsMinimum.total) }} olmalıdır.</p>
                <p v-if="form.errors.net_amount" class="mt-2 text-xs text-rose-600">{{ form.errors.net_amount }}</p>
                <p v-if="positiveMissing.length" class="mt-4 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-100">Olumlu veya sözleşme yenileme sonucu için şu bilgileri tamamlayın: {{ positiveMissing.join(', ') }}.</p>
                <p v-else-if="missingTaxInfo.length" class="mt-4 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-100">Vergi bilgileri eksik ({{ missingTaxInfo.join(', ') }}). Kaydederken uyarıyı onaylayıp bu bilgileri daha sonra tamamlayabilirsiniz.</p>
                <p v-if="form.errors.status" class="mt-2 text-xs text-rose-600">{{ form.errors.status }}</p>
            </section>

            <section v-if="priceHistory?.length" class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-[#1e293b]">
                <div class="flex items-center justify-between gap-2"><h2 class="font-bold text-slate-900 dark:text-white">Fiyat değişiklik geçmişi</h2><button type="button" class="text-xs font-semibold text-brand-700 underline dark:text-brand-300" @click="priceRevealed = !priceRevealed">{{ priceRevealed ? 'Fiyatları gizle' : 'Fiyatları göster' }}</button></div>
                <ul v-if="priceRevealed" class="mt-3 space-y-2 text-sm"><li v-for="(entry, index) in priceHistory" :key="index" class="flex flex-wrap justify-between gap-2 border-t border-slate-100 pt-2 dark:border-slate-700"><span>{{ entry.changed_by || 'Kullanıcı' }} · {{ entry.changed_at ? new Date(entry.changed_at).toLocaleString('tr-TR') : '' }}</span><span>{{ entry.old_net_amount === null ? 'Yeni fiyat' : formatMoney(entry.old_net_amount) }} → {{ entry.new_net_amount === null ? 'Silindi' : formatMoney(entry.new_net_amount) }}</span></li></ul>
                <p v-else class="mt-3 text-sm tracking-widest text-slate-400">••••••••••••••</p>
            </section>

            <div class="flex flex-wrap items-center justify-end gap-3 pb-4"><p v-if="form.errors && Object.keys(form.errors).length" class="mr-auto text-sm text-rose-600">Eksik veya hatalı alanları kontrol edin.</p><Link href="/teklif-takip" class="rounded-lg border border-slate-300 px-4 py-2.5 font-semibold dark:border-slate-600">Vazgeç</Link><button type="submit" :disabled="form.processing || positiveMissing.length > 0" class="rounded-lg bg-brand-600 px-5 py-2.5 font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50">{{ form.processing ? 'Kaydediliyor…' : 'Teklifi kaydet' }}</button></div>
        </form>

        <div v-if="updateConfirmation" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4" @click.self="updateConfirmation = false">
            <section role="dialog" aria-modal="true" aria-labelledby="offer-update-title" class="max-h-[90vh] w-full max-w-xl overflow-y-auto rounded-xl bg-white p-5 shadow-2xl dark:bg-slate-900">
                <h2 id="offer-update-title" class="text-lg font-bold text-slate-900 dark:text-white">Teklif kaydını güncelle?</h2>
                <p class="mt-2 text-sm text-slate-600 dark:text-slate-300">Bu işlem yeni bir teklif oluşturmayacak; <strong>{{ offer?.customer_name }}</strong> kaydını güncelleyecek.</p>
                <div v-if="effectiveChangedFields.length" class="mt-4 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-950 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-100">
                    <p class="font-semibold">Değişecek alanlar</p>
                    <ul class="mt-2 list-inside list-disc">
                        <li v-for="key in effectiveChangedFields" :key="key">{{ key === 'sync_firm_name' ? 'Tesis unvanını firma kartına eşitle' : revisionFieldLabels[key] }}</li>
                    </ul>
                </div>
                <p v-else class="mt-4 rounded-lg bg-slate-100 p-3 text-sm dark:bg-slate-800">Formda kayıtlı alanlarda bir değişiklik görünmüyor.</p>

                <div class="mt-4 rounded-lg border border-slate-200 p-3 text-sm dark:border-slate-700">
                    <p class="font-semibold text-slate-900 dark:text-white">Önceki revizyonlar</p>
                    <p v-if="revisionHistory.length" class="mt-1 text-slate-600 dark:text-slate-300">Bu teklif {{ revisionHistory.length }} kez düzenlenmiş. En son: {{ latestRevision.changed_by || 'Kullanıcı' }} · {{ revisionDate(latestRevision.changed_at) }}.</p>
                    <p v-else-if="legacyUpdatedAt" class="mt-1 text-slate-600 dark:text-slate-300">Bu teklif daha önce {{ revisionDate(legacyUpdatedAt) }} tarihinde güncellenmiş. Önceki alan değişiklikleri için ayrıntılı kayıt tutulmamış.</p>
                    <p v-else class="mt-1 text-slate-600 dark:text-slate-300">Bu teklif için önceki bir revizyon kaydı yok.</p>
                    <ul v-if="revisionHistory.length" class="mt-2 max-h-40 space-y-2 overflow-y-auto">
                        <li v-for="(entry, index) in revisionHistory" :key="index" class="border-t border-slate-200 pt-2 dark:border-slate-700">
                            <span class="font-medium">{{ revisionDate(entry.changed_at) }} · {{ entry.changed_by || 'Kullanıcı' }}</span>
                            <span class="block text-xs text-slate-500 dark:text-slate-400">Değişen alanlar: {{ Object.keys(entry.changes || {}).map(key => revisionFieldLabels[key] || key).join(', ') }}</span>
                        </li>
                    </ul>
                </div>

                <div class="mt-5 flex flex-wrap justify-end gap-2">
                    <button type="button" class="rounded-lg border border-slate-300 px-4 py-2 font-semibold dark:border-slate-600" @click="updateConfirmation = false">Geri dön</button>
                    <button type="button" :disabled="!effectiveChangedFields.length || form.processing" class="rounded-lg bg-brand-600 px-4 py-2 font-semibold text-white disabled:opacity-50" @click="updateConfirmation = false; saveOffer()">Güncellemeyi kaydet</button>
                </div>
            </section>
        </div>
        <div v-if="noteModalOpen" class="fixed inset-0 z-[60] flex items-center justify-center bg-slate-950/60 p-4" @click.self="noteModalOpen = false">
            <section role="dialog" aria-modal="true" aria-labelledby="offer-note-title" class="w-full max-w-xl rounded-xl border border-slate-200 bg-white p-5 shadow-2xl dark:border-slate-700 dark:bg-slate-900" @keydown.esc="noteModalOpen = false">
                <div class="flex items-start justify-between gap-3"><div><h2 id="offer-note-title" class="text-lg font-bold text-slate-900 dark:text-white">Teklif notu</h2><p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Not, teklif kaydedildiğinde saklanır.</p></div><button type="button" aria-label="Pencereyi kapat" class="rounded-lg px-2 py-1 text-xl text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800" @click="noteModalOpen = false">×</button></div>
                <textarea v-model="form.note" maxlength="5000" rows="8" autofocus placeholder="Teklifle ilgili hatırlatmalar veya görüşme notu" class="mt-4 w-full resize-y rounded-lg border border-slate-300 bg-white p-3 text-sm text-slate-900 dark:border-slate-600 dark:bg-slate-800 dark:text-white"></textarea>
                <div class="mt-2 flex items-center justify-between gap-3"><span class="text-xs text-slate-500">{{ (form.note || '').length }}/5000</span><button type="button" class="rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white" @click="noteModalOpen = false">Tamam</button></div>
            </section>
        </div>

        <div v-if="taxBypassConfirmation" class="fixed inset-0 z-[70] flex items-center justify-center bg-slate-950/60 p-4" @click.self="taxBypassConfirmation = false">
            <section role="dialog" aria-modal="true" aria-labelledby="offer-tax-bypass-title" class="w-full max-w-lg rounded-xl border border-amber-300 bg-white p-5 shadow-2xl dark:border-amber-500/40 dark:bg-slate-900">
                <h2 id="offer-tax-bypass-title" class="text-lg font-bold text-slate-900 dark:text-white">Vergi bilgileri eksik</h2>
                <p class="mt-2 text-sm text-slate-600 dark:text-slate-300">{{ missingTaxInfo.join(' ve ') }} girilmemiş. Olumlu sonucu bu bilgiler olmadan kaydedebilirsiniz; cari bilgileri daha sonra tamamlayın.</p>
                <div class="mt-5 flex flex-wrap justify-end gap-2">
                    <button type="button" class="rounded-lg border border-slate-300 px-4 py-2 font-semibold dark:border-slate-600" @click="taxBypassConfirmation = false">Geri dön</button>
                    <button type="button" :disabled="form.processing" class="rounded-lg bg-brand-600 px-4 py-2 font-semibold text-white disabled:opacity-50" @click="confirmTaxBypass">Vergi bilgileri olmadan kaydet</button>
                </div>
            </section>
        </div>
    </div>
</template>
