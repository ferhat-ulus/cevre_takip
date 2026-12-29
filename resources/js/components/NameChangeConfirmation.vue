<script setup>
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';

defineProps({
    pending: { type: Object, default: null },
    busy: Boolean,
    error: { type: String, default: '' },
});
const emit = defineEmits(['cancel', 'confirm']);
</script>

<template>
    <Dialog :open="!!pending" @update:open="open => { if (!open && !busy) emit('cancel') }">
        <DialogContent class="border-slate-200 bg-white text-slate-800 dark:border-slate-700 dark:bg-[#1e293b] dark:text-slate-100" :show-close-button="!busy">
            <DialogHeader>
                <DialogTitle>{{ pending?.decision === 'approve' ? 'Unvan değişikliğini onayla' : 'Unvan değişikliğini reddet' }}</DialogTitle>
                <DialogDescription class="text-slate-500 dark:text-slate-400">
                    {{ pending?.decision === 'approve' ? 'Onaylandığında tesisin unvanı güncellenecek.' : 'Talep reddedilecek ve mevcut unvan korunacak.' }}
                </DialogDescription>
            </DialogHeader>
            <div v-if="pending" class="space-y-3 rounded-lg border border-slate-200 p-3 text-sm dark:border-slate-600">
                <div><p class="text-xs text-slate-500 dark:text-slate-400">Mevcut unvan</p><p class="break-words font-medium">{{ pending.change.current_name }}</p></div>
                <div><p class="text-xs text-slate-500 dark:text-slate-400">Önerilen unvan</p><p class="break-words font-semibold">{{ pending.change.proposed_name }}</p></div>
                <p v-if="pending.change.requester" class="text-xs text-slate-500 dark:text-slate-400">Talep eden · {{ pending.change.requester }}</p>
                <p v-if="pending.change.reason" class="break-words text-xs text-slate-500 dark:text-slate-400">Gerekçe · {{ pending.change.reason }}</p>
            </div>
            <p v-if="error" role="alert" class="text-sm text-rose-600 dark:text-rose-300">{{ error }}</p>
            <DialogFooter>
                <button type="button" :disabled="busy" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold dark:border-slate-600" @click="emit('cancel')">Vazgeç</button>
                <button type="button" :disabled="busy" :class="['rounded-lg px-4 py-2 text-sm font-semibold text-white disabled:opacity-60', pending?.decision === 'approve' ? 'bg-emerald-700 hover:bg-emerald-800' : 'bg-rose-700 hover:bg-rose-800']" @click="emit('confirm')">
                    {{ busy ? 'İşleniyor…' : pending?.decision === 'approve' ? 'Onayla' : 'Reddet' }}
                </button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
