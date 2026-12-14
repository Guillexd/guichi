<script setup>
import { ref, computed } from "vue";
import {
    ChefHat,
    Clock,
    Flame,
    BellRing,
    UserRound,
    Hand,
    Check,
    GripVertical,
    VolumeX,
} from "lucide-vue-next";
import { useWorkspace } from "../../shared/context";
import { time, statusText } from "../../shared/format";
import { useTransfer } from "../../shared/useTransfer";
import { actionFor, moveTicket } from "./service";
import Button from "../../components/ui/Button.vue";
import ProductIcon from "../../components/ProductIcon.vue";
import TransferPreview from "../../components/TransferPreview.vue";
import { vServicePulse } from "../../shared/servicePulse";
const {
    state,
    user,
    busy,
    run,
    repos,
    tableNames,
    signals,
    sound,
    toggleSound,
} = useWorkspace();
const delivered = computed(() =>
    Object.values(signals.tickets).filter((e) => e.kind === "served"),
);
const move = (ticket, to) =>
    run(
        () => moveTicket(repos.kitchen, ticket, to, user.id),
        to === "lista"
            ? "El salón ya puede servir la comanda"
            : "Comanda asignada a ti",
    );
const { source, target, hovered, dragged, preview } = useTransfer(
    (t, to) => !busy.value && !!actionFor(t, to, user.id),
    move,
);
const filter = ref("Todas");
const columns = [
    ["pendiente", "Por tomar", Clock],
    ["preparando", "En preparación", Flame],
    ["lista", "Para entregar", BellRing],
];
const visible = computed(() =>
    state.tickets.filter(
        (t) => filter.value === "Todas" || t.cook_id === user.id || (t.status === "preparando" && !t.cook_id),
    ),
);
</script>
<template>
    <section>
        <div class="page-title">
            <div>
                <h1>Comandas<span>.</span></h1>
                <p>
                    Arrastra la comanda a la siguiente columna o usa su botón.
                    Puedes sujetarla por el encabezado o por la lista de platos.
                </p>
            </div>
            <Button variant="outline" :aria-pressed="sound" @click="toggleSound"
                ><component :is="sound ? BellRing : VolumeX" />{{
                    sound ? "Sonido activo" : "Activar sonido"
                }}</Button
            >
        </div>
        <div class="chips">
            <button
                v-for="f in ['Todas', 'Mis comandas']"
                :class="{ on: f === filter }"
                @click="filter = f"
            >
                {{ f }}
            </button>
        </div>
        <div class="kanban">
            <section
                v-for="[status, title, icon] in columns"
                class="lane"
                v-bind="target(status)"
                :class="{
                    'drop-active': hovered === status,
                    'drop-possible':
                        preview &&
                        dragged &&
                        actionFor(dragged, status, user.id),
                }"
                :key="status"
            >
                <header>
                    <component :is="icon" :size="18" />
                    <h3>{{ title }}</h3>
                    <b>{{
                        visible.filter((t) => t.status === status).length
                    }}</b>
                </header>
                <TransitionGroup name="ticket-slide"
                    ><article
                        v-for="t in visible.filter((t) => t.status === status)"
                        :key="t.id"
                        class="docket"
                        v-service-pulse="signals.tickets[t.id]"
                        :class="[
                            status,
                            {
                                'transfer-origin':
                                    preview && dragged?.id === t.id,
                            },
                        ]"
                        v-bind="
                            source(
                                t,
                                !busy &&
                                    (status === 'pendiente' ||
                                        (status === 'preparando' &&
                                            t.cook_id === user.id)),
                            )
                        "
                    >
                        <small class="eyebrow"
                            >Comanda #{{ t.id }} ·
                            {{ time(t.created_at) }}</small
                        >
                        <h2>
                            <GripVertical
                                v-if="
                                    status === 'pendiente' ||
                                    (status === 'preparando' &&
                                        t.cook_id === user.id)
                                "
                                class="drag-grip"
                                aria-label="Asa para arrastrar"
                            />
                            Mesa {{ tableNames(t.visit_id) }}
                        </h2>
                        <span
                            v-if="signals.tickets[t.id]"
                            class="service-tag"
                            >{{ signals.tickets[t.id].label }}</span
                        >
                        <div v-for="i in t.items" class="docket-line">
                            <b>{{ i.quantity }}</b
                            ><ProductIcon :product="i" /> {{ i.name }}
                        </div>
                        <p v-if="t.note" class="note">Nota: {{ t.note }}</p>
                        <small
                            ><UserRound :size="13" />
                            {{ t.cook || "Sin asignar" }} · Mesero:
                            {{ t.waiter }}</small
                        ><Button
                             v-if="status === 'pendiente' || (status === 'preparando' && !t.cook_id)"
                            :disabled="busy"
                            class="w-full"
                            @click="move(t, 'preparando')"
                             ><Hand />{{ status === 'pendiente' ? 'Tomar comanda' : 'Continuar preparación' }}</Button
                        ><Button
                            v-else-if="
                                status === 'preparando' && t.cook_id === user.id
                            "
                            class="w-full"
                            :disabled="busy"
                            @click="move(t, 'lista')"
                            ><Check />Marcar lista</Button
                        ><span v-else class="pill" :class="status">{{
                            statusText[status]
                        }}</span>
                    </article></TransitionGroup
                >
                <p
                    v-if="!visible.some((t) => t.status === status)"
                    class="empty"
                >
                    Sin comandas aquí.
                </p>
            </section>
        </div>
        <div class="action-row mt-3" aria-live="polite">
            <TransitionGroup name="ticket-slide"
                ><div
                    v-for="e in delivered"
                    :key="e.id"
                    v-service-pulse="e"
                    class="delivered-slip"
                >
                    <Check :size="16" /> Mesa {{ e.tables }} · Comanda #{{
                        e.id
                    }}
                    entregada
                </div></TransitionGroup
            >
        </div>
        <TransferPreview
            v-if="preview && dragged"
            :point="preview"
            kind="ticket"
            :label="'Comanda #' + dragged.id"
            :destination="
                hovered ? 'Soltar: ' + statusText[hovered] : undefined
            "
        />
    </section>
</template>
