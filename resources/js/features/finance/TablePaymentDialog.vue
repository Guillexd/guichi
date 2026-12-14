<script setup lang="ts">
import { computed, ref } from "vue";
import { Wallet, Users, Receipt } from "lucide-vue-next";
import Modal from "../../components/Modal.vue";
import Button from "../../components/ui/Button.vue";
import SplitPayment from "./SplitPayment.vue";
import { money, fmtTable } from "../../shared/format";
import {
    sumParts,
    cents,
    operationId,
    type PaymentPart,
    type TablePayment,
    type TableBill,
} from "./payments";
const props = defineProps<{ bill: TableBill; busy: boolean }>();
const emit = defineEmits<{ close: []; submit: [data: TablePayment] }>();
const amount = ref((props.bill.balance / 100).toFixed(2)),
    payer = ref(props.bill.initialTable),
    release = ref(false),
    payments = ref<PaymentPart[]>([]);
const value = computed(() => cents(amount.value)),
    pending = computed(() => Math.max(0, props.bill.balance - value.value)),
    partial = computed(() => value.value > 0 && value.value < props.bill.balance),
    canRelease = computed(() => partial.value && props.bill.tables.length > 1),
    ready = computed(
        () =>
            !props.busy &&
            value.value > 0 &&
            value.value <= props.bill.balance &&
            sumParts(payments.value) === value.value,
    ),
    operation = operationId();
function payAll() {
    amount.value = (props.bill.balance / 100).toFixed(2);
}
function submit() {
    emit("submit", {
        shift_id: props.bill.shift,
        balance: props.bill.balance,
        amount: value.value,
        table_id: payer.value,
        release: canRelease.value && release.value,
        group: props.bill.tables.map((t) => t.id),
        payments: payments.value,
        operation,
    });
}
</script>
<template>
    <Modal
        title="Cobro en la mesa"
        :eyebrow="`Cuenta #${bill.visit} · Turno #${bill.shift}`"
        @close="emit('close')"
    >
        <section class="pay-hero">
            <div>
                <small>Saldo pendiente</small>
                <strong>{{ money(bill.balance) }}</strong>
            </div>
            <span class="pill lista"
                ><Users :size="14" /> {{ bill.tables.length }} mesa{{
                    bill.tables.length === 1 ? "" : "s"
                }}</span
            >
        </section>
        <div class="pay-tables">
            <span v-for="t in bill.tables" :key="t.id" class="pay-table"
                >Mesa {{ fmtTable(t.number) }}</span
            >
        </div>
        <label v-if="bill.tables.length > 1"
            >Mesa que paga<select v-model="payer">
                <option v-for="t in bill.tables" :key="t.id" :value="t.id">
                    Mesa {{ fmtTable(t.number) }}
                </option>
            </select></label
        >
        <label
            >Importe a cobrar<span class="pay-amount"
                ><span>S/</span
                ><input
                    v-model="amount"
                    type="number"
                    step="0.01"
                    min="0.01"
                    :max="bill.balance / 100"
                    inputmode="decimal"
                    aria-label="Importe a cobrar" /><Button
                    type="button"
                    variant="outline"
                    size="sm"
                    @click="payAll"
                    >Todo</Button
                ></span
            ></label
        >
        <div class="pay-balance" :class="{ done: !partial }">
            <span
                >{{ partial ? "Abono" : "Pago total" }}
                <b>{{ money(value) }}</b></span
            >
            <span v-if="partial"
                >Queda <b>{{ money(pending) }}</b></span
            >
            <span v-else><Receipt :size="15" /> Libera todas las mesas</span>
        </div>
        <SplitPayment :total="value" v-model="payments" />
        <label v-if="canRelease" class="pay-option mt-3"
            ><input type="checkbox" v-model="release" /><Users :size="18" />Liberar
            solo la mesa que paga</label
        >
        <p class="hint">
            {{
                partial
                    ? `El saldo de ${money(pending)} seguirá en caja hasta completarse.`
                    : "Al registrar el pago se liberarán todas las mesas."
            }}
        </p>
        <Button class="w-full" :disabled="!ready" @click="submit"
            ><Wallet />{{
                partial
                    ? `Registrar abono · ${money(value)}`
                    : `Cobrar todo · ${money(value)}`
            }}</Button
        >
    </Modal>
</template>
