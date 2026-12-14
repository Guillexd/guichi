<script setup>
import { ref, computed } from "vue";
import {
    Wallet,
    Plus,
    ArrowDownLeft,
    ArrowUpRight,
    Scale,
    Receipt,
    BellRing,
    VolumeX,
} from "lucide-vue-next";
import { money, time } from "../../shared/format";
import { useWorkspace } from "../../shared/context";
import Modal from "../../components/Modal.vue";
import Button from "../../components/ui/Button.vue";
import ReceiptDialog from "../receipts/ReceiptDialog.vue";
import RegisterQueue from "./RegisterQueue.vue";
import DatePicker from "../../components/ui/DatePicker.vue";
import { methods } from "./register";
const { state, date, busy, repos, run, today, sound, toggleSound } =
    useWorkspace();
import SplitPayment from "./SplitPayment.vue";
import ShiftPanel from "./ShiftPanel.vue";
import ShiftHistory from "./ShiftHistory.vue";
import { sumParts, cents } from "./payments";
const payments = ref([]),
    shiftId = ref(null);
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
        <p class="eyebrow section-tag"><span /> Control del negocio</p>
        <div class="page-title">
            <div>
                <h1>Caja y ventas<span>.</span></h1>
                <p>
                    Revisa los movimientos de caja y el rendimiento de las
                    ventas cobradas.
                </p>
            </div>
            <div class="action-row">
                <Button
                    variant="outline"
                    :aria-pressed="sound"
                    @click="toggleSound"
                    ><component :is="sound ? BellRing : VolumeX" />{{
                        sound ? "Sonido activo" : "Activar sonido"
                    }}</Button
                ><Button :disabled="!state.register?.shift" @click="newMovement"
                    ><Plus />Registrar movimiento</Button
                >
            </div>
        </div>
        <ShiftPanel
            v-if="state.register"
            :register="state.register"
            :busy="busy"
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
        <ShiftHistory :history="state.history" />
        <RegisterQueue @paid="(id) => (receipt = id)" />
        <div class="section-actions">
            <h3>Resumen del día</h3>
            <DatePicker v-model="date" :today="today" />
        </div>
        <div class="stats">
            <article v-for="[label, value, icon, color] in stats">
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
        <div class="analytics">
            <section class="panel padded">
                <p class="eyebrow">Últimos 7 días</p>
                <h2>Ventas cobradas</h2>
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
                <p class="eyebrow">Últimos 7 días</p>
                <h2>Más vendidos</h2>
                <div v-for="(p, i) in state.top" class="rank">
                    <span>{{ i + 1 }}.</span><b>{{ p.name }}</b
                    ><small>{{ p.units }} ud.</small>
                </div>
                <div v-if="!state.top.length" class="empty">
                    Los productos aparecerán al cobrar una mesa.
                </div>
            </section>
        </div>
        <section class="panel">
            <header class="panel-head">
                <div>
                    <p class="eyebrow">
                        {{ day.checks || 0 }} cuentas cobradas · Ticket medio
                        {{ money(state.ticketAverage) }}
                    </p>
                    <h2>Movimientos del día</h2>
                </div>
                <Receipt />
            </header>
            <div class="table-scroll">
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
                        <tr v-for="e in state.entries">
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
