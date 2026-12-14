<script setup>
import { computed, ref } from "vue";
import { ChevronRight, CircleCheck, Receipt, Search } from "lucide-vue-next";
import Button from "../../components/ui/Button.vue";
import Modal from "../../components/Modal.vue";
import { useWorkspace } from "../../shared/context";
import { money, time } from "../../shared/format";
import { vServicePulse } from "../../shared/servicePulse";
import SplitPayment from "./SplitPayment.vue";
import TablePaymentDialog from "./TablePaymentDialog.vue";
import { sumParts } from "./payments";

const emit = defineEmits(["paid"]);
const { registerQueue, repos, run, busy, state, signals, offline } = useWorkspace();
const selected = ref(null), payments = ref([]), shift = ref(null), partial = ref(null), search = ref("");
const canCollect = computed(() => !!state.register?.shift && !offline.value);
const totalDue = computed(() => registerQueue.value.reduce((sum, bill) => sum + bill.total, 0));
const visible = computed(() => {
    const query = search.value.trim().toLowerCase().replace(/\b0+(?=\d)/g, "");
    if (!query || registerQueue.value.length < 2) return registerQueue.value;
    return registerQueue.value.filter((b) => [
        ...b.numbers.map((number) => `mesa ${number}`),
        `cuenta #${b.id}`,
        `cuenta ${b.id}`,
    ].some((label) => label.includes(query)));
});
const bill = computed(() => registerQueue.value.find((b) => b.id === selected.value));
const original = (b) => b.items.reduce((sum, line) => sum + line.quantity * line.price, 0);
const sentLabel = (b) => `${b.sent.slice(8, 10)}/${b.sent.slice(5, 7)} · ${time(b.sent)}`;
const tablesFor = (visit) => state.tables.filter((t) => t.visit_id === visit).map(({ id, number }) => ({ id, number }));

function open(b) {
    selected.value = b.id;
    payments.value = [];
    shift.value = state.register?.shift?.id ?? null;
}
function startPartial(b) {
    const tables = tablesFor(b.id);
    if (!tables.length || !canCollect.value || busy.value) return;
    selected.value = null;
    partial.value = { visit: b.id, balance: b.total, tables, initialTable: tables[0].id, shift: state.register.shift.id };
}
async function payPartial(data) {
    const submitted = partial.value;
    if (!submitted || !canCollect.value) return;
    const visit = submitted.visit;
    const result = await run(
        () => repos.finance.tablePayment(visit, data),
        data.amount === data.balance ? "Cuenta pagada" : "Abono registrado · la cuenta sigue en caja",
    );
    if (!result) return;
    if (result.closed) {
        partial.value = null;
        emit("paid", visit);
        return;
    }
    if (partial.value?.visit !== visit) return;
    const updated = registerQueue.value.find((b) => b.id === visit);
    const tables = tablesFor(visit);
    if (!updated || !tables.length) {
        partial.value = null;
        return;
    }
    partial.value = {
        visit, balance: updated.total, tables,
        initialTable: tables.some((t) => t.id === submitted.initialTable) ? submitted.initialTable : tables[0].id,
        shift: state.register?.shift?.id ?? submitted.shift,
    };
}
async function collect() {
    const b = bill.value;
    if (!b || !canCollect.value || shift.value !== state.register?.shift?.id || b.total <= 0 || sumParts(payments.value) !== b.total) return;
    if (await run(() => repos.finance.collect(b.id, b.total, { shift_id: shift.value, payments: payments.value }), "Pago registrado y mesas liberadas")) {
        selected.value = null;
        emit("paid", b.id);
    }
}
</script>

<template>
    <section class="panel register-queue" aria-labelledby="register-queue-heading">
        <header class="panel-head register-queue-head">
            <div>
                <h2 id="register-queue-heading">Cuentas por cobrar</h2>
                <p class="muted">{{ registerQueue.length }} {{ registerQueue.length === 1 ? 'cuenta pendiente' : 'cuentas pendientes' }} · Primero las más antiguas</p>
            </div>
            <div v-if="registerQueue.length" class="register-due"><small>Saldo total pendiente</small><strong>{{ money(totalDue) }}</strong></div>
        </header>
        <p v-if="registerQueue.length && !canCollect" class="register-queue-note">{{ offline ? 'Sin conexión. Puedes consultar las cuentas de esta pantalla.' : 'Puedes revisar las cuentas. Abre un turno para recibir pagos.' }}</p>
        <div v-if="registerQueue.length > 1" class="register-search">
            <div class="search"><Search :size="17" aria-hidden="true" /><input v-model="search" aria-label="Buscar por mesa o número de cuenta" placeholder="Buscar mesa o cuenta" /></div>
        </div>
        <TransitionGroup v-if="visible.length" name="ticket-slide" tag="ul" class="register-bills">
            <li v-for="b in visible" :key="b.id" v-service-pulse="signals.bills[b.id]" class="register-bill">
                <div>
                    <h3>{{ b.numbers.length === 1 ? 'Mesa' : 'Mesas' }} {{ b.numbers.join(' + ') }}</h3>
                    <small>Cuenta #{{ b.id }} · Enviada {{ sentLabel(b) }}</small>
                    <span v-if="signals.bills[b.id]" class="pill lista ml-2">Nueva</span>
                </div>
                <div class="register-bill-balance"><small>Por cobrar</small><strong>{{ money(b.total) }}</strong><small v-if="original(b) > b.total">{{ money(original(b) - b.total) }} abonados</small></div>
                <Button variant="outline" @click="open(b)" :aria-label="`Revisar cuenta ${b.id}, mesa ${b.numbers.join(' y ')}`">Revisar cuenta<ChevronRight /></Button>
            </li>
        </TransitionGroup>
        <p v-else-if="registerQueue.length" class="empty">No se encontraron cuentas para esa búsqueda.</p>
        <div v-else class="empty register-empty"><CircleCheck :size="26" /><h3>No hay cuentas pendientes</h3><p>Las cuentas enviadas desde Salón aparecerán aquí.</p></div>
    </section>
    <TablePaymentDialog v-if="partial" :key="`${partial.visit}-${partial.balance}`" :bill="partial" :busy="busy || !canCollect" @submit="payPartial" @close="partial = null" />
    <Modal v-if="bill" :title="`${bill.numbers.length === 1 ? 'Mesa' : 'Mesas'} ${bill.numbers.join(' + ')}`" :eyebrow="`Cuenta #${bill.id}`" @close="selected = null">
        <div class="pay-hero"><div><small>Saldo por cobrar</small><strong>{{ money(bill.total) }}</strong></div><Receipt aria-hidden="true" /></div>
        <h3 class="mb-2">Consumo de la cuenta</h3>
        <div class="line" v-for="(item, i) in bill.items" :key="i"><span>{{ item.quantity }} × {{ item.name }}</span><strong>{{ money(item.quantity * item.price) }}</strong></div>
        <p v-if="original(bill) > bill.total" class="callout mt-3">Abonos registrados <b>{{ money(original(bill) - bill.total) }}</b></p>
        <template v-if="canCollect && shift === state.register?.shift?.id">
            <h3 class="mt-4 mb-2">Cómo se pagará el saldo</h3>
            <SplitPayment v-model="payments" :total="bill.total" />
        </template>
        <p v-else class="hint mt-4">{{ offline ? 'Conéctate para registrar un pago.' : !canCollect ? 'Abre un turno para registrar este pago.' : 'El turno cambió. Vuelve a abrir la cuenta.' }}</p>
        <template #foot>
            <footer v-if="canCollect && shift === state.register?.shift?.id" class="modal-foot flex-wrap">
                <Button variant="outline" :disabled="busy" @click="startPartial(bill)">Registrar abono</Button>
                <Button :disabled="busy || bill.total <= 0 || sumParts(payments) !== bill.total" @click="collect">Cobrar saldo · {{ money(bill.total) }}</Button>
            </footer>
        </template>
    </Modal>
</template>
