<script setup>
import { onMounted, ref } from "vue";
import { X } from "lucide-vue-next";
import Button from "./ui/Button.vue";
import { useWorkspace } from "../shared/context";
const { notice } = useWorkspace();
const props = defineProps({ title: String, eyebrow: String, wide: Boolean });
const emit = defineEmits(["close"]);
const dialog = ref();
onMounted(() => dialog.value.showModal());
</script>
<template>
    <dialog
        ref="dialog"
        class="sheet"
        :class="{ wide }"
        :aria-label="title"
        @cancel.prevent="emit('close')"
    >
        <header class="sheet-head">
            <div>
                <small class="eyebrow">{{
                    eyebrow || "Guichi · Operaciones"
                }}</small>
                <h2>{{ title }}</h2>
            </div>
            <Button
                type="button"
                variant="ghost"
                size="icon"
                aria-label="Cerrar"
                @click="emit('close')"
                ><X
            /></Button>
        </header>
        <div v-if="notice?.error" class="error" role="alert">
            {{ notice.text }}
        </div>
        <div class="sheet-body"><slot /></div>
        <slot name="foot" />
    </dialog>
</template>
