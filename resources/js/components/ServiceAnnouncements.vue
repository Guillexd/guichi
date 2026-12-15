<script setup lang="ts">
import { ref, watch, nextTick } from "vue";
import { BellRing, CalendarClock, ChefHat, CheckCheck, Receipt, Volume2, X, Pencil } from "lucide-vue-next";
import { vServicePulse } from "../shared/servicePulse";
type Kind = "new" | "edited" | "ready" | "served" | "bill" | "salary";
const props = defineProps<{
    items: { stamp: number; label: string; detail: string; kind: Kind }[];
    sound?: boolean;
}>();
const emit = defineEmits<{ dismiss: [id: number]; "enable-sound": [] }>();
const icons = { new: ChefHat, edited: Pencil, ready: BellRing, served: CheckCheck, bill: Receipt, salary: CalendarClock };
const stations: Record<Kind, string> = { new: "Cocina", edited: "Cocina", ready: "Salón", served: "Salón", bill: "Caja", salary: "Equipo" };
const feed = ref<HTMLElement | null>(null);
watch(
    () => props.items[0]?.stamp,
    async (stamp) => {
        await nextTick();
        const el = feed.value as (HTMLElement & { showPopover?: () => void; hidePopover?: () => void }) | null;
        if (!el?.showPopover) return;
        el.hidePopover?.();
        if (stamp) el.showPopover();
    },
    { immediate: true },
);
</script>
<template>
    <Teleport to="body">
        <aside
            ref="feed"
            popover="manual"
            class="service-feed"
            aria-label="Avisos del restaurante"
            aria-live="assertive"
            aria-relevant="additions"
        >
            <article
                v-for="alert in items"
                :key="alert.stamp"
                v-service-pulse="alert"
                class="service-call"
                :data-kind="alert.kind"
            >
                <span class="call-symbol">
                    <component :is="icons[alert.kind]" aria-hidden="true" />
                    <i class="call-radar" />
                </span>
                <div>
                    <small>{{ stations[alert.kind] }}</small>
                    <strong>{{ alert.label }}</strong>
                    <span>{{ alert.detail }}</span>
                    <button
                        v-if="!sound && alert.kind !== 'salary'"
                        type="button"
                        class="call-sound"
                        aria-label="Activar sonido de avisos"
                        @click="emit('enable-sound')"
                    >
                        <Volume2 :size="16" /> Activar sonido
                    </button>
                </div>
                <button
                    type="button"
                    :aria-label="'Cerrar aviso: ' + alert.label"
                    @click="emit('dismiss', alert.stamp)"
                >
                    <X :size="17" />
                </button>
                <span class="call-life" aria-hidden="true" />
            </article>
        </aside>
    </Teleport>
</template>
