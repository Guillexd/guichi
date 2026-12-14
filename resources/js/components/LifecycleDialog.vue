<script setup>
import Button from "./ui/Button.vue";
import Modal from "./Modal.vue";

defineProps({ title: String, name: String, description: String, destructive: Boolean, busy: Boolean });
const emit = defineEmits(["close", "confirm"]);
</script>

<template>
    <Modal :title="title" :eyebrow="name" @close="emit('close')">
        <p>{{ description }}</p>
        <template #foot>
            <footer class="modal-foot">
                <Button type="button" variant="outline" @click="emit('close')">Cancelar</Button>
                <Button type="button" :variant="destructive ? 'destructive' : 'default'" :disabled="busy" @click="emit('confirm')">{{ title }}</Button>
            </footer>
        </template>
    </Modal>
</template>
