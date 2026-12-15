<script setup>
import { ref, watch } from "vue";
import { ChevronLeft, ChevronRight, History } from "lucide-vue-next";
import Button from "../../components/ui/Button.vue";
import Modal from "../../components/Modal.vue";
import { useWorkspace } from "../../shared/context";
import { money, time } from "../../shared/format";
import { methods } from "../finance/register";
import { payrollDate, workDuration } from "./payroll";

const employee = defineModel({ required: true });
const props = defineProps({ search: { type: String, default: "" } });
const { state, repos } = useWorkspace();
const page = ref(1);
const request = ref(0);
const result = ref(null);
const loading = ref(true);
const error = ref("");
const detail = ref(null);

watch([employee, page, () => props.search, request, () => state.payrollRevision], ([person, number, search], previous, onCleanup) => {
    const searchChanged = previous?.length > 0 && search !== previous[2];
    if (previous?.length && (person !== previous[0] || searchChanged) && number !== 1) {
        page.value = 1;
        return;
    }
    let current = true;
    loading.value = true;
    error.value = "";
    const fetchPayments = async () => {
        try {
            const data = await repos.staff.history(person, number, search);
            if (current) result.value = data;
        } catch (e) {
            if (current) error.value = e.message;
        } finally {
            if (current) loading.value = false;
        }
    };
    let timer;
    onCleanup(() => {
        current = false;
        clearTimeout(timer);
    });
    if (searchChanged) timer = setTimeout(fetchPayments, 250);
    else fetchPayments();
}, { immediate: true });

function methodLabel(payment) {
    if (payment.amount === 0 && payment.adjustment) return "Sin desembolso";
    if (payment.parts.length) return payment.parts.map((part) => methods[part.method] || part.method).join(" + ");
    return methods[payment.payment_method] || (payment.payment_method === "mixto" ? "Mixto" : "Sin dato");
}
</script>

<template>
    <section class="panel payroll-panel" aria-labelledby="salary-history">
        <header class="panel-head flex-wrap">
            <div>
                <h2 id="salary-history">Historial de sueldos</h2>
                <p class="muted">Pagos registrados en caja, del más reciente al más antiguo.</p>
            </div>
            <label class="mb-0">
                Empleado
                <select v-model="employee">
                    <option value="">Todos los empleados</option>
                    <option v-for="person in state.employees" :key="person.id" :value="person.id">{{ person.name }}</option>
                </select>
            </label>
        </header>
        <p v-if="loading" class="empty" role="status">Cargando pagos…</p>
        <div v-else-if="error" class="padded">
            <p class="error" role="alert">{{ error }}</p>
            <Button variant="outline" @click="request++">Reintentar</Button>
        </div>
        <ul v-else-if="result?.payments.length" class="payroll-list" aria-label="Pagos registrados">
            <li v-for="payment in result.payments" :key="payment.id" class="payroll-row payroll-history-row">
                <div>
                    <strong>{{ payment.employee }}</strong>
                    <small class="block">Vencimiento: {{ payrollDate(payment.due_on) }}</small>
                </div>
                <div>
                    <span>{{ payrollDate(payment.paid_at) }}</span>
                    <small class="block">{{ methodLabel(payment) }}</small>
                </div>
                <div><strong class="tabular-nums">{{ money(payment.amount) }}</strong><small v-if="payment.adjustment" class="block">Con descuento</small></div>
                <div class="payroll-row-actions">
                    <Button size="sm" variant="outline" @click="detail = payment">Ver detalle</Button>
                </div>
            </li>
        </ul>
        <div v-else class="empty">
            <History :size="22" />
            <h3>{{ search ? 'No hay pagos que coincidan con tu búsqueda' : 'Sin pagos registrados' }}</h3>
            <p v-if="!search">{{ employee ? 'Este empleado aún no tiene pagos en el historial.' : 'Los sueldos aparecerán aquí después de registrarlos en caja.' }}</p>
        </div>
        <footer v-if="page > 1 || result?.has_more" class="payroll-pagination">
            <Button variant="outline" size="sm" :disabled="loading || page === 1" @click="page--"><ChevronLeft />Anterior</Button>
            <span class="muted">Página {{ page }}</span>
            <Button variant="outline" size="sm" :disabled="loading || !!error || !result?.has_more" @click="page++">Siguiente<ChevronRight /></Button>
        </footer>
        <Modal v-if="detail" title="Detalle del pago" @close="detail = null">
            <div class="pay-hero">
                <span>{{ detail.employee }}</span>
                <div><small>Neto pagado</small><strong>{{ money(detail.amount) }}</strong></div>
            </div>
            <dl class="payroll-detail">
                <template v-if="detail.adjustment">
                    <div><dt>Sueldo base</dt><dd>{{ money(detail.adjustment.gross_amount) }}</dd></div>
                    <div><dt>Descuento</dt><dd>{{ money(detail.adjustment.discount_amount) }}</dd></div>
                    <div><dt>Período del descuento</dt><dd>{{ payrollDate(detail.adjustment.period_start) }} al {{ payrollDate(detail.adjustment.period_end) }}</dd></div>
                    <div v-if="detail.adjustment.scheduled_minutes"><dt>Horas programadas</dt><dd>{{ workDuration(detail.adjustment.scheduled_minutes) }}</dd></div>
                    <div v-if="detail.adjustment.leaves.length"><dt>Permisos descontados</dt><dd><ul><li v-for="leave in detail.adjustment.leaves" :key="leave.id">{{ payrollDate(leave.starts_at) }} · {{ leave.reason }} · {{ workDuration(leave.minutes) }}</li></ul></dd></div>
                </template>
                <div><dt>Período con vencimiento</dt><dd>{{ payrollDate(detail.due_on) }}</dd></div>
                <div><dt>Registrado el</dt><dd>{{ payrollDate(detail.paid_at) }} {{ time(detail.paid_at) }}</dd></div>
                <div><dt>Registrado por</dt><dd>{{ detail.registered_by }}</dd></div>
                <div><dt>Turno de caja</dt><dd>{{ detail.shift_id ? `#${detail.shift_id}` : 'Sin turno asociado' }}</dd></div>
                <div><dt>Movimiento</dt><dd>#{{ detail.id }}</dd></div>
                <div>
                    <dt>Medios de pago</dt>
                    <dd>
                        <ul v-if="detail.parts.length">
                            <li v-for="part in detail.parts" :key="part.method">{{ methods[part.method] || part.method }} · {{ money(part.amount) }}</li>
                        </ul>
                        <template v-else>{{ methodLabel(detail) }}</template>
                    </dd>
                </div>
            </dl>
        </Modal>
    </section>
</template>
