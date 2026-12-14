<script setup>
import { computed, ref } from "vue";
import Modal from "../../components/Modal.vue";
import Button from "../../components/ui/Button.vue";
import { fmtTable, money, statusText } from "../../shared/format";
import { useWorkspace } from "../../shared/context";

const props = defineProps({
    table: { type: Object, required: true },
    group: { type: Array, required: true },
    tickets: { type: Array, required: true },
});
const emit = defineEmits(["close", "done"]);
const { state, busy, offline, repos, run } = useWorkspace();
const visit = props.table.visit_id;
const origin = (ticket) => props.group.find((table) => table.id === ticket.table_id);
const choices = ref(Object.fromEntries(props.tickets.map((ticket) => [
    ticket.id, origin(ticket) ? (ticket.table_id === props.table.id ? "move" : "stay") : "",
])));
const unresolved = computed(() => props.tickets.some((ticket) => !choices.value[ticket.id]));
const moved = computed(() => props.tickets.filter((ticket) => choices.value[ticket.id] === "move"));
const unavailable = computed(() => {
    const tables = state.tables.filter((table) => table.visit_id === visit);
    const current = state.tickets.filter((ticket) => ticket.visit_id === visit);
    return tables.length !== props.group.length || props.group.some((table) => !tables.some((item) => item.id === table.id)) ||
        tables.some((table) => table.sent_to_register_at) || state.installments.some((entry) => entry.visit_id === visit) ||
        current.length !== props.tickets.length || props.tickets.some((ticket) => !current.some((item) => item.id === ticket.id && item.version === ticket.version));
});

async function split() {
    if (unresolved.value || unavailable.value || busy.value || offline.value) return;
    const result = await run(() => repos.floor.split(visit, {
        table_id: props.table.id,
        group: props.group.map((table) => table.id),
        tickets: props.tickets.map((ticket) => ({ id: ticket.id, version: ticket.version, move: choices.value[ticket.id] === "move" })),
    }), `Mesa ${fmtTable(props.table.number)} separada`);
    if (result) emit("done");
}
</script>

<template>
    <Modal wide :title="`Separar mesa ${fmtTable(table.number)}`" :eyebrow="`Cuenta #${table.visit_id}`" @close="emit('close')">
        <p v-if="tickets.length" class="hint">Revisa el destino de cada comanda. Si la mesa sale sin comandas, quedará libre.</p>
        <p v-else class="hint">El grupo no tiene comandas. La mesa quedará libre.</p>
        <article v-for="ticket in tickets" :key="ticket.id" class="ticket-detail">
            <header>
                <strong>Comanda #{{ ticket.id }}</strong>
                <span class="pill" :class="ticket.status">{{ statusText[ticket.status] }}</span>
            </header>
            <div v-for="item in ticket.items" :key="item.product_id" class="line">
                <span>{{ item.quantity }} × {{ item.name }}</span>
                <b>{{ money(item.quantity * item.price) }}</b>
            </div>
            <p v-if="ticket.note" class="note">{{ ticket.note }}</p>
            <small>{{ origin(ticket) ? `Registrada en mesa ${fmtTable(origin(ticket).number)}` : 'Mesa de origen sin identificar' }}</small>
            <label class="mb-0">
                Destino de la comanda #{{ ticket.id }}
                <select v-model="choices[ticket.id]" :disabled="busy || unavailable">
                    <option value="" disabled>Elige el destino</option>
                    <option value="stay">Se queda en la cuenta original</option>
                    <option value="move">Pasa a mesa {{ fmtTable(table.number) }}</option>
                </select>
            </label>
        </article>
        <div v-if="!unresolved && tickets.length" class="callout" aria-live="polite">
            <span>{{ moved.length ? `${moved.length} ${moved.length === 1 ? 'comanda pasa' : 'comandas pasan'} a la mesa separada` : 'La mesa separada quedará libre' }}</span>
            <b>{{ money(moved.reduce((sum, ticket) => sum + ticket.total, 0)) }}</b>
        </div>
        <p v-if="unavailable" class="error" role="alert">La cuenta cambió. Cierra esta ventana y revisa el grupo antes de separar.</p>
        <template #foot>
            <footer class="modal-foot">
                <Button variant="outline" @click="emit('close')">Cancelar</Button>
                <Button :disabled="unresolved || unavailable || busy || offline" @click="split">Separar mesa</Button>
            </footer>
        </template>
    </Modal>
</template>
