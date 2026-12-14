<script setup lang="ts">
import { ref, computed } from "vue";
import {
    LockKeyhole,
    LockKeyholeOpen,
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
    <section class="panel padded">
        <div class="register-shift-head">
            <div>
                <h2 class="flex items-center gap-2">
                    <component
                        :is="register.shift ? LockKeyholeOpen : LockKeyhole"
                    /> Turno de caja
                </h2>
                <span class="pill mt-2" :class="register.shift ? 'lista' : 'pendiente'">{{ register.shift ? `Abierto · #${register.shift.id}` : 'Cerrado' }}</span>
            </div>
        </div>
        <template v-if="register.shift">
            <dl class="register-cash">
                <dt>Efectivo que debe haber en caja</dt>
                <dd>{{ money(register.expected_cash) }}</dd>
                <div><dt>Fondo inicial</dt><dd>{{ money(register.shift.opening_cash) }}</dd></div>
            </dl>
            <dl v-if="Object.keys(register.net_by_method).length" class="register-methods">
                <div v-for="(v, k) in register.net_by_method" :key="k">
                    <dt>{{ paymentLabels[k as PaymentMethod] }} · neto</dt><dd>{{ money(v) }}</dd>
                </div>
            </dl>
        </template>
        <p v-else class="muted mt-3">Abre un turno para cobrar y registrar movimientos.</p>
        <div v-if="!mode" class="mt-4">
            <Button
                :disabled="busy"
                :variant="register.shift ? 'outline' : 'default'"
                @click="begin"
                >{{
                    register.shift ? "Contar efectivo y cerrar" : "Abrir turno"
                }}</Button
            >
        </div>
        <p v-if="!register.shift && register.last_closed" class="muted mt-3">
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
