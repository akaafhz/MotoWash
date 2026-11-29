<template>
    <QRCodeDisplay :value="value" :size="size" />
</template>

<script setup>
import QRCodeDisplay from './QRCodeDisplay.vue';

defineProps({
    value: { type: String, default: 'MW1:SAMPLE' },
    size: { type: Number, default: 120 },
});
</script>
