<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref } from "vue";
import { X } from "lucide-vue-next";
import Button from "./ui/Button.vue";
import { useWorkspace } from "../shared/context";
const { notice } = useWorkspace();
defineProps({ title: String, eyebrow: String, wide: Boolean });
const emit = defineEmits(["close"]);
const dialog = ref();
const closing = ref(false);
onMounted(() => dialog.value.showModal());
onBeforeUnmount(() => closeDialog());

function closeDialog() {
    if (dialog.value?.open) dialog.value.close();
}

function finishDismissal() {
    closeDialog();
    emit("close");
}

async function dismiss(event) {
    if (event.detail === 0 || !window.matchMedia("(prefers-reduced-motion: no-preference)").matches) {
        finishDismissal();
        return;
    }
    if (closing.value) return;
    closing.value = true;
    await nextTick();
    const sheet = dialog.value;
    if (!sheet) return;
    const animations = sheet.getAnimations?.().filter(
        (animation) => animation.animationName === "guichi-sheet-out",
    ) ?? [];
    await Promise.allSettled(animations.map((animation) => animation.finished));
    if (dialog.value === sheet && sheet.open) finishDismissal();
}
</script>
<template>
    <dialog
        ref="dialog"
        class="sheet"
        :class="{ wide, 'is-closing': closing }"
        :aria-label="title"
        @cancel.prevent="finishDismissal"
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
                @click="dismiss"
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
