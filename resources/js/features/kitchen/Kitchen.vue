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
import { time, statusText, tablesLabel } from "../../shared/format";
import { useTransfer } from "../../shared/useTransfer";
import { actionFor, canClaim, moveTicket } from "./service";
import Button from "../../components/ui/Button.vue";
import ProductIcon from "../../components/ProductIcon.vue";
import TransferPreview from "../../components/TransferPreview.vue";
import { vServicePulse } from "../../shared/servicePulse";
const {
    state,
    user,
    busy,
    offline,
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
            ? "Comanda lista. Se avisó a Salón para servirla."
            : "Comanda a tu cargo",
    );
const release = (ticket) => run(
    () => repos.kitchen.advance(ticket.id, "release", ticket.version),
    "Comanda disponible para que alguien más continúe la preparación",
);
const { source, target, hovered, dragged, preview } = useTransfer(
    (t, to) => !busy.value && !offline.value && !!actionFor(t, to, user.id),
    move,
);
const filter = ref("Todas");
const columns = [
    ["pendiente", "Por tomar", Clock],
    ["preparando", "En preparación", Flame],
    ["lista", "Para entregar", BellRing],
];
const available = computed(() => state.tickets.filter(canClaim));
const visible = computed(() =>
    filter.value === "Disponibles" ? available.value
        : filter.value === "Mis comandas" ? state.tickets.filter((t) => t.cook_id === user.id)
        : state.tickets,
);
</script>
<template>
    <section>
        <div class="page-title">
            <div>
                <h1>Comandas<span>.</span></h1>
                <p>
                    Elige una comanda disponible y pulsa «Tomar comanda». Cada cocinero trabaja con su propia cuenta y puede tomar comandas distintas.
                </p>
            </div>
            <Button variant="outline" :aria-pressed="sound" @click="toggleSound"
                ><component :is="sound ? BellRing : VolumeX" />{{
                    sound ? "Sonido activo" : "Activar sonido"
                }}</Button
            >
        </div>
        <div class="chips" role="group" aria-label="Filtrar comandas">
            <button
                v-for="f in ['Todas', 'Disponibles', 'Mis comandas']"
                :key="f"
                type="button"
                :aria-pressed="f === filter"
                :class="{ on: f === filter }"
                @click="filter = f"
            >
                {{ f }}{{ f === 'Disponibles' ? ` (${available.length})` : '' }}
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
                                 !busy && !offline &&
                                     (canClaim(t) ||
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
                                     canClaim(t) ||
                                    (status === 'preparando' &&
                                        t.cook_id === user.id)
                                "
                                class="drag-grip"
                                aria-label="Asa para arrastrar"
                            />
                            {{ tablesLabel(tableNames(t.visit_id)) }}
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
                             Preparación: {{ t.cook_id === user.id ? 'a tu cargo' : t.cook || 'sin asignar' }} · Registró:
                            {{ t.waiter }}</small
                        ><Button
                              v-if="canClaim(t)"
                             :disabled="busy || offline"
                            class="w-full"
                            @click="move(t, 'preparando')"
                             ><Hand />{{ status === 'pendiente' ? 'Tomar comanda' : 'Continuar preparación' }}</Button
                         ><div
                            v-else-if="
                                status === 'preparando' && t.cook_id === user.id
                            "
                             class="action-row gap-2"
                         >
                             <Button :disabled="busy || offline" @click="move(t, 'lista')"><Check />Marcar lista</Button>
                             <Button variant="outline" :disabled="busy || offline" @click="release(t)">Dejar disponible</Button>
                         </div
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
                    <Check :size="16" /> {{ tablesLabel(e.tables) }} · Comanda #{{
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
