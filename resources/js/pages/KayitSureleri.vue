<script setup>
import { Head } from '@inertiajs/vue3';
import PlatformLayout from '@/layouts/PlatformLayout.vue';
defineOptions({ layout: PlatformLayout });
defineProps({ rows: { type: Array, default: () => [] } });
const formatDate = value => value ? new Intl.DateTimeFormat('tr-TR', { dateStyle: 'short', timeStyle: 'medium', timeZone: 'Europe/Istanbul' }).format(new Date(value)) : '—';
</script>

<template>
    <Head title="Kayıt Süreleri" />
    <section class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-800">
        <h1 class="text-lg font-bold text-slate-900 dark:text-white">Kayıt süreleri</h1>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">3 saniyeyi aşan son 200 işlem. Kayıt içerikleri tutulmaz.</p>
        <p v-if="!rows.length" class="mt-4 text-sm text-slate-500">Henüz yavaş kayıt işlemi yok.</p>
        <div v-else class="mt-4 overflow-x-auto">
            <table class="w-full text-left text-sm text-slate-700 dark:text-slate-200">
                <thead><tr class="border-b dark:border-slate-600"><th class="p-2">Tarih</th><th class="p-2">İşlem</th><th class="p-2">Adres</th><th class="p-2">Süre</th></tr></thead>
                <tbody><tr v-for="(row, index) in rows" :key="index" class="border-b dark:border-slate-700"><td class="whitespace-nowrap p-2">{{ formatDate(row.time) }}</td><td class="p-2">{{ row.method }}</td><td class="break-all p-2">{{ row.route }}</td><td class="whitespace-nowrap p-2">{{ (row.duration_ms / 1000).toFixed(1) }} sn</td></tr></tbody>
            </table>
        </div>
    </section>
</template>
