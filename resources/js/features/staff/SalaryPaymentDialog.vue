<script setup>
import { computed, onMounted, ref, watch } from "vue";
import Modal from "../../components/Modal.vue";
import Button from "../../components/ui/Button.vue";
import { useWorkspace } from "../../shared/context";
import { money, time } from "../../shared/format";
import SplitPayment from "../finance/SplitPayment.vue";
import { cents, sumParts } from "../finance/payments";
import { payrollDate } from "./payroll";

const props = defineProps({ employee: { type: Object, required: true } });
const emit = defineEmits(["close", "paid"]);
const { state, repos, run, busy, offline } = useWorkspace();
const shift = state.register?.shift?.id;
const preview = ref(null), loading = ref(true), error = ref("");
const discountInput = ref(""), payments = ref([]);
const gross = Number(props.employee.terms.amount);
const stale = computed(() => {
    const terms = state.employees.find((person) => person.id === props.employee.id)?.terms;
    return terms?.due_on !== props.employee.terms.due_on || Number(terms?.amount) !== gross ||
        (preview.value && (preview.value.period_end !== props.employee.terms.due_on || preview.value.gross_amount !== gross));
});
const shiftChanged = computed(() => !shift || shift !== state.register?.shift?.id);
const discount = computed(() => cents(discountInput.value));
const discountError = computed(() => {
    const text = discountInput.value.trim();
    if (text && !/^\d+(?:[.,]\d{0,2})?$/.test(text)) return "Ingresa un importe válido con hasta dos decimales.";
    if (discount.value > gross) return "El descuento no puede superar el sueldo base.";
    return "";
});
const net = computed(() => discountError.value ? null : gross - discount.value);
const ready = computed(() => preview.value && !loading.value && !error.value && !busy.value && !offline.value && !shiftChanged.value && !stale.value && net.value !== null && sumParts(payments.value) === net.value);

watch(net, () => { payments.value = []; });
onMounted(load);
async function load() {
    loading.value = true;
    error.value = "";
    try {
        preview.value = await repos.staff.payPreview(props.employee.id);
    } catch (e) {
        error.value = e.message;
    } finally {
        loading.value = false;
    }
}

async function confirm() {
    if (!ready.value) return;
    const result = await run(
        () => repos.staff.pay(props.employee, { shift_id: shift, payments: payments.value, discount_amount: discount.value }),
        net.value === 0 ? `Período de ${props.employee.name} liquidado sin desembolso` : `Pago de ${props.employee.name} registrado en caja`,
    );
    if (result) emit("paid", result);
}
</script>

<template>
    <Modal title="Liquidar sueldo" :eyebrow="employee.name" wide @close="emit('close')">
        <div class="pay-hero">
            <div><small>Sueldo base</small><strong>{{ money(gross) }}</strong></div>
            <div><small>Vencimiento</small>{{ payrollDate(employee.terms.due_on) }}</div>
        </div>
        <p v-if="loading" class="empty" role="status">Consultando los permisos del período…</p>
        <div v-else-if="error">
            <p class="error" role="alert">{{ error }}</p>
            <Button variant="outline" type="button" @click="load">Reintentar</Button>
        </div>
        <template v-else-if="preview">
            <p class="muted mb-3">Período: {{ payrollDate(preview.period_start) }} al {{ payrollDate(preview.period_end) }}.</p>
            <label>
                Descuento manual (S/, opcional)
                <input v-model="discountInput" type="text" inputmode="decimal" placeholder="0.00" :disabled="busy || Boolean(stale)" :aria-invalid="!!discountError" aria-describedby="salary-discount-hint" />
                <small id="salary-discount-hint" aria-live="polite">{{ discountError || 'Deja el campo vacío para pagar el sueldo completo.' }}</small>
            </label>
            <details v-if="preview.leaves.length" class="mb-4">
                <summary>Permisos del período ({{ preview.leaves.length }})</summary>
                <ul class="divide-y divide-(--border)">
                    <li v-for="leave in preview.leaves" :key="leave.id" class="py-2 break-words">
                        {{ leave.reason }}
                        <small class="block">{{ payrollDate(leave.starts_at) }} {{ time(leave.starts_at) }} a {{ payrollDate(leave.ends_at) }} {{ time(leave.ends_at) }}</small>
                    </li>
                </ul>
            </details>
            <div v-if="net !== null" class="callout" aria-live="polite">
                <div>Neto a pagar<small v-if="discount > 0" class="block">Descuento: {{ money(discount) }}</small></div>
                <b>{{ money(net) }}</b>
            </div>
            <p v-if="stale" class="error" role="alert">Las condiciones de pago cambiaron. Cierra esta ventana y vuelve a iniciar el pago.</p>
            <p v-else-if="shiftChanged" class="error" role="alert">El turno de caja cambió. Cierra esta ventana y vuelve a iniciar el pago.</p>
            <template v-else-if="net !== null">
                <SplitPayment v-if="net > 0" :key="net" v-model="payments" :total="net" />
                <p v-else class="hint">El período quedará liquidado sin salida de dinero.</p>
            </template>
        </template>
        <template #foot>
            <footer class="modal-foot">
                <Button variant="outline" type="button" @click="emit('close')">Cancelar</Button>
                <Button type="button" :disabled="!ready" @click="confirm">{{ net === 0 ? 'Liquidar sin desembolso' : 'Confirmar pago' }}</Button>
            </footer>
        </template>
    </Modal>
</template>
