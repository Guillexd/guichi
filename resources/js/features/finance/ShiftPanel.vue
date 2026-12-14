<script setup lang="ts">
import { ref, computed } from "vue";
import {
    LockKeyhole,
    LockKeyholeOpen,
    Banknote,
    Wallet,
} from "lucide-vue-next";
import Button from "../../components/ui/Button.vue";
import { money } from "../../shared/format";
import {
    paymentLabels,
    cents,
    type Register,
    type PaymentMethod,
} from "./payments";
const props = defineProps<{ register: Register; busy: boolean }>();
const emit = defineEmits<{
    open: [cash: number];
    close: [id: number, counted: number, expected: number];
}>();
const mode = ref<"open" | "close" | null>(null),
    amount = ref(""),
    id = ref<number | null>(null),
    expected = ref(0);
const stale = computed(
    () =>
        mode.value === "close" &&
        (props.register.shift?.id !== id.value ||
            props.register.expected_cash !== expected.value),
);
function begin() {
    mode.value = props.register.shift ? "close" : "open";
    id.value = props.register.shift?.id ?? null;
    expected.value = props.register.expected_cash ?? 0;
    amount.value = "";
}
function submit() {
    if (mode.value === "close" && id.value !== null)
        emit("close", id.value, cents(amount.value), expected.value);
    else if (mode.value === "open") emit("open", cents(amount.value));
    mode.value = null;
}
</script>
<template>
    <section class="panel padded mb-5">
        <div class="section-actions">
            <div>
                <p class="eyebrow">Control de turno</p>
                <h2 class="flex items-center gap-2">
                    <component
                        :is="register.shift ? LockKeyholeOpen : LockKeyhole"
                    />{{
                        register.shift
                            ? "Caja abierta · #" + register.shift.id
                            : "Caja cerrada"
                    }}
                </h2>
            </div>
            <Button
                :disabled="busy"
                :variant="register.shift ? 'outline' : 'default'"
                @click="begin"
                >{{
                    register.shift ? "Cerrar y arquear" : "Abrir caja"
                }}</Button
            >
        </div>
        <div v-if="register.shift" class="flex flex-wrap gap-2">
            <span class="pill"
                ><Banknote :size="16" /> Fondo
                {{ money(register.shift.opening_cash) }}</span
            ><span class="pill lista"
                >Efectivo esperado {{ money(register.expected_cash) }}</span
            ><span
                class="pill"
                v-for="(v, k) in register.net_by_method"
                :key="k"
                ><Wallet :size="14" />Neto
                {{ paymentLabels[k as PaymentMethod] }}: {{ money(v) }}</span
            >
        </div>
        <p v-else class="hint">
            Abre un turno para cobrar, pagar sueldos o registrar movimientos.
        </p>
        <p v-if="register.last_closed" class="muted mt-2">
            Último cierre #{{ register.last_closed.id }} · Contado
            {{ money(register.last_closed.counted_cash) }} · Diferencia
            {{
                money(
                    Number(register.last_closed.counted_cash) -
                        Number(register.last_closed.expected_cash),
                )
            }}
        </p>
        <form v-if="mode" class="mt-4" @submit.prevent="submit">
            <label
                >{{
                    mode === "open"
                        ? "Fondo inicial en efectivo"
                        : "Efectivo contado al cierre"
                }}
                (S/)<input
                    v-model="amount"
                    type="number"
                    inputmode="decimal"
                    min="0"
                    max="21474836.47"
                    step="0.01"
                    required
            /></label>
            <p v-if="mode === 'close' && amount !== ''" class="hint">
                Diferencia contra el esperado:
                {{ money(cents(amount) - expected) }}
            </p>
            <p v-if="stale" class="error">
                El turno cambió. Vuelve a iniciar el arqueo.
            </p>
            <div class="action-row">
                <Button type="button" variant="outline" @click="mode = null"
                    >Cancelar</Button
                ><Button :disabled="busy || stale || !amount">{{
                    mode === "open" ? "Confirmar apertura" : "Confirmar cierre"
                }}</Button>
            </div>
        </form>
    </section>
</template>
