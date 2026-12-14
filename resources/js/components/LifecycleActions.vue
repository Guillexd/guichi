<script setup>
import Button from "./ui/Button.vue";

defineProps({ status: String, disabled: Boolean, finalArchive: Boolean });
const emit = defineEmits(["change"]);
</script>

<template>
    <Button v-if="status === 'active'" size="sm" variant="outline" :disabled="disabled" @click="emit('change', 'suspended')">Suspender</Button>
    <Button v-else-if="status === 'suspended' || !finalArchive" size="sm" variant="outline" :disabled="disabled" @click="emit('change', 'active')">Reactivar</Button>
    <Button v-if="status !== 'archived'" size="sm" variant="ghost" :disabled="disabled" @click="emit('change', 'archived')">{{ finalArchive ? 'Dar de baja' : 'Archivar' }}</Button>
</template>
