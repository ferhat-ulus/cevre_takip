<script setup>
import InvoiceInformationList from '@/components/InvoiceInformationList.vue';
const props = defineProps({ period: String, search: String, hasSearched: Boolean, periods: Array, importInfo: Object, records: Object, canUpload: Boolean, suggestions: Array, suggestionQuery: String });
</script>
<template><InvoiceInformationList v-bind="props" /></template>
