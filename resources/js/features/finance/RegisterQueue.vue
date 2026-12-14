<script setup>
import { computed, ref } from "vue";
import { Receipt, BellRing } from "lucide-vue-next";
import Button from "../../components/ui/Button.vue";
import Modal from "../../components/Modal.vue";
import { useWorkspace } from "../../shared/context";
import { money, time } from "../../shared/format";
import SplitPayment from "./SplitPayment.vue";
import TablePaymentDialog from "./TablePaymentDialog.vue";
import { sumParts } from "./payments";
const emit = defineEmits(["paid"]);
import { vServicePulse } from "../../shared/servicePulse";
const { registerQueue, repos, run, busy, state, signals } = useWorkspace();
const selected = ref(null),
    payments = ref([]),
    shift = ref(null);
const bill = computed(() =>
    registerQueue.value.find((b) => b.id === selected.value),
);
const partial = ref(null);
function startPartial(b) {
    const tables = state.tables
        .filter((t) => t.visit_id === b.id)
        .map(({ id, number }) => ({ id, number }));
    partial.value = {
        visit: b.id,
        balance: b.total,
        tables,
        initialTable: tables[0].id,
        shift: state.shiftId,
    };
}
async function payPartial(data) {
    const visit = partial.value.visit;
    const result = await run(
        () => repos.finance.tablePayment(visit, data),
        data.amount === data.balance
            ? "Cuenta pagada"
            : "Abono registrado · la cuenta sigue en caja",
    );
    if (!result) return;
    if (result.closed) {
        partial.value = null;
        emit("paid", visit);
        return;
    }
    const updated = registerQueue.value.find((b) => b.id === visit);
    if (!updated) {
        partial.value = null;
        return;
    }
    const tables = state.tables
        .filter((t) => t.visit_id === visit)
        .map(({ id, number }) => ({ id, number }));
    partial.value = {
        visit,
        balance: updated.total,
        tables,
        initialTable: tables.some((t) => t.id === partial.value.initialTable)
            ? partial.value.initialTable
            : tables[0].id,
        shift: state.register?.shift?.id ?? partial.value.shift,
    };
}
function open(b) {
    selected.value = b.id;
    payments.value = [];
    shift.value = state.register?.shift?.id;
}
async function collect() {
    const b = bill.value;
    if (
        b &&
        shift.value &&
        sumParts(payments.value) === b.total &&
        (await run(
            () =>
                repos.finance.collect(b.id, b.total, {
                    shift_id: shift.value,
                    payments: payments.value,
                }),
            "Pago registrado y mesas liberadas",
        ))
    ) {
        selected.value = null;
        emit("paid", b.id);
    }
}
</script>
<template>
    <section class="panel mb-5">
        <header class="panel-head">
            <div>
                <p class="eyebrow">Bandeja en vivo · Todas las fechas</p>
                <h2>Listas para cobrar</h2>
            </div>
            <span class="pill lista"
                ><BellRing :size="14" /> {{ registerQueue.length }}</span
            >
        </header>
        <div v-if="registerQueue.length" class="grid gap-3 p-4 sm:grid-cols-2">
            <TransitionGroup name="ticket-slide"
                ><article
                    v-for="b in registerQueue"
                    v-service-pulse="signals.bills[b.id]"
                    :key="b.id"
                    class="rounded-xl border border-sky-200 bg-sky-50 p-4"
                >
                    <small>Cuenta #{{ b.id }} · {{ time(b.sent) }}</small>
                    <h3>Mesa {{ b.numbers.join(" + ") }}</h3>
                    <span v-if="signals.bills[b.id]" class="service-tag"
                        ><BellRing :size="13" /> Nueva cuenta por cobrar</span
                    >
                    <div class="section-actions">
                        <strong>{{ money(b.total) }}</strong
                        ><Button
                            :disabled="!state.register?.shift"
                            variant="outline"
                            @click="startPartial(b)"
                            >Abonar</Button
                        ><Button
                            :disabled="!state.register?.shift"
                            @click="open(b)"
                            ><Receipt />Revisar y cobrar</Button
                        >
                    </div>
                </article></TransitionGroup
            >
        </div>
        <p v-else class="empty">
            Al enviar una cuenta desde el salón, aparecerá aquí.
        </p>
    </section>
    <TablePaymentDialog
        v-if="partial"
        :key="`${partial.visit}-${partial.balance}`"
        :bill="partial"
        :busy="busy"
        @submit="payPartial"
        @close="partial = null"
    />
    <Modal
        v-if="bill"
        :title="'Cobrar mesa ' + bill.numbers.join(' + ')"
        :eyebrow="'Cuenta #' + bill.id"
        @close="selected = null"
        ><div class="line" v-for="(item, i) in bill.items" :key="i">
            <span>{{ item.quantity }} × {{ item.name }}</span
            ><strong>{{ money(item.quantity * item.price) }}</strong>
        </div>
        <div class="callout mt-4">
            Total por cobrar <b>{{ money(bill.total) }}</b>
        </div>
        <SplitPayment v-model="payments" :total="bill.total" />
        <p v-if="shift !== state.register?.shift?.id" class="error">
            El turno cambió. Vuelve a abrir esta cuenta.
        </p>
        <Button
            class="mt-4 w-full"
            :disabled="
                busy ||
                shift !== state.register?.shift?.id ||
                sumParts(payments) !== bill.total
            "
            @click="collect"
            >Registrar pago · {{ money(bill.total) }}</Button
        ></Modal
    >
</template>
