<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { Banknote, Smartphone, Wallet, Check } from "lucide-vue-next";
import Button from "../../components/ui/Button.vue";
import { money } from "../../shared/format";
import {
    paymentLabels,
    sumParts,
    cents,
    type PaymentMethod,
    type PaymentPart,
} from "./payments";
const props = defineProps<{ total: number; initial?: PaymentPart[] }>(),
    model = defineModel<PaymentPart[]>({ required: true });
const amounts = ref<Partial<Record<PaymentMethod, string>>>(Object.fromEntries(
    (props.initial ?? []).map((part) => [part.method, (part.amount / 100).toFixed(2)]),
));
const keys = Object.keys(paymentLabels) as PaymentMethod[];
const parts = computed(() =>
    keys
        .map((method) => ({
            method,
            amount: cents(amounts.value[method] ?? ""),
        }))
        .filter((p) => p.amount > 0),
);
const remaining = computed(() => props.total - sumParts(parts.value));
watch(parts, (v) => (model.value = v), { immediate: true });
function fill(m: PaymentMethod) {
    const rest =
        props.total - sumParts(parts.value.filter((p) => p.method !== m));
    amounts.value[m] = (Math.max(0, rest) / 100).toFixed(2);
}
</script>
<template>
    <fieldset>
        <legend class="subheading">Distribución del importe</legend>
        <p class="hint">
            Escribe una parte en cada medio. «Completar» asigna el saldo
            restante.
        </p>
        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
            <div
                v-for="m in keys"
                :key="m"
                class="rounded-lg border border-slate-200 p-3"
            >
                <label :for="'part-' + m" class="!mb-1"
                    ><span class="flex items-center gap-2"
                        ><component
                            :is="
                                m === 'efectivo'
                                    ? Banknote
                                    : m === 'billetera'
                                      ? Wallet
                                      : Smartphone
                            "
                            :size="17"
                        />{{ paymentLabels[m] }}</span
                    ></label
                >
                <div class="flex gap-1">
                    <input
                        :id="'part-' + m"
                        v-model="amounts[m]"
                        inputmode="decimal"
                        type="number"
                        step="0.01"
                        min="0"
                        placeholder="0.00"
                        class="w-full"
                    /><Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        @click="fill(m)"
                        :aria-label="'Completar con ' + paymentLabels[m]"
                        >Completar</Button
                    >
                </div>
            </div>
        </div>
        <p class="callout mt-3" aria-live="polite">
            <Check v-if="remaining === 0 && total > 0" :size="18" />{{
                remaining === 0 && total > 0
                    ? "Importe completo"
                    : remaining < 0
                      ? "Exceso"
                      : "Falta asignar"
            }}
            <b>{{ money(Math.abs(remaining)) }}</b>
        </p>
    </fieldset>
</template>
