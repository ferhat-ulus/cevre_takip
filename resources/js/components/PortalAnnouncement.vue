<script setup>
import { useForm } from '@inertiajs/vue3';

const props = defineProps({ announcement: { type: Object, required: true } });
const form = useForm({});

function acknowledge() {
    form.post(`/duyurular/${props.announcement.key}/okudum`, { preserveScroll: true });
}

function formatPublishedDate(value) {
    if (!value) return '';
    const [year, month, day] = value.split('-').map(Number);
    return new Intl.DateTimeFormat('tr-TR', { day: 'numeric', month: 'long', year: 'numeric' })
        .format(new Date(year, month - 1, day));
}

function formatAcknowledgedDate(value) {
    if (!value) return '';
    const date = new Date(value.includes('T') ? value : value.replace(' ', 'T'));
    if (Number.isNaN(date.getTime())) return '';
    return new Intl.DateTimeFormat('tr-TR', {
        day: 'numeric', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit',
    }).format(date);
}
</script>

<template>
    <details class="announcement-card rounded-lg border border-amber-300 bg-amber-50 text-sm text-amber-950 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100">
        <summary class="announcement-summary flex cursor-pointer items-center gap-2 px-3 py-2 text-[13px] font-bold">
            <span class="announcement-chevron shrink-0 text-[10px]" aria-hidden="true">▶</span>
            <span class="flex min-w-0 flex-1 flex-wrap items-center justify-between gap-x-3 gap-y-0.5">
                <span class="min-w-0">{{ announcement.title }}</span>
                <span class="flex flex-wrap items-center gap-x-2 text-[11px] font-medium">
                    <span v-if="announcement.publishedAt">{{ formatPublishedDate(announcement.publishedAt) }}</span>
                    <span>{{ announcement.acknowledgedAt ? `✓ ${formatAcknowledgedDate(announcement.acknowledgedAt)} tarihinde onaylandı` : 'Yeni' }}</span>
                </span>
            </span>
        </summary>
        <div class="space-y-2 px-3 pb-3">
        <p v-for="(paragraph, index) in announcement.paragraphs" :key="paragraph"
           :class="announcement.emphasisParagraphs?.includes(index) ? 'text-lg font-extrabold leading-relaxed' : ''">{{ paragraph }}</p>
        <button v-if="!announcement.acknowledgedAt" type="button" :disabled="form.processing" @click="acknowledge"
                class="rounded-lg bg-amber-900 px-3 py-1.5 font-semibold text-white disabled:opacity-60">
            ✓ Okudum, anladım
        </button>
        <details v-if="announcement.readers">
            <summary class="cursor-pointer font-semibold">{{ announcement.readers.length }} kullanıcı onayladı</summary>
            <ul class="mt-1 list-inside list-disc">
                <li v-for="reader in announcement.readers" :key="reader.username">
                    {{ reader.name }} · {{ reader.username }} · {{ formatAcknowledgedDate(reader.acknowledged_at) }}
                </li>
            </ul>
        </details>
        </div>
    </details>
</template>

<style scoped>
.announcement-summary {
    list-style: none;
}

.announcement-summary::-webkit-details-marker {
    display: none;
}

.announcement-chevron {
    transition: transform 150ms ease;
}

.announcement-card[open] > .announcement-summary .announcement-chevron {
    transform: rotate(90deg);
}
</style>
