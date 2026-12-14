<script setup>
import { ref, computed } from "vue";
import {
    Wallet,
    Plus,
    ArrowDownLeft,
    ArrowUpRight,
    Scale,
    Receipt,
    History,
    ListFilter,
} from "lucide-vue-next";
import { money, time } from "../../shared/format";
import { useWorkspace } from "../../shared/context";
import { vReveal } from "../../shared/reveal";
import Modal from "../../components/Modal.vue";
import Button from "../../components/ui/Button.vue";
import ReceiptDialog from "../receipts/ReceiptDialog.vue";
import RegisterQueue from "./RegisterQueue.vue";
import DatePicker from "../../components/ui/DatePicker.vue";
import { methods } from "./register";
const { state, date, busy, repos, run, today, registerQueue, offline } =
    useWorkspace();
import SplitPayment from "./SplitPayment.vue";
import ShiftPanel from "./ShiftPanel.vue";
import ShiftHistory from "./ShiftHistory.vue";
import { sumParts, cents } from "./payments";
const payments = ref([]),
    shiftId = ref(null);
const view = ref("Operación");
const sections = [["Operación", Wallet], ["Movimientos y ventas", ListFilter], ["Cierres de turno", History]];
function newMovement() {
    shiftId.value = state.register?.shift?.id;
    payments.value = [];
    show.value = true;
}
const salesByMethod = computed(() =>
    state.entries
        .filter((e) => ["venta", "abono"].includes(e.kind))
        .reduce((s, e) => {
            for (const p of e.payments?.length
                ? e.payments
                : [
                      {
                          method: e.payment_method || "historico",
                          amount: e.amount,
                      },
                  ]) {
                s[p.method] = (s[p.method] || 0) + Number(p.amount);
            }
            return s;
        }, {}),
);
const receipt = ref(null);
const show = ref(false),
    kind = ref("ingreso"),
    amount = ref(""),
    description = ref("");
const day = computed(() => state.days.at(-1) || {});
const stats = computed(() => [
    ["Ingresos", day.value.income, ArrowDownLeft, "green"],
    ["Egresos", day.value.expense, ArrowUpRight, "orange"],
    [
        "Neto del día",
        Number(day.value.income || 0) - Number(day.value.expense || 0),
        Scale,
        "blue",
    ],
]);
const largest = computed(() =>
    Math.max(1, ...state.days.map((d) => Number(d.sales))),
);
async function save() {
    if (
        await run(
            () =>
                repos.finance.record({
                    kind: kind.value,
                    amount: Math.round(amount.value * 100),
                    description: description.value,
                    payments: payments.value,
                    shift_id: shiftId.value,
                }),
            "Movimiento registrado en la caja de hoy",
        )
    ) {
        show.value = false;
        amount.value = "";
        description.value = "";
    }
}
</script>
<template>
    <section>
        <div class="page-title">
            <div>
                <h1>Caja<span>.</span></h1>
                <p>Cobra cuentas del salón, controla el efectivo y consulta los cierres.</p>
            </div>
            <div class="action-row">
                <Button :disabled="!state.register?.shift || busy || offline" @click="newMovement"
                    ><Plus />Registrar movimiento</Button
                >
            </div>
        </div>
        <div class="register-nav" role="group" aria-label="Secciones de caja">
            <button v-for="[name, icon] in sections" :key="name" type="button" :aria-pressed="view === name" @click="view = name">
                <component :is="icon" :size="17" aria-hidden="true" /> {{ name }}
                <span v-if="name === 'Operación' && registerQueue.length" class="pill pendiente">{{ registerQueue.length }}</span>
            </button>
        </div>
        <div v-if="view === 'Operación'" class="register-operation" :class="{ 'register-open': state.register?.shift }">
        <ShiftPanel
            v-if="state.register"
            class="register-shift"
            :register="state.register"
            :busy="busy || offline"
            @open="
                (cash) => run(() => repos.finance.open(cash), 'Turno abierto')
            "
            @close="
                (id, counted, expected) =>
                    run(
                        () => repos.finance.close(id, counted, expected),
                        'Arqueo guardado y caja cerrada',
                    )
            "
        />
        <p v-else class="panel padded register-shift" role="status">{{ offline ? 'No se pudo consultar el turno de caja.' : 'Consultando turno de caja…' }}</p>
        <RegisterQueue @paid="(id) => (receipt = id)" />
        </div>
        <ShiftHistory v-else-if="view === 'Cierres de turno'" :history="state.history" />
        <div v-else>
        <div class="section-actions">
            <h2>Actividad por fecha</h2>
            <DatePicker v-model="date" :today="today" />
        </div>
        <div class="stats">
            <article v-for="[label, value, icon, color] in stats" :key="label">
                <div class="stat-symbol" :class="color">
                    <component :is="icon" />
                </div>
                <div>
                    <small>{{ label }}</small
                    ><strong class="numeric">{{ money(value) }}</strong>
                </div>
            </article>
        </div>
        <div class="action-row mb-4" v-if="Object.keys(salesByMethod).length">
            <b>Ventas por medio:</b
            ><span class="pill" v-for="(total, key) in salesByMethod" :key="key"
                >{{ methods[key] || "Sin especificar" }} ·
                {{ money(total) }}</span
            >
        </div>
        <div v-reveal class="analytics">
            <section class="panel padded">
                <h2>Ventas cobradas</h2>
                <p class="muted">Últimos 7 días</p>
                <div class="bars">
                    <div
                        v-for="d in state.days"
                        :title="d.day + ': ' + money(d.sales)"
                    >
                        <small>{{ money(d.sales) }}</small
                        ><i
                            :style="{
                                height: 3 + (67 * d.sales) / largest + 'px',
                            }"
                        /><span>{{ d.day.slice(5) }}</span>
                    </div>
                </div>
            </section>
            <section class="panel padded">
                <h2>Más vendidos</h2>
                <p class="muted">Últimos 7 días</p>
                <div v-for="(p, i) in state.top" class="rank">
                    <span>{{ i + 1 }}.</span><b>{{ p.name }}</b
                    ><small>{{ p.units }} ud.</small>
                </div>
                <div v-if="!state.top.length" class="empty">
                    Los productos aparecerán al cobrar una mesa.
                </div>
            </section>
        </div>
        <section v-reveal class="panel">
            <header class="panel-head">
                <div>
                    <h2 id="daily-movements">Movimientos del día</h2>
                    <p class="muted">
                        {{ day.checks || 0 }} cuentas cobradas · Ticket medio
                        {{ money(state.ticketAverage) }}
                    </p>
                </div>
                <Receipt />
            </header>
            <div v-if="state.entries.length" class="table-scroll" tabindex="0" role="region" aria-labelledby="daily-movements">
                <table>
                    <thead>
                        <tr>
                            <th>Hora</th>
                            <th>Turno</th>
                            <th>Concepto</th>
                            <th>Tipo</th>
                            <th>Medio</th>
                            <th>Importe</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="e in state.entries" :key="e.id">
                            <td>{{ time(e.created_at) }}</td>
                            <td>{{ e.shift_id ? "#" + e.shift_id : "—" }}</td>
                            <td>
                                {{ e.description }}
                                <Button
                                    v-if="e.kind === 'venta'"
                                    variant="outline"
                                    size="sm"
                                    @click="receipt = e.visit_id"
                                    ><Receipt /> Nota PDF</Button
                                >
                            </td>
                            <td class="capitalize">{{ e.kind }}</td>
                            <td>
                                <template v-if="e.payments?.length"
                                    ><small
                                        v-for="p in e.payments"
                                        :key="p.method"
                                        >{{ methods[p.method] }} ·
                                        {{ money(Math.abs(p.amount)) }}</small
                                    ></template
                                ><template v-else>{{
                                    methods[e.payment_method] || "—"
                                }}</template>
                            </td>
                            <td>
                                <b>{{ money(e.amount) }}</b>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-if="!state.entries.length" class="empty">
                Sin movimientos en esta fecha. Los cobros y sueldos se registran
                automáticamente.
            </p>
        </section>
        </div>
        <ReceiptDialog
            v-if="receipt"
            :visit="receipt"
            @close="receipt = null"
        />
        <Modal
            v-if="show"
            title="Movimiento de caja"
            eyebrow="Caja de hoy"
            @close="show = false"
            ><form @submit.prevent="save">
                <label
                    >Tipo<select v-model="kind">
                        <option value="ingreso">Ingreso</option>
                        <option value="egreso">Egreso</option>
                    </select></label
                ><label
                    >Importe (S/)<input
                        v-model.number="amount"
                        type="number"
                        min="0.01"
                        step="0.01"
                        required /></label
                ><SplitPayment
                    v-model="payments"
                    :total="cents(amount)"
                /><label
                    >Concepto<input
                        v-model="description"
                        required
                        maxlength="160"
                        placeholder="Ej.: compra de mercadería" /></label
                ><Button
                    class="w-full"
                    :disabled="
                        busy ||
                        shiftId !== state.register?.shift?.id ||
                        !cents(amount) ||
                        sumParts(payments) !== cents(amount)
                    "
                    >Registrar {{ kind }}</Button
                >
            </form></Modal
        >
    </section>
</template>
