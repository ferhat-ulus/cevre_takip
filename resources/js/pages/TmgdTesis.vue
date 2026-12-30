<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import PlatformLayout from '@/layouts/PlatformLayout.vue';

defineOptions({ layout: PlatformLayout });
const props = defineProps({ facility: Object, obligations: Array, trainings: Array, trainingHistory: Array, visits: Array, confirmingContacts: Array, visitChangeRequests: Array, pendingNameChange: Object, isCoordinator: Boolean, selectedYear: Number, years: Array, consultants: Array });
const entries = ref(Object.fromEntries(props.obligations.map(item => [item.key, { state: item.state || '', record_date: item.record_date || '', approved_at: item.approved_at || '', note: item.note || '' }])));
const saving = ref(false);
const notice = ref('');
const error = ref('');
const visitForm = ref({ visited_at: '', edevlet_same_day: false, edevlet_notified_at: '', visit_note: '' });
const trainingForm = ref({ training_type: 'adr_basic', trained_at: '', note: '' });
const trainingSaving = ref(false);
const editingTrainingId = ref(null);
const trainingEdit = ref({ training_type: '', trained_at: '', note: '' });
const facilityForm = ref({ name: props.facility.name, address: props.facility.address || '', consultant_user_id: props.facility.consultant_user_id || '', consultant_change_reason: '' });
const showNameChangeModal = ref(false);
const nameChangeForm = ref({ proposed_name: '', reason: '' });
const nameChangeSaving = ref(false);
const contactForm = ref({ contact_name: props.facility.contact_name || '', contact_phone: props.facility.contact_phone || '', contact_email: props.facility.contact_email || '', contact_note: props.facility.contact_note || '', additional_contacts: (props.facility.additional_contacts || []).map(contact => ({ ...contact })) });
const showAdditionalContacts = ref(false);
function addAdditionalContact() {
    if (!showAdditionalContacts.value) {
        showAdditionalContacts.value = true;
        if (contactForm.value.additional_contacts.length) return;
    }
    contactForm.value.additional_contacts.push({ name: '', phone: '', email: '', note: '' });
}
function removeAdditionalContact(index) { contactForm.value.additional_contacts.splice(index, 1); }
const engagement = ref({ contract_date: props.facility.contract_date || '', started_at: props.facility.started_at || '', ended_at: props.facility.ended_at || '' });
const savingEngagement = ref(false);
const visitSaving = ref(false);
const confirmationEdits = ref({});
const focusedConfirmingVisit = ref(null);
const editingVisitId = ref(null);
const visitDetailsEdit = ref({ visited_at: '', edevlet_same_day: false, edevlet_notified_at: '', visit_note: '' });
const statusText = value => ({ suitable: 'Uygun', unsuitable: 'Uygun değil', exempt: 'Muaf', done: 'Tamamlandı', pending: 'Onay bekliyor', overdue: 'Onaylama süresi geçti', expired: 'Onaylama süresi geçti', late_confirmed: 'Onaylama süresi geçti', confirmed: 'İşletme onayladı', missing: 'Bilgi girilmedi', critical: '30 gün içinde yenilenecek', soon: '60 gün içinde yenilenecek', ok: 'Güncel' }[value] || value);
const statusClass = value => ({ expired: 'bg-rose-100 text-rose-800 dark:bg-rose-500/15 dark:text-rose-300', overdue: 'bg-rose-100 text-rose-800 dark:bg-rose-500/15 dark:text-rose-300', late_confirmed: 'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300', critical: 'bg-rose-100 text-rose-800 dark:bg-rose-500/15 dark:text-rose-300', soon: 'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300', ok: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300', suitable: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300', unsuitable: 'bg-rose-100 text-rose-800 dark:bg-rose-500/15 dark:text-rose-300', done: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300' }[value] || 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-200');
async function send(url, method, body) {
    const response = await fetch(url, { method, headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' }, body: JSON.stringify(body) });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(data.error || data.message || Object.values(data.errors || {})[0]?.[0] || 'İşlem tamamlanamadı.');
    return data;
}
async function saveEntries() {
    saving.value = true; error.value = ''; notice.value = '';
    try { await send(`/api/tmgd/tesisler/${props.facility.id}/yukumlulukler`, 'PUT', { year: props.selectedYear, entries: entries.value }); notice.value = 'Yükümlülük bilgileri kaydedildi.'; router.reload({ only: ['obligations'] }); }
    catch (e) { error.value = e.message; } finally { saving.value = false; }
}
async function saveFacility() {
    error.value = ''; notice.value = '';
    try { await send(`/api/tmgd/tesisler/${props.facility.id}`, 'PUT', facilityForm.value); notice.value = 'Tesis ve danışman bilgisi güncellendi.'; router.reload({ only: ['facility'] }); }
    catch (e) { error.value = e.message; }
}
async function submitNameChange() {
    nameChangeSaving.value = true; error.value = ''; notice.value = '';
    try {
        await send(`/api/tmgd/tesisler/${props.facility.id}/unvan-talebi`, 'POST', nameChangeForm.value);
        showNameChangeModal.value = false;
        notice.value = 'Unvan değişikliği talebi koordinatör onayına gönderildi.';
        router.reload({ only: ['pendingNameChange'] });
    } catch (e) { error.value = e.message; } finally { nameChangeSaving.value = false; }
}
async function saveEngagement() {
    error.value = ''; notice.value = ''; savingEngagement.value = true;
    try { await send(`/api/tmgd/tesisler/${props.facility.id}/calisma-donemi`, 'PUT', engagement.value); notice.value = engagement.value.ended_at ? 'Çalışma dönemi kapatıldı ve tesis arşive alındı.' : 'Çalışma tarihleri kaydedildi; tesis aktif durumda.'; router.reload(); }
    catch (e) { error.value = e.message; } finally { savingEngagement.value = false; }
}
async function addVisit() {
    visitSaving.value = true; error.value = ''; notice.value = '';
    try { await send(`/api/tmgd/tesisler/${props.facility.id}/ziyaretler`, 'POST', visitForm.value); visitForm.value = { visited_at: '', edevlet_same_day: false, edevlet_notified_at: '', visit_note: '' }; notice.value = 'Ziyaret kaydedildi. İşletme yetkilisi onayı için 15 günlük süre başladı.'; router.reload({ only: ['visits'] }); }
    catch (e) { error.value = e.message; } finally { visitSaving.value = false; }
}
async function saveContact() {
    error.value = ''; notice.value = '';
    try { await send(`/api/tmgd/tesisler/${props.facility.id}/yetkili`, 'PUT', contactForm.value); notice.value = 'Yetkili iletişim bilgileri kaydedildi.'; router.reload({ only: ['facility'] }); }
    catch (e) { error.value = e.message; }
}
async function addTraining() {
    trainingSaving.value = true; error.value = ''; notice.value = '';
    try {
        await send(`/api/tmgd/tesisler/${props.facility.id}/egitimler`, 'POST', trainingForm.value);
        trainingForm.value = { training_type: trainingForm.value.training_type, trained_at: '', note: '' };
        notice.value = 'Eğitim kaydı eklendi. Bu eğitim türü için iki yıllık yenileme süresi kaydedildi.';
        router.reload({ only: ['trainings', 'trainingHistory'] });
    } catch (e) { error.value = e.message; } finally { trainingSaving.value = false; }
}
function beginTrainingEdit(training) {
    editingTrainingId.value = training.id;
    trainingEdit.value = { training_type: training.training_type, trained_at: training.trained_at, note: training.note || '' };
}
async function saveTrainingEdit(training) {
    trainingSaving.value = true; error.value = ''; notice.value = '';
    try {
        const result = await send(`/api/tmgd/tesisler/${props.facility.id}/egitimler/${training.id}`, 'PATCH', trainingEdit.value);
        editingTrainingId.value = null;
        notice.value = result.changed ? 'Eğitim kaydı güncellendi; işlem geçmişine eklendi.' : 'Bilgilerde değişiklik olmadığı için kayıt güncellenmedi.';
        router.reload({ only: ['trainings', 'trainingHistory'] });
    } catch (e) { error.value = e.message; } finally { trainingSaving.value = false; }
}
async function deleteTraining(training) {
    if (!window.confirm(`${training.label} (${dateLabel(training.trained_at)}) kaydı silinsin mi? Silme işlemi geçmişte saklanacaktır.`)) return;
    trainingSaving.value = true; error.value = ''; notice.value = '';
    try {
        await send(`/api/tmgd/tesisler/${props.facility.id}/egitimler/${training.id}`, 'DELETE', {});
        notice.value = 'Eğitim kaydı silindi; silme işlemi geçmişe kaydedildi.';
        router.reload({ only: ['trainings', 'trainingHistory'] });
    } catch (e) { error.value = e.message; } finally { trainingSaving.value = false; }
}
const trainingTypeLabel = value => ({ adr_basic: 'ADR Temel Eğitimi', adr_specialty: 'ADR Uzmanlık Eğitimi', legacy: 'Türü belirtilmemiş eski eğitim kaydı' }[value] || value || '—');
const trainingActionLabel = value => ({ created: 'Eğitim eklendi', updated: 'Eğitim düzenlendi', deleted: 'Eğitim silindi' }[value] || value);
const trainingDateTime = value => value ? new Intl.DateTimeFormat('tr-TR', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value)) : '—';
function historyChanges(history) {
    const fields = [
        ['training_type', 'Eğitim'], ['trained_at', 'Eğitim tarihi'], ['note', 'Not'],
    ];
    return fields.filter(([key]) => history.before?.[key] !== history.after?.[key]).map(([key, label]) => ({
        label,
        before: key === 'training_type' ? trainingTypeLabel(history.before?.[key]) : key === 'trained_at' ? dateLabel(history.before?.[key]) : (history.before?.[key] || '—'),
        after: key === 'training_type' ? trainingTypeLabel(history.after?.[key]) : key === 'trained_at' ? dateLabel(history.after?.[key]) : (history.after?.[key] || '—'),
    }));
}
function visitEdit(visit) {
    if (!confirmationEdits.value[visit.id]) confirmationEdits.value[visit.id] = {
        confirmation_status: visit.confirmation_status === 'overdue' ? 'expired' : visit.confirmation_status === 'late_confirmed' ? 'confirmed' : visit.confirmation_status,
        confirmation_date: visit.confirmation_date || '',
        confirming_contact: visit.confirming_contact || '', confirmation_note: visit.confirmation_note || '',
    };
    return confirmationEdits.value[visit.id];
}
function beginVisitEdit(visit) { editingVisitId.value = visit.id; visitDetailsEdit.value = { visited_at: visit.visited_at, edevlet_same_day: visit.edevlet_notified_at === visit.visited_at, edevlet_notified_at: visit.edevlet_notified_at || '', visit_note: visit.visit_note || '' }; }
function setNotificationChecked(form, checked) {
    form.edevlet_same_day = checked;
    if (checked) form.edevlet_notified_at = form.visited_at || '';
    else if (form.edevlet_notified_at === form.visited_at) form.edevlet_notified_at = '';
}
function setVisitDate(form, date) {
    form.visited_at = date;
    if (form.edevlet_same_day) form.edevlet_notified_at = date;
}
async function saveVisitDetails(visit) {
    error.value = ''; notice.value = '';
    try {
        const result = await send(`/api/tmgd/ziyaretler/${visit.id}`, 'PUT', visitDetailsEdit.value);
        editingVisitId.value = null;
        notice.value = result.approval_required ? 'Geçmiş aya ait ziyaret düzenleme talebi koordinatör onayına gönderildi.' : 'Ziyaret bilgileri güncellendi.';
        router.reload({ only: ['visits', 'visitChangeRequests'] });
    } catch (e) { error.value = e.message; }
}
async function removeVisit(visit) {
    const past = visit.approval_required;
    if (!window.confirm(past ? 'Geçmiş aya ait bu ziyaret için silme talebi koordinatör onayına gönderilsin mi?' : 'Bu ayın ziyaret kaydı silinsin mi?')) return;
    error.value = ''; notice.value = '';
    try {
        const result = await send(`/api/tmgd/ziyaretler/${visit.id}`, 'DELETE', {});
        notice.value = result.approval_required ? 'Geçmiş aya ait ziyaret silme talebi koordinatör onayına gönderildi.' : 'Ziyaret kaydı silindi.';
        router.reload({ only: ['visits', 'visitChangeRequests'] });
    } catch (e) { error.value = e.message; }
}
async function reviewVisitChange(change, decision) {
    error.value = ''; notice.value = '';
    try { await send(`/api/tmgd/ziyaret-degisiklikleri/${change.id}`, 'PATCH', { decision }); notice.value = decision === 'approve' ? 'Ziyaret değişiklik talebi onaylandı.' : 'Ziyaret değişiklik talebi reddedildi.'; router.reload({ only: ['visits', 'visitChangeRequests'] }); }
    catch (e) { error.value = e.message; }
}
function monthHasEdevlet(visit) {
    const month = (visit.visited_at || '').slice(0, 7);
    return props.visits.some(row => row.visited_at?.slice(0, 7) === month && !!row.edevlet_notified_at);
}
async function toggleVisitEdevlet(visit, checked) {
    error.value = ''; notice.value = '';
    try {
        const result = await send(`/api/tmgd/ziyaretler/${visit.id}`, 'PUT', { visited_at: visit.visited_at, visit_note: visit.visit_note || '', edevlet_same_day: checked, edevlet_notified_at: checked ? visit.visited_at : null });
        notice.value = result.approval_required ? 'Geçmiş aya ait e-Devlet bildirim değişikliği koordinatör onayına gönderildi.' : (checked ? 'e-Devlet bildirimi yapıldı olarak kaydedildi.' : 'e-Devlet bildirimi yapılmadı olarak işaretlendi.');
        router.reload({ only: ['visits', 'visitChangeRequests'] });
    } catch (e) { error.value = e.message; }
}
async function saveEdevletDate(visit, date) {
    error.value = ''; notice.value = '';
    try {
        const result = await send(`/api/tmgd/ziyaretler/${visit.id}`, 'PUT', { visited_at: visit.visited_at, visit_note: visit.visit_note || '', edevlet_same_day: false, edevlet_notified_at: date || null });
        notice.value = result.approval_required ? 'Geçmiş aya ait e-Devlet tarihi değişikliği koordinatör onayına gönderildi.' : (date ? 'e-Devlet bildirim tarihi kaydedildi.' : 'e-Devlet bildirim tarihi kaldırıldı.');
        router.reload({ only: ['visits', 'visitChangeRequests'] });
    } catch (e) { error.value = e.message; }
}
const todayInAppTimezone = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Istanbul' }).format(new Date());
function confirmingContactSuggestions(visit) {
    const term = visitEdit(visit).confirming_contact.trim().toLocaleLowerCase('tr-TR');
    if (term.length < 3 || focusedConfirmingVisit.value !== visit.id) return [];
    return (props.confirmingContacts || []).filter(name => name.toLocaleLowerCase('tr-TR').includes(term)).slice(0, 8);
}
async function saveVisit(visit) {
    error.value = ''; notice.value = '';
    try {
        await send(`/api/tmgd/ziyaretler/${visit.id}/onay`, 'PATCH', visitEdit(visit));
        delete confirmationEdits.value[visit.id];
        notice.value = 'Ziyaret onay durumu kaydedildi.';
        router.reload({ only: ['visits'] });
    }
    catch (e) { error.value = e.message; }
}
const dateLabel = value => value ? new Intl.DateTimeFormat('tr-TR', { dateStyle: 'medium' }).format(new Date(`${value}T12:00:00`)) : '—';
const trainingDueDate = value => {
    if (!value) return '—';
    const due = new Date(`${value}T12:00:00`);
    due.setFullYear(due.getFullYear() + 2);
    return dateLabel(due.toISOString().slice(0, 10));
};
</script>

<template>
    <Head :title="facility.name" />
    <div class="space-y-5">
        <div class="flex flex-wrap items-start justify-between gap-3"><div><Link :href="`/tmgd-takip?status=${facility.status === 'archived' ? 'archived' : 'active'}`" class="text-sm font-semibold text-indigo-600 dark:text-indigo-300">← TMGD tesisleri</Link><h1 class="mt-2 text-xl font-extrabold text-slate-900 dark:text-white">{{ facility.name }}</h1><p class="mt-1 text-sm text-slate-500">Danışman: {{ facility.consultant || 'Atanmamış' }} <span v-if="facility.status === 'archived'" class="ml-2 rounded-full bg-slate-200 px-2 py-0.5 text-xs font-semibold text-slate-700 dark:bg-slate-700 dark:text-slate-200">Arşivde</span></p></div><select :value="selectedYear" class="rounded-lg border border-slate-300 bg-white px-3 py-2 dark:border-slate-600 dark:bg-slate-800" @change="router.get(`/tmgd-takip/tesis/${facility.id}`, { year: $event.target.value }, { preserveState: true })"><option v-for="year in years" :key="year" :value="year">{{ year }} raporu</option></select></div>
        <section class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-indigo-200 bg-indigo-50 p-3 dark:border-indigo-500/30 dark:bg-indigo-500/10"><p class="text-xs text-indigo-900 dark:text-indigo-200">Tesis unvanı değişiklikleri koordinatör/yönetici onayıyla uygulanır.</p><button type="button" :disabled="!!pendingNameChange" @click="nameChangeForm = { proposed_name: '', reason: '' }; showNameChangeModal = true" class="rounded-lg border border-indigo-300 px-3 py-2 text-sm font-semibold text-indigo-700 disabled:opacity-50 dark:border-indigo-500/40 dark:text-indigo-300">Unvan değişikliği talep et</button><p v-if="pendingNameChange" class="w-full text-xs text-amber-800 dark:text-amber-300">Onay bekleyen yeni unvan: {{ pendingNameChange.proposed_name }}</p></section>
        <p v-if="notice" class="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800 dark:bg-emerald-500/10 dark:text-emerald-300">{{ notice }}</p><p v-if="error" class="rounded-lg bg-rose-50 p-3 text-sm text-rose-800 dark:bg-rose-500/10 dark:text-rose-300">{{ error }}</p>
        <section v-if="isCoordinator" class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-[#1e293b]"><h2 class="mb-3 font-bold text-slate-900 dark:text-white">Tesis bilgileri ve danışman</h2><div class="grid gap-3 md:grid-cols-2"><label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">Tesis unvanı<input v-model="facilityForm.name" readonly class="mt-1 w-full cursor-not-allowed rounded-lg border px-3 py-2 text-sm font-normal opacity-70 dark:border-slate-600 dark:bg-slate-800"></label><label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">Tesis adresi<input v-model="facilityForm.address" placeholder="Adres bilgisi" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm font-normal dark:border-slate-600 dark:bg-slate-800"></label><label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">Sorumlu danışman<select v-model="facilityForm.consultant_user_id" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm font-normal dark:border-slate-600 dark:bg-slate-800"><option value="">Danışman seçin</option><option v-for="person in consultants" :key="person.id" :value="person.id">{{ person.name }}</option></select></label><label v-if="String(facilityForm.consultant_user_id) !== String(facility.consultant_user_id)" class="block text-xs font-semibold text-slate-600 dark:text-slate-300">Danışman devir gerekçesi<textarea v-model="facilityForm.consultant_change_reason" rows="2" maxlength="500" placeholder="Değişiklik nedeni" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm font-normal dark:border-slate-600 dark:bg-slate-800" /></label><div class="flex items-end"><button class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold dark:border-slate-600" @click="saveFacility">Tesis bilgilerini kaydet</button></div></div></section>
        <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-[#1e293b]"><h2 class="font-bold text-slate-900 dark:text-white">İşletme yetkilisi</h2><p class="mt-1 text-xs text-slate-500">Birincil yetkili bilgileri ve isteğe bağlı ek yetkililer.</p><div class="mt-3 grid gap-3 sm:grid-cols-2"><label class="text-xs font-semibold">Yetkili adı<input v-model="contactForm.contact_name" maxlength="255" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm font-normal dark:border-slate-600 dark:bg-slate-800"></label><label class="text-xs font-semibold">Telefon<input v-model="contactForm.contact_phone" maxlength="40" type="tel" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm font-normal dark:border-slate-600 dark:bg-slate-800"></label><label class="text-xs font-semibold">E-posta<input v-model="contactForm.contact_email" maxlength="255" type="email" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm font-normal dark:border-slate-600 dark:bg-slate-800"></label><label class="text-xs font-semibold">Not<input v-model="contactForm.contact_note" maxlength="500" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm font-normal dark:border-slate-600 dark:bg-slate-800"></label></div><template v-if="showAdditionalContacts"><div v-for="(contact, index) in contactForm.additional_contacts" :key="index" class="mt-4 rounded-lg border border-slate-200 p-3 dark:border-slate-600"><div class="mb-2 flex items-center justify-between"><h3 class="text-sm font-semibold dark:text-white">Ek yetkili {{ index + 1 }}</h3><button type="button" class="text-xs font-semibold text-rose-600" @click="removeAdditionalContact(index)">Kaldır</button></div><div class="grid gap-3 sm:grid-cols-2"><label class="text-xs font-semibold">Yetkili adı<input v-model="contact.name" maxlength="255" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm font-normal dark:border-slate-600 dark:bg-slate-800"></label><label class="text-xs font-semibold">Telefon<input v-model="contact.phone" maxlength="40" type="tel" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm font-normal dark:border-slate-600 dark:bg-slate-800"></label><label class="text-xs font-semibold">E-posta<input v-model="contact.email" maxlength="255" type="email" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm font-normal dark:border-slate-600 dark:bg-slate-800"></label><label class="text-xs font-semibold">Not<input v-model="contact.note" maxlength="500" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm font-normal dark:border-slate-600 dark:bg-slate-800"></label></div></div></template><div class="mt-3 flex flex-wrap gap-2"><button type="button" class="rounded-lg border border-indigo-300 px-3 py-2 text-sm font-semibold text-indigo-700 dark:border-indigo-500/50 dark:text-indigo-300" :disabled="contactForm.additional_contacts.length >= 20" @click="addAdditionalContact">{{ showAdditionalContacts ? '+ Bir yetkili daha ekle' : '+ Ek yetkili ekle' }}<span v-if="contactForm.additional_contacts.length && !showAdditionalContacts"> ({{ contactForm.additional_contacts.length }})</span></button><button class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold dark:border-slate-600" @click="saveContact">Yetkili bilgilerini kaydet</button></div></section>
        <section v-if="isCoordinator" class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-[#1e293b]"><h2 class="font-bold text-slate-900 dark:text-white">Sözleşme ve çalışma dönemi</h2><p class="mt-1 text-xs text-slate-500">Çalışma bitiş tarihi girildiğinde tesis otomatik olarak arşive alınır. Başlangıç yılı, faaliyet raporu için açılabilecek ilk yılı belirler.</p><div class="mt-3 grid gap-3 sm:grid-cols-3"><label class="text-xs font-semibold">Sözleşme tarihi<input v-model="engagement.contract_date" type="date" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm font-normal dark:border-slate-600 dark:bg-slate-800"></label><label class="text-xs font-semibold">Çalışmaya başlama tarihi<input v-model="engagement.started_at" type="date" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm font-normal dark:border-slate-600 dark:bg-slate-800"></label><label class="text-xs font-semibold">Çalışma bitiş tarihi<input v-model="engagement.ended_at" type="date" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm font-normal dark:border-slate-600 dark:bg-slate-800"></label></div><button class="mt-3 rounded-lg bg-slate-800 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50 dark:bg-slate-700" :disabled="savingEngagement" @click="saveEngagement">{{ savingEngagement ? 'Kaydediliyor…' : 'Çalışma dönemini kaydet' }}</button></section>
        <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-[#1e293b]"><div class="mb-4"><h2 class="font-bold text-slate-900 dark:text-white">Yükümlülük kontrolü</h2><p class="text-xs text-slate-500">Tarih alanlarında son geçerlilik veya kayıt tarihini girin. Faaliyet raporu son günü 30 Nisan’dır; eğitimler aşağıdaki ayrı listeden izlenir.</p></div>
            <div class="space-y-3"><article v-for="item in obligations" :key="item.key" class="rounded-lg border border-slate-200 p-3 dark:border-slate-700"><div class="flex flex-wrap items-start justify-between gap-2"><div class="min-w-0 flex-1"><h3 class="text-sm font-semibold text-slate-900 dark:text-white">{{ item.label }}</h3><p class="mt-1 text-xs text-slate-500">{{ item.type === 'training' ? 'Son eğitim tarihi · 2 yıl sonra yenilenir' : item.type === 'annual' ? `${selectedYear} faaliyet raporu · son tarih 30 Nisan` : item.type === 'date' ? 'Geçerlilik bitiş tarihi' : 'Durum' }} <span v-if="item.due_date">· {{ dateLabel(item.due_date) }}</span></p></div><div class="flex flex-wrap gap-1.5"><span v-if="item.state === 'suitable' || item.state === 'unsuitable' || item.state === 'exempt'" :class="['rounded-full px-2 py-1 text-[11px] font-semibold', statusClass(item.state)]">{{ statusText(item.state) }}</span><span :class="['rounded-full px-2 py-1 text-[11px] font-semibold', statusClass(item.status)]">{{ statusText(item.status) }}</span></div></div>
                <div class="mt-3 grid gap-2 sm:grid-cols-[minmax(150px,220px)_minmax(180px,1fr)]"><template v-if="item.type === 'suitability'"><select v-model="entries[item.key].state" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800"><option value="">Seçin</option><option value="suitable">Uygun</option><option value="unsuitable">Uygun değil</option><option v-if="item.key === 'security_plan'" value="exempt">Muaf</option></select><label v-if="item.key === 'tmdr'" class="text-[11px] text-slate-500">Rapor tarihi<input v-model="entries[item.key].record_date" type="date" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800"></label></template><template v-else-if="item.type === 'annual'"><select v-model="entries[item.key].state" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800"><option value="">Durum belirtilmemiş</option><option value="pending">Tamamlanmadı</option><option value="done">Tamamlandı ve onaylandı</option></select><label class="text-[11px] text-slate-500">e-Devlet bildirim tarihi<input v-model="entries[item.key].record_date" type="date" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800"></label><label class="text-[11px] text-slate-500">Onay tarihi<input v-model="entries[item.key].approved_at" type="date" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800"></label></template><template v-else><select v-model="entries[item.key].state" aria-label="Yükümlülük durumu" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800"><option value="">Durum belirtilmemiş</option><option value="suitable">Uygun</option><option value="unsuitable">Uygun değil</option></select><label v-if="item.type === 'date' || item.type === 'training'" class="text-[11px] text-slate-500">{{ item.type === 'training' ? 'Son eğitim tarihi' : 'Geçerlilik bitiş tarihi' }}<input v-model="entries[item.key].record_date" type="date" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800"></label></template><input v-model="entries[item.key].note" type="text" maxlength="500" placeholder="Not (isteğe bağlı)" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800"></div>
            </article></div><div class="mt-4 flex justify-end"><button class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50" :disabled="saving" @click="saveEntries">{{ saving ? 'Kaydediliyor…' : 'Kontrolleri kaydet' }}</button></div>
        </section>
        <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-[#1e293b]"><div><h2 class="font-bold text-slate-900 dark:text-white">Eğitim kayıtları</h2><p class="mt-1 text-xs text-slate-500">ADR Temel ve ADR Uzmanlık eğitimlerini sınırsız sayıda ekleyin. Her kayıt için yenileme tarihi, verildiği tarihten iki yıl sonrası olarak izlenir.</p></div>
            <form class="mt-4 grid gap-2 sm:grid-cols-[1.2fr_180px_1fr_auto]" @submit.prevent="addTraining"><select v-model="trainingForm.training_type" required class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800"><option value="adr_basic">ADR Temel Eğitimi</option><option value="adr_specialty">ADR Uzmanlık Eğitimi</option></select><input v-model="trainingForm.trained_at" required type="date" :max="new Date().toISOString().slice(0,10)" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800"><input v-model="trainingForm.note" maxlength="1000" placeholder="Not (isteğe bağlı)" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800"><button :disabled="trainingSaving" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50">{{ trainingSaving ? 'Kaydediliyor…' : 'Eğitim ekle' }}</button></form>
            <div v-if="trainings?.length" class="mt-4 overflow-x-auto"><table class="w-full min-w-[760px] text-left text-sm"><thead class="text-xs uppercase text-slate-500"><tr><th class="py-2 pr-3">Eğitim</th><th class="py-2 pr-3">Verildiği tarih</th><th class="py-2 pr-3">Yenileme tarihi</th><th class="py-2 pr-3">Durum</th><th class="py-2 pr-3">Not</th><th class="py-2">İşlemler</th></tr></thead><tbody class="divide-y divide-slate-100 dark:divide-slate-700"><tr v-for="training in trainings" :key="training.id"><template v-if="editingTrainingId === training.id"><td class="min-w-48 py-2 pr-3"><select v-model="trainingEdit.training_type" class="w-full rounded-lg border px-2 py-1.5 dark:border-slate-600 dark:bg-slate-800"><option value="adr_basic">ADR Temel Eğitimi</option><option value="adr_specialty">ADR Uzmanlık Eğitimi</option></select></td><td class="py-2 pr-3"><input v-model="trainingEdit.trained_at" required type="date" :max="new Date().toISOString().slice(0,10)" class="rounded-lg border px-2 py-1.5 dark:border-slate-600 dark:bg-slate-800"></td><td class="py-2 pr-3">{{ trainingDueDate(trainingEdit.trained_at) }}</td><td class="py-2 pr-3">Güncelleme sonrası hesaplanır</td><td class="py-2 pr-3"><input v-model="trainingEdit.note" maxlength="1000" class="w-40 rounded-lg border px-2 py-1.5 dark:border-slate-600 dark:bg-slate-800" placeholder="Not"></td><td class="space-x-1 py-2"><button :disabled="trainingSaving" class="rounded bg-indigo-600 px-2 py-1 text-xs font-semibold text-white" @click="saveTrainingEdit(training)">Kaydet</button><button class="rounded border px-2 py-1 text-xs" @click="editingTrainingId = null">Vazgeç</button></td></template><template v-else><td class="py-2 pr-3 font-semibold dark:text-white">{{ training.label }}</td><td class="py-2 pr-3">{{ dateLabel(training.trained_at) }}</td><td class="py-2 pr-3">{{ dateLabel(training.due_date) }}</td><td class="py-2 pr-3"><span :class="['rounded-full px-2 py-1 text-xs font-semibold', statusClass(training.status)]">{{ statusText(training.status) }}</span></td><td class="py-2 pr-3 text-slate-500">{{ training.note || '—' }}<span v-if="training.created_by" class="block text-[11px]">Kaydeden: {{ training.created_by }}</span></td><td class="py-2"><template v-if="training.training_type !== 'legacy'"><div class="flex gap-1"><button class="rounded border border-slate-300 px-2 py-1 text-xs font-semibold dark:border-slate-600" @click="beginTrainingEdit(training)">Düzenle</button><button :disabled="trainingSaving" class="rounded border border-rose-300 px-2 py-1 text-xs font-semibold text-rose-700 dark:border-rose-700 dark:text-rose-300" @click="deleteTraining(training)">Sil</button></div></template><span v-else class="text-xs text-slate-400" title="Eski kayıtta eğitim türü bilinmediği için işlem yapılamaz.">Eski kayıt</span></td></template></tr></tbody></table></div><p v-else class="mt-4 text-sm text-slate-500">Henüz eğitim kaydı yok.</p>
            <details class="mt-4 rounded-lg border border-slate-200 dark:border-slate-700"><summary class="cursor-pointer px-3 py-2 text-sm font-semibold dark:text-slate-200">İşlem geçmişi ({{ trainingHistory?.length || 0 }})</summary><div v-if="trainingHistory?.length" class="divide-y divide-slate-100 px-3 dark:divide-slate-700"><article v-for="history in trainingHistory" :key="history.id" class="py-3"><div class="flex flex-wrap justify-between gap-2"><p class="text-sm font-semibold dark:text-white">{{ trainingActionLabel(history.action) }} <span class="font-normal text-slate-500">· {{ history.actor || 'Kullanıcı hesabı kapalı' }}</span></p><time class="text-xs text-slate-500">{{ trainingDateTime(history.created_at) }}</time></div><div v-if="historyChanges(history).length" class="mt-1 space-y-1 text-xs text-slate-600 dark:text-slate-300"><p v-for="change in historyChanges(history)" :key="change.label"><span class="font-semibold">{{ change.label }}:</span> <template v-if="history.action === 'created'">{{ change.after }}</template><template v-else-if="history.action === 'deleted'">{{ change.before }} · silindi</template><template v-else>{{ change.before }} → {{ change.after }}</template></p></div></article></div><p v-else class="px-3 pb-3 text-xs text-slate-500">Henüz eğitim işlemi kaydedilmemiş.</p></details>
        </section>
        <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-[#1e293b]"><h2 class="font-bold text-slate-900 dark:text-white">Gerçekleşen ziyaretler</h2><p class="mt-1 text-xs text-slate-500">Ziyaret tarihini ve e-Devlet bildirim tarihini ayrı kaydedin. İşletme yetkilisi onayı için ziyaret tarihinden itibaren 15 gün süre tanınır; ziyaret ayına ait e-Devlet bildirimi girilmediyse uyarı gösterilir.</p><form class="mt-4 grid gap-2 sm:grid-cols-2" @submit.prevent="addVisit"><label class="text-xs font-semibold">Ziyaret tarihi<input v-model="visitForm.visited_at" required type="date" :max="todayInAppTimezone()" @change="setVisitDate(visitForm, $event.target.value)" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800"></label><label class="flex items-center gap-2 rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-600"><input v-model="visitForm.edevlet_same_day" type="checkbox" class="h-4 w-4 rounded" @change="setNotificationChecked(visitForm, $event.target.checked)"> e-Devlet bildirimi ziyaret tarihinde yapıldı</label><label v-if="!visitForm.edevlet_same_day" class="text-xs font-semibold">e-Devlet bildirim tarihi<input v-model="visitForm.edevlet_notified_at" type="date" :min="visitForm.visited_at" :max="todayInAppTimezone()" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800"></label><input v-model="visitForm.visit_note" maxlength="1000" placeholder="Ziyaret notu (isteğe bağlı)" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800"><button class="rounded-lg bg-indigo-600 px-4 py-2 font-semibold text-white">Ziyareti ekle</button></form>
            <div v-if="isCoordinator && visitChangeRequests?.length" class="mt-4 rounded-lg border border-amber-300 bg-amber-50 p-3 dark:border-amber-700 dark:bg-amber-500/10"><h3 class="text-sm font-bold text-amber-900 dark:text-amber-200">Geçmiş aya ait ziyaret değişiklikleri</h3><article v-for="change in visitChangeRequests" :key="change.id" class="mt-2 flex flex-wrap items-center justify-between gap-2 border-t border-amber-200 pt-2 text-sm dark:border-amber-700"><p>{{ change.requester || 'Kullanıcı' }} · {{ change.action === 'delete' ? 'ziyaret silme talebi' : `ziyaret düzenleme talebi (${dateLabel(change.payload?.visited_at)})` }}</p><div class="flex gap-2"><button class="rounded bg-emerald-700 px-3 py-1.5 text-xs font-semibold text-white" @click="reviewVisitChange(change, 'approve')">Onayla</button><button class="rounded border border-rose-300 px-3 py-1.5 text-xs font-semibold text-rose-700" @click="reviewVisitChange(change, 'reject')">Reddet</button></div></article></div>
            <div v-if="visits.length" class="mt-4 space-y-3"><article v-for="visit in visits" :key="visit.id" class="rounded-lg border border-slate-200 p-3 dark:border-slate-700"><div class="flex flex-wrap justify-between gap-2"><div><p class="text-sm font-semibold dark:text-white">{{ dateLabel(visit.visited_at) }} <span class="font-normal text-slate-500">· {{ visit.advisor || 'Danışman' }}</span></p><p class="mt-1 text-xs text-slate-500">İşletme onay son günü: {{ dateLabel(visit.confirmation_due) }} <span v-if="visit.visit_note">· {{ visit.visit_note }}</span></p><p v-if="!monthHasEdevlet(visit)" class="mt-1 text-xs font-semibold text-amber-700 dark:text-amber-300">{{ visit.edevlet_due < todayInAppTimezone() ? '15 günlük süre geçti: e-Devlet bildirimi yapılmamıştır.' : 'Bu ay için e-Devlet bildirimi yapılmamıştır.' }}</p><p v-else class="mt-1 text-xs text-emerald-700 dark:text-emerald-300">Bu ay e-Devlet bildirimi: {{ dateLabel(visit.edevlet_notified_at || visits.find(row => row.visited_at?.slice(0,7) === visit.visited_at?.slice(0,7) && row.edevlet_notified_at)?.edevlet_notified_at) }}</p></div><span v-if="!['expired', 'overdue', 'late_confirmed'].includes(visit.confirmation_status)" :class="['h-fit rounded-full px-2 py-1 text-[11px] font-semibold', statusClass(visit.confirmation_status)]">{{ statusText(visit.confirmation_status) }}</span><label class="flex items-center gap-1.5 text-xs font-semibold"><input :checked="visit.edevlet_notified_at === visit.visited_at" type="checkbox" class="h-4 w-4 rounded" @change="toggleVisitEdevlet(visit, $event.target.checked)"> e-Devlet bildirimi ziyaret tarihinde yapıldı</label><label v-if="visit.edevlet_notified_at !== visit.visited_at" class="flex items-center gap-1 text-xs">Bildirim tarihi<input :value="visit.edevlet_notified_at || ''" type="date" :min="visit.visited_at" :max="todayInAppTimezone()" class="rounded border px-1 py-0.5 text-xs dark:border-slate-600 dark:bg-slate-800" @change="saveEdevletDate(visit, $event.target.value)"></label></div>
                <div v-if="editingVisitId === visit.id" class="mt-3 grid gap-2 sm:grid-cols-3"><label class="text-xs font-semibold">Ziyaret tarihi<input v-model="visitDetailsEdit.visited_at" required type="date" :max="todayInAppTimezone()" @change="setVisitDate(visitDetailsEdit, $event.target.value)" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm font-normal dark:border-slate-600 dark:bg-slate-800"></label><label class="flex items-center gap-2 rounded-lg border px-3 py-2 text-sm dark:border-slate-600"><input v-model="visitDetailsEdit.edevlet_same_day" type="checkbox" class="h-4 w-4 rounded" @change="setNotificationChecked(visitDetailsEdit, $event.target.checked)"> e-Devlet bildirimi ziyaret tarihinde yapıldı</label><label v-if="!visitDetailsEdit.edevlet_same_day" class="text-xs font-semibold">e-Devlet bildirim tarihi<input v-model="visitDetailsEdit.edevlet_notified_at" type="date" :min="visitDetailsEdit.visited_at" :max="todayInAppTimezone()" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm font-normal dark:border-slate-600 dark:bg-slate-800"></label><input v-model="visitDetailsEdit.visit_note" maxlength="1000" placeholder="Ziyaret notu" class="rounded-lg border px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800"><button class="rounded-lg bg-indigo-600 px-3 py-2 text-sm font-semibold text-white" @click="saveVisitDetails(visit)">{{ visit.approval_required ? 'Onay talebi gönder' : 'Değişiklikleri kaydet' }}</button><button class="rounded-lg border px-3 py-2 text-sm" @click="editingVisitId = null">Vazgeç</button></div>
                <div v-else class="mt-3 flex flex-wrap gap-2"><button class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold dark:border-slate-600" @click="beginVisitEdit(visit)">{{ visit.approval_required ? 'Düzenleme talebi' : 'Düzenle' }}</button><button class="rounded-lg border border-rose-300 px-3 py-2 text-sm font-semibold text-rose-700 dark:border-rose-700 dark:text-rose-300" @click="removeVisit(visit)">{{ visit.approval_required ? 'Silme talebi' : 'Sil' }}</button></div>
                <div class="mt-3 grid gap-2 sm:grid-cols-3">
                    <label class="text-xs font-semibold">İşletme onay durumu
                        <select v-model="visitEdit(visit).confirmation_status" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800">
                            <option value="pending">Onay bekliyor</option>
                            <option value="confirmed">İşletme onayladı</option>
                            <option value="expired">Onaylama süresi geçti</option>
                            <option value="not_confirmed">Onay alınamadı / itiraz</option>
                        </select>
                    </label>
                    <template v-if="visitEdit(visit).confirmation_status === 'confirmed'">
                        <div class="relative">
                            <label class="text-xs font-semibold">Onay veren yetkili
                                <input v-model="visitEdit(visit).confirming_contact" autocomplete="off" placeholder="Yetkili adı" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800" @focus="focusedConfirmingVisit = visit.id" @blur="focusedConfirmingVisit = null" @keydown.esc="focusedConfirmingVisit = null">
                            </label>
                            <ul v-if="confirmingContactSuggestions(visit).length" class="absolute z-20 mt-1 max-h-48 w-full overflow-auto rounded-lg border border-slate-300 bg-white py-1 shadow-lg dark:border-slate-600 dark:bg-slate-800">
                                <li v-for="contact in confirmingContactSuggestions(visit)" :key="contact"><button type="button" class="w-full px-3 py-2 text-left text-sm hover:bg-slate-100 dark:hover:bg-slate-700" @mousedown.prevent="visitEdit(visit).confirming_contact = contact; focusedConfirmingVisit = null">{{ contact }}</button></li>
                            </ul>
                        </div>
                        <label class="text-xs font-semibold">İşletme onay tarihi
                            <input v-model="visitEdit(visit).confirmation_date" type="date" required :min="visit.visited_at" :max="todayInAppTimezone()" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800">
                        </label>
                    </template>
                    <input v-if="visitEdit(visit).confirmation_status === 'not_confirmed' || visitEdit(visit).confirmation_status === 'expired'" v-model="visitEdit(visit).confirmation_note" placeholder="Açıklama" class="rounded-lg border px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800">
                    <button type="button" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold dark:border-slate-600" @click="saveVisit(visit)">Onay durumunu kaydet</button>
                </div>
                <p v-if="visit.confirmation_date" class="mt-2 text-xs text-emerald-700 dark:text-emerald-300">{{ dateLabel(visit.confirmation_date) }} tarihinde {{ visit.confirming_contact }} tarafından onaylandı.</p><p v-if="visit.confirmation_note" class="mt-2 text-xs text-slate-500">Açıklama: {{ visit.confirmation_note }}</p></article></div><p v-else class="mt-4 text-sm text-slate-500">Henüz ziyaret kaydı yok.</p>
        </section>
        <div v-if="showNameChangeModal" class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/60 p-4" @click.self="showNameChangeModal = false"><section class="w-full max-w-lg space-y-4 rounded-xl bg-white p-5 shadow-xl dark:bg-slate-800"><h2 class="text-lg font-bold dark:text-white">Tesis unvanı değişikliği talebi</h2><p class="text-xs text-slate-500">Mevcut unvan: {{ facility.name }}. Koordinatör/yönetici onayından sonra güncellenir.</p><label class="block text-sm">Önerilen yeni unvan<input v-model="nameChangeForm.proposed_name" maxlength="255" class="mt-1 w-full rounded-lg border p-2 dark:border-slate-600 dark:bg-slate-900"></label><label class="block text-sm">Açıklama (isteğe bağlı)<textarea v-model="nameChangeForm.reason" rows="3" maxlength="1000" class="mt-1 w-full rounded-lg border p-2 dark:border-slate-600 dark:bg-slate-900" /></label><div class="flex justify-end gap-2"><button class="rounded-lg px-3 py-2" @click="showNameChangeModal = false">Vazgeç</button><button :disabled="nameChangeSaving || !nameChangeForm.proposed_name.trim()" class="rounded-lg bg-indigo-600 px-4 py-2 font-semibold text-white disabled:opacity-50" @click="submitNameChange">{{ nameChangeSaving ? 'Gönderiliyor…' : 'Onaya gönder' }}</button></div></section></div>
    </div>
</template>
