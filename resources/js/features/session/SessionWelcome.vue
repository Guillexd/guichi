<script setup>
import { onMounted, onUnmounted, ref } from "vue";
import { Armchair, Check, ChefHat, Wallet } from "lucide-vue-next";
import { roleLabels } from "../../shared/format";

defineProps({ role: String });
const visible = ref(true);
let timer;
onMounted(() => { timer = setTimeout(() => { visible.value = false; }, 1700); });
onUnmounted(() => clearTimeout(timer));
</script>

<template>
    <Teleport to="body">
        <Transition name="session-welcome">
            <div v-if="visible" class="welcome-card" role="status">
                <div class="welcome-icons" aria-hidden="true">
                    <span class="welcome-icon welcome-icon--check"><Check :size="22" /></span>
                    <span class="welcome-icon welcome-icon--lounge"><Armchair :size="17" /></span>
                    <span class="welcome-icon welcome-icon--kitchen"><ChefHat :size="17" /></span>
                    <span class="welcome-icon welcome-icon--cash"><Wallet :size="17" /></span>
                </div>
                <div>
                    <strong>Sesión iniciada</strong>
                    <small v-if="roleLabels[role]" class="welcome-role">Perfil: {{ roleLabels[role] }}</small>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>

<style scoped>
.welcome-card {
    position: fixed;
    inset-inline-start: 50%;
    inset-block-end: calc(18px + env(safe-area-inset-bottom));
    z-index: 9;
    translate: -50%;
    display: flex;
    align-items: center;
    gap: 14px;
    width: max-content;
    max-width: calc(100vw - 24px);
    padding: 12px 16px;
    border: 1px solid var(--border);
    border-radius: var(--radius-panel);
    background: var(--surface);
    box-shadow: var(--shadow-overlay);
    pointer-events: none;
}
.welcome-role { display: block; }
.welcome-icons { display: flex; align-items: center; gap: 4px; }
.welcome-icon {
    display: grid;
    width: 25px;
    height: 30px;
    place-items: center;
    border-radius: 7px;
    color: var(--terra);
    background: var(--accent-soft);
}
.welcome-icon--check {
    width: 34px;
    height: 34px;
    margin-inline-end: 3px;
    color: white;
    background: var(--terra);
}
@media (prefers-reduced-motion: no-preference) {
    .welcome-icon { animation: welcome-icon-in 160ms var(--ease-out) both; }
    .welcome-icon--check { animation-duration: 200ms; }
    .welcome-icon--lounge { animation-delay: 40ms; }
    .welcome-icon--kitchen { animation-delay: 75ms; }
    .welcome-icon--cash { animation-delay: 105ms; }
    .session-welcome-leave-active { transition: opacity 140ms var(--ease-out); }
    .session-welcome-leave-to { opacity: 0; }
}
@keyframes welcome-icon-in {
    from { opacity: 0; transform: translateY(5px) scale(.95); }
    to { opacity: 1; transform: none; }
}
</style>
