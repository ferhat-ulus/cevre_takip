<script setup>
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import PlatformLayout from '@/layouts/PlatformLayout.vue';

defineOptions({ layout: PlatformLayout });
const props = defineProps({ definitions: { type: Array, default: () => [] }, isAdmin: Boolean });
const search = ref('');
const editing = ref(false);
const saving = ref(false);
const saveError = ref('');
const draft = ref([]);
function startEditing() {
    draft.value = props.definitions.map(item => ({ ...item }));
    saveError.value = '';
    editing.value = true;
}
async function saveDefinitions() {
    saving.value = true;
    saveError.value = '';
    try {
        const response = await fetch('/api/teklif-takip/tanimlar', {
            method: 'PUT',
            headers: {
                'Content-Type': 'application/json', 'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
            },
            body: JSON.stringify({ definitions: draft.value }),
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data.message || data.error || Object.values(data.errors || {})[0]?.[0] || 'Tanımlar kaydedilemedi.');
        editing.value = false;
        router.reload({ only: ['definitions'] });
    } catch (error) {
        saveError.value = error.message;
    } finally {
        saving.value = false;
    }
}
const visibleDefinitions = computed(() => {
    const query = search.value.trim().toLocaleLowerCase('tr-TR');
    const rows = editing.value ? draft.value : props.definitions;
    if (!query) return rows;
    return rows.filter(item => [item.tag, item.expansion, item.note]
        .some(value => String(value || '').toLocaleLowerCase('tr-TR').includes(query)));
});
</script>

<template>
    <Head title="Teklif etiket tanımları" />
    <div class="space-y-5">
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-[#1e293b]">
            <p class="text-xs font-bold uppercase tracking-widest text-brand-700 dark:text-brand-400">Teklif Takip</p>
            <h1 class="mt-1 text-2xl font-extrabold text-slate-900 dark:text-white">Teklif etiket tanımları</h1>
            <p class="mt-2 max-w-3xl text-sm text-slate-500 dark:text-slate-400">Teklif kayıtlarında kullanılan konu etiketlerinin açılımını ve kısa açıklamasını burada görebilirsiniz.</p>
            <div class="mt-4 flex flex-wrap items-end gap-3">
                <label class="block w-full max-w-lg text-xs font-semibold text-slate-600 dark:text-slate-300">Etiket veya açıklama ara
                <input v-model="search" type="search" placeholder="Örn. ÇED, su, rapor…" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm font-normal dark:border-slate-600 dark:bg-slate-900 dark:text-white">
                </label>
                <template v-if="isAdmin">
                    <button v-if="!editing" type="button" @click="startEditing" class="rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700">Tanımları düzenle</button>
                    <template v-else>
                        <button type="button" :disabled="saving" @click="saveDefinitions" class="rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white disabled:opacity-50">{{ saving ? 'Kaydediliyor…' : 'Değişiklikleri kaydet' }}</button>
                        <button type="button" :disabled="saving" @click="editing = false; saveError = ''" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold dark:border-slate-600">Vazgeç</button>
                    </template>
                </template>
            </div>
            <p v-if="saveError" role="alert" class="mt-3 text-sm text-rose-600 dark:text-rose-300">{{ saveError }}</p>
        </section>

        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-[#1e293b]">
            <div class="hidden grid-cols-[minmax(9rem,0.8fr)_minmax(13rem,1.2fr)_minmax(16rem,2fr)] gap-3 border-b border-slate-200 bg-slate-50 px-4 py-3 text-[11px] font-bold uppercase tracking-wide text-slate-500 dark:border-slate-700 dark:bg-slate-800/70 dark:text-slate-400 md:grid">
                <span>Teklif etiketi</span><span>Açılımı / adı</span><span>Açıklama</span>
            </div>
            <div v-for="item in visibleDefinitions" :key="item.tag" class="grid grid-cols-1 gap-1 border-b border-slate-100 px-4 py-3 text-sm last:border-0 dark:border-slate-700/70 md:grid-cols-[minmax(9rem,0.8fr)_minmax(13rem,1.2fr)_minmax(16rem,2fr)] md:gap-3">
                <span class="font-bold text-slate-800 dark:text-slate-100">{{ item.tag }}</span>
                <input v-if="editing" v-model="item.expansion" maxlength="255" class="w-full rounded-md border border-slate-300 bg-white px-2 py-1.5 text-sm dark:border-slate-600 dark:bg-slate-900 dark:text-white" aria-label="Etiket açılımı">
                <span v-else :class="item.expansion === 'Açılımı netleştirilecek' ? 'font-semibold text-amber-700 dark:text-amber-300' : 'font-medium text-slate-700 dark:text-slate-200'">{{ item.expansion }}</span>
                <textarea v-if="editing" v-model="item.note" rows="2" maxlength="1000" class="w-full rounded-md border border-slate-300 bg-white px-2 py-1.5 text-xs dark:border-slate-600 dark:bg-slate-900 dark:text-white" aria-label="Etiket açıklaması" />
                <span v-else class="text-xs leading-5 text-slate-500 dark:text-slate-400">{{ item.note }}</span>
            </div>
            <p v-if="!visibleDefinitions.length" class="p-8 text-center text-sm text-slate-500">Aramayla eşleşen bir tanım bulunamadı.</p>
            <p class="border-t border-slate-100 px-4 py-2 text-[11px] text-slate-500 dark:border-slate-700">{{ visibleDefinitions.length }} / {{ definitions.length }} etiket gösteriliyor.</p>
        </section>
    </div>
</template>
