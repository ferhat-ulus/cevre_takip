<script setup>
import PlatformLayout from '@/layouts/PlatformLayout.vue';
import InvoiceInformationList from '@/components/InvoiceInformationList.vue';
import { computed } from 'vue';
const props = defineProps({ period: String, search: String, hasSearched: Boolean, periods: Array, importInfo: Object, records: Object, canUpload: Boolean, suggestions: Array, suggestionQuery: String });
const accountingProps = computed(() => ({ ...props, accountingMode: true }));
defineOptions({ layout: PlatformLayout });
</script>
<template><InvoiceInformationList v-bind="accountingProps" /></template>
