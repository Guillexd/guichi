<script setup>
import { ref, computed } from "vue";
import {
    LayoutGrid,
    Armchair,
    UtensilsCrossed,
    ClipboardList,
    ChevronRight,
    Users,
    Plus,
    Link2,
    Receipt,
    Check,
    Pencil,
    ArrowUpRight,
    MapPin,
    BellRing,
    VolumeX,
    GripVertical,
    Unlink2,
    Trash2,
} from "lucide-vue-next";
import { money, fmtTable, statusText, tablesLabel, time } from "../../shared/format";
import { useWorkspace } from "../../shared/context";
import { useTransfer } from "../../shared/useTransfer";
import { groupTables, tableSignals } from "./service";
import Button from "../../components/ui/Button.vue";
import Modal from "../../components/Modal.vue";
import LifecycleActions from "../../components/LifecycleActions.vue";
import LifecycleDialog from "../../components/LifecycleDialog.vue";
import OrderEditor from "../orders/OrderEditor.vue";
import TableForm from "./TableForm.vue";
import SplitTableDialog from "./SplitTableDialog.vue";
import TablePaymentDialog from "../finance/TablePaymentDialog.vue";
import TransferPreview from "../../components/TransferPreview.vue";
import { vServicePulse } from "../../shared/servicePulse";
const {
    state,
    signals,
    pending,
    tableNames,
    busy,
    offline,
    service,
    office,
    admin,
    repos,
    run,
    sound,
    toggleSound,
    today,
} = useWorkspace();
const creating = ref(false),
    editingTable = ref(null),
    tableAction = ref(null),
    hoverGroup = ref(null),
    focusGroup = ref(null);
const groupKey = (t) => (t.visit_id ? `visit-${t.visit_id}` : `table-${t.id}`);
const byKey = (key) => state.tables.find((t) => String(t.id) === key);
const active = (t) => t?.status === "active";
const tableLabels = { suspended: "Suspendida", archived: "Archivada" };
const actions = {
    active: { title: "Reactivar mesa", description: "La mesa volverá al mapa de atención y se podrá usar para nuevas cuentas." },
    suspended: { title: "Suspender mesa", description: "La mesa quedará fuera de servicio. Puedes reactivarla desde el filtro Suspendidas." },
    archived: { title: "Archivar mesa", description: "La mesa se retirará del salón y conservará su historial. Puedes reactivarla desde el filtro Archivadas." },
    delete: { title: "Eliminar mesa", description: "Esta acción quita la mesa del sistema. Si tiene comandas o pagos registrados, debes archivarla." },
};
function confirmTableAction(status) {
    tableAction.value = { ...actions[status], status, id: table.value.id, number: table.value.number };
}
async function applyTableAction() {
    const { id, status } = tableAction.value;
    const command = () => status === "delete" ? repos.floor.remove(id) : repos.floor.setStatus(id, status);
    if (await run(command, status === "delete" ? "Mesa eliminada" : "Estado de la mesa actualizado")) {
        tableAction.value = null;
        selected.value = null;
    }
}
const { source, target, hovered, dragged, preview } = useTransfer(
    (a, key) => {
        const b = byKey(key);
        return (
            service &&
            !busy.value &&
            !offline.value && active(a) && active(b) &&
            !a.sent_to_register_at &&
            b &&
            !b.sent_to_register_at &&
            a.id !== b.id &&
            (!a.visit_id || a.visit_id !== b.visit_id)
        );
    },
    (a, key) => {
        const b = { ...byKey(key) };
        return run(
            () => groupTables(repos.floor, a, b),
            `Mesas ${fmtTable(a.number)} y ${fmtTable(b.number)} unidas`,
        );
    },
);
const zone = ref("Todos"),
    filter = ref("Todas"),
    selected = ref(null),
    editing = ref(null),
    join = ref(""),
    showJoin = ref(false);
const zones = computed(() => [
    "Todos",
    ...new Set(state.tables.map((t) => t.zone)),
]);
const occupied = computed(() => state.tables.filter((t) => t.visit_id).length);
const visible = computed(() =>
    state.tables.filter(
        (t) =>
            (zone.value === "Todos" || t.zone === zone.value) &&
            (filter.value === "Suspendidas" ? t.status === "suspended"
                : filter.value === "Archivadas" ? t.status === "archived"
                : active(t) && (filter.value === "Todas" || (filter.value === "Ocupadas") === Boolean(t.visit_id))),
    ),
);
const table = computed(() => state.tables.find((t) => t.id === selected.value)),
    tickets = computed(() =>
        table.value?.visit_id
            ? state.tickets.filter((t) => t.visit_id === table.value.visit_id)
            : [],
    );
const total = computed(() => tickets.value.reduce((s, t) => s + t.total, 0));
const history = computed(() =>
    state.installments.filter((i) => i.visit_id === table.value?.visit_id),
);
const balance = computed(
    () => total.value - history.value.reduce((s, i) => s + i.amount, 0),
);
const paymentBill = ref(null);
const splitting = ref(null);
const group = computed(() => table.value?.visit_id ? state.tables.filter((item) => item.visit_id === table.value.visit_id) : []);
function startSplit() {
    splitting.value = { table: { ...table.value }, group: group.value.map((item) => ({ ...item })), tickets: tickets.value.map((ticket) => ({ ...ticket })) };
}
function showPayment() {
    const visit = table.value.visit_id;
    paymentBill.value = {
        visit,
        balance: balance.value,
        tables: state.tables
            .filter((t) => t.visit_id === visit)
            .map(({ id, number }) => ({ id, number })),
        initialTable: table.value.id,
        shift: state.shiftId,
    };
}
async function pay(command) {
    if (
        await run(
            () => repos.finance.tablePayment(paymentBill.value.visit, command),
            command.amount === command.balance
                ? "Cuenta pagada · mesas liberadas"
                : "Abono registrado",
        )
    ) {
        paymentBill.value = null;
        selected.value = null;
    }
}
const readyToClose = computed(() =>
    tickets.value.every((t) => ["anulada", "servida"].includes(t.status)),
);
const alternatives = computed(() =>
    state.tables.filter(
        (t) => active(t) && !t.sent_to_register_at && t.visit_id !== table.value?.visit_id,
    ),
);
const metrics = computed(() => [
    ["Mesas libres", state.tables.filter((t) => active(t) && !t.visit_id).length, Armchair, "green"],
    ["Mesas ocupadas", occupied.value, UtensilsCrossed, "orange"],
    ["Comandas pendientes", pending.value, ClipboardList, "blue"],
]);
function select(t) {
    selected.value = t.id;
    join.value = "";
    showJoin.value = false;
}
async function open() {
    await run(() => repos.floor.open([table.value.id]), "Mesa abierta");
}
function edit(ticket = null) {
    editing.value = { visit: table.value.visit_id, ticket, tableId: table.value.id };
}
async function merge() {
    const [id, visit] = JSON.parse(join.value);
    if (
        visit &&
        !confirm("¿Unir las dos cuentas con todas sus mesas y comandas?")
    )
        return;
    if (
        await run(
            () =>
                repos.floor.join(table.value.visit_id, { id, visit_id: visit }),
            "Mesas unidas",
        )
    ) {
        showJoin.value = false;
        join.value = "";
    }
}
async function handoff() {
    const visit = table.value.visit_id,
        amount = balance.value;
    if (
        await run(
            () => repos.floor.sendToRegister(visit, amount),
            amount ? "Cuenta enviada a caja" : "Mesa libre · sin consumo",
        )
    ) {
        selected.value = null;
    }
}
</script>
<template>
    <section>
        <header class="page-title">
            <div>
                <h1>Plano del salón<span>.</span></h1>
                <p>
                    Selecciona una mesa para ver su cuenta y gestionar sus
                    comandas.
                </p>
            </div>
            <div class="action-row">
                <Button
                    v-if="service"
                    variant="outline"
                    :aria-pressed="sound"
                    @click="toggleSound"
                    ><component :is="sound ? BellRing : VolumeX" />{{
                        sound ? "Sonido activo" : "Activar sonido"
                    }}</Button
                ><Button v-if="admin" @click="creating = true"
                    ><Plus />Nueva mesa</Button
                >
            </div>
        </header>
        <div class="stats">
            <article
                v-for="[label, count, icon, color] in metrics"
                :key="label"
            >
                <div class="stat-symbol" :class="color">
                    <component :is="icon" />
                </div>
                <div>
                    <small>{{ label }}</small
                    ><strong>{{ count }}</strong>
                </div>
            </article>
        </div>
        <section class="panel">
            <header class="panel-head">
                <div>
                    <h2>Mapa de atención</h2>
                </div>
                <select v-model="filter" aria-label="Filtrar mesas por estado">
                    <option>Todas</option>
                    <option>Libres</option>
                    <option>Ocupadas</option>
                    <option v-if="admin">Suspendidas</option>
                    <option v-if="admin">Archivadas</option>
                </select>
            </header>
            <div class="map-toolbar">
                <div class="chips">
                    <button
                        v-for="z in zones"
                        :class="{ on: zone === z }"
                        @click="zone = z"
                    >
                        {{ z }}
                    </button>
                </div>
                <div class="legend">
                    <i /> Libre <i class="taken" /> Ocupada
                </div>
            </div>
            <p class="drag-tip" v-if="service && !['Suspendidas', 'Archivadas'].includes(filter)">
                Arrastra una mesa sobre otra y suelta para unirlas. Las mesas
                del mismo color comparten cuenta.
            </p>
            <div class="floor-grid">
                <button
                    v-for="t in visible"
                    :key="t.id"
                    class="table-card"
                    :class="{
                        occupied: t.visit_id,
                        'transfer-origin': preview && dragged?.id === t.id,
                        'group-highlight':
                            groupKey(t) === (hoverGroup || focusGroup),
                        'drop-active': hovered === String(t.id),
                        'has-ready': state.tickets.some(
                            (k) =>
                                k.visit_id === t.visit_id &&
                                k.status === 'lista',
                        ),
                    }"
                    :style="{
                        '--table-hue':
                            ((t.visit_id
                                ? state.tables.find(
                                      (m) => m.visit_id === t.visit_id,
                                  )?.number
                                : t.number) *
                                137.5) %
                            360,
                    }"
                    v-service-pulse="signals.visits[t.visit_id]"
                    v-bind="{
                        ...source(
                            t,
                            service && active(t) && !busy && !offline && !t.sent_to_register_at,
                            true,
                        ),
                        ...target(t.id),
                    }"
                    @pointerenter="hoverGroup = groupKey(t)"
                    @pointerleave="hoverGroup = null"
                    @focus="focusGroup = groupKey(t)"
                    @blur="focusGroup = null"
                    @click="select(t)"
                >
                    <small
                        >{{ t.zone }}
                        <GripVertical
                             v-if="service && active(t)"
                            class="drag-grip" /><ArrowUpRight v-else :size="13"
                    /></small>
                    <div
                        class="table-drawing"
                        :class="{ long: t.seats > 2 }"
                    >
                        <i /><i /><b>{{ fmtTable(t.number) }}</b
                        ><i /><i />
                    </div>
                    <strong>Mesa {{ fmtTable(t.number) }}</strong
                    ><span class="table-sub"
                        ><template v-if="!active(t)">{{ tableLabels[t.status] }}</template><template v-else-if="t.visit_id"
                            ><Link2
                                v-if="tableNames(t.visit_id).includes('+')"
                                :size="12"
                            />{{
                                tableNames(t.visit_id).includes("+")
                                    ? "Grupo " + tableNames(t.visit_id)
                                    : "Ocupada"
                            }}</template
                        ><template v-else
                            >Libre · {{ t.seats }} plazas</template
                        ></span
                    >
                    <span v-if="signals.visits[t.visit_id]" class="service-tag"
                        ><BellRing :size="12" />{{
                            signals.visits[t.visit_id].label
                        }}</span
                    >
                    <span v-if="active(t)" class="signals"
                        ><span
                            v-for="signal in tableSignals(
                                t,
                                state.tickets,
                                today,
                            )"
                            :key="signal"
                            :class="{
                                'ready-signal': signal.includes('lista'),
                            }"
                            ><BellRing
                                v-if="signal.includes('lista')"
                                :size="12"
                            />{{ signal }}</span
                        ></span
                    >
                </button>
                <p v-if="!visible.length" class="empty">
                    No hay mesas con este filtro.
                </p>
            </div>
        </section>
        <TransferPreview
            v-if="preview && dragged"
            :point="preview"
            kind="table"
            :label="'Mesa ' + fmtTable(dragged.number)"
            :destination="
                hovered
                    ? 'Unir a mesa ' + fmtTable(byKey(hovered)?.number)
                    : undefined
            "
        />
        <TableForm v-if="creating || editingTable" :table="editingTable || undefined" @close="creating = false; editingTable = null" />
        <LifecycleDialog v-if="tableAction" :title="tableAction.title" :name="`Mesa ${fmtTable(tableAction.number)}`" :description="tableAction.description" :destructive="tableAction.status === 'delete'" :busy="busy || offline" @close="tableAction = null" @confirm="applyTableAction" />
        <Modal
            v-if="table && !editing && !paymentBill && !splitting && !editingTable && !tableAction"
            :title="
                 tablesLabel(table.visit_id
                    ? tableNames(table.visit_id)
                    : fmtTable(table.number))
            "
            :eyebrow="
                table.zone +
                ' · ' +
                (table.visit_id ? 'Cuenta #' + table.visit_id : (tableLabels[table.status] || 'Mesa libre'))
            "
            @close="selected = null"
            ><div v-if="admin" class="action-row mb-3 gap-2">
                <Button variant="outline" size="sm" :disabled="busy || offline" @click="editingTable = { ...table }"><Pencil />Editar mesa {{ fmtTable(table.number) }}</Button>
                <template v-if="!table.visit_id">
                    <LifecycleActions :status="table.status" :disabled="busy || offline" @change="confirmTableAction" />
                    <Button variant="ghost" size="sm" :disabled="busy || offline" @click="confirmTableAction('delete')"><Trash2 />Eliminar</Button>
                </template>
            </div>
            <template v-if="!table.visit_id"
                ><div class="empty">
                    <Armchair />
                    <h3>{{ active(table) ? 'Mesa disponible' : `Mesa ${tableLabels[table.status].toLowerCase()}` }}</h3>
                    <p v-if="active(table)">
                        {{ table.seats }} plazas. Abre la cuenta para empezar a
                        tomar pedidos.
                    </p>
                    <p v-else>Reactívala para volver a tomar pedidos en esta mesa.</p>
                </div>
                <Button
                     v-if="service && active(table)"
                    class="w-full"
                     :disabled="busy || offline"
                    @click="open"
                    ><Plus />Abrir mesa</Button
                ></template
            ><template v-else
                ><div class="callout">
                    <Receipt :size="18" />Total de la cuenta<b>{{
                        money(total)
                    }}</b>
                </div>
                <div v-if="history.length">
                    <h3>Abonos de la cuenta</h3>
                    <p v-for="p in history" :key="p.id" class="line">
                        <span
                            >Mesa {{ p.number }} ·
                            {{ time(p.created_at) }}</span
                        ><b>{{ money(p.amount) }}</b>
                    </p>
                    <div class="callout">
                        Saldo pendiente<b>{{ money(balance) }}</b>
                    </div>
                </div>
                <div
                    class="action-row"
                    v-if="service && !table.sent_to_register_at"
                >
                    <Button :disabled="busy" @click="edit()"
                        ><Plus />Nueva comanda</Button
                    ><Button variant="outline" @click="showJoin = !showJoin"
                        ><Link2 />Unir mesas</Button
                     >
                    <Button v-if="group.length > 1 && !history.length" :disabled="busy" variant="outline" @click="startSplit"><Unlink2 />Separar mesa {{ fmtTable(table.number) }}</Button>
                 </div>
                <p v-if="service && group.length > 1 && history.length && !table.sent_to_register_at" class="hint mt-2">Esta cuenta tiene abonos y no se puede separar.</p>
                <div
                    class="inline-form"
                    v-if="showJoin && !table.sent_to_register_at"
                >
                    <label
                        >Agregar mesa o grupo<select v-model="join">
                            <option value="">Selecciona una mesa</option>
                            <option
                                v-for="t in alternatives"
                                :value="JSON.stringify([t.id, t.visit_id])"
                            >
                                Mesa {{ fmtTable(t.number) }} ·
                                {{
                                    t.visit_id
                                        ? "Cuenta " + tableNames(t.visit_id)
                                        : "Libre"
                                }}
                            </option>
                        </select></label
                    ><Button :disabled="busy || !join" @click="merge"
                        >Unir</Button
                    >
                </div>
                <h3 class="subheading">Comandas de la cuenta</h3>
                <div v-if="!tickets.length" class="empty">
                    La cuenta está abierta. Todavía no tiene comandas.
                </div>
                <article v-for="t in tickets" :key="t.id" class="ticket-detail">
                    <header>
                        <strong>#{{ t.id }} · {{ time(t.created_at) }}</strong
                        ><span class="pill" :class="t.status">{{
                            statusText[t.status]
                        }}</span>
                    </header>
                    <div v-for="i in t.items" class="line">
                        <span>{{ i.quantity }} × {{ i.name }}</span
                        ><b>{{ money(i.quantity * i.price) }}</b>
                    </div>
                    <p v-if="t.note" class="note">{{ t.note }}</p>
                    <small
                         >Registró: {{ t.waiter
                        }}<template v-if="t.cook">
                             · Preparación: {{ t.cook }}</template
                        ></small
                    ><Button
                        v-if="service && t.status === 'pendiente'"
                        size="sm"
                        variant="outline"
                        @click="edit(t)"
                        ><Pencil />Editar comanda</Button
                    ><Button
                        v-if="service && t.status === 'lista'"
                        size="sm"
                        :disabled="busy"
                        @click="
                            run(
                                () => repos.floor.serve(t),
                                'Entrega registrada',
                            )
                        "
                         ><Check />Confirmar entrega</Button
                    >
                </article>
                <Button
                    v-if="balance > 0"
                    :disabled="busy || !readyToClose || !state.shiftId"
                    variant="outline"
                    class="w-full mb-3"
                    @click="showPayment"
                    ><Receipt />Cobrar aquí · parcial o total</Button
                >
                <p v-if="balance > 0 && !state.shiftId" class="hint">
                    Abre un turno en Caja para recibir pagos.
                </p>
                <div v-if="table.sent_to_register_at" class="callout">
                    <Receipt />En caja · pendiente de cobro
                </div>
                <template v-else-if="service || office"
                    ><Button
                        class="w-full"
                        :disabled="busy || !readyToClose"
                        @click="handoff"
                        ><Receipt />{{
                            total
                                ? "Enviar cuenta a caja"
                                : "Cerrar cuenta vacía"
                        }}</Button
                    ><small v-if="!readyToClose" class="muted"
                        >Primero deben servirse todas las comandas.</small
                    ></template
                >
                <p v-else class="muted">
                    La gerencia o administración cierra la cuenta en caja.
                </p></template
            ></Modal
         ><OrderEditor v-if="editing" v-bind="editing" @close="editing = null" />
        <SplitTableDialog v-if="splitting" v-bind="splitting" @close="splitting = null" @done="splitting = null" />
        <TablePaymentDialog
            v-if="paymentBill"
            :bill="paymentBill"
            :busy="busy"
            @close="paymentBill = null"
            @submit="pay"
        />
    </section>
</template>
