<script setup lang="ts">
import { ref } from "vue";
import { History, Eye } from "lucide-vue-next";
import Modal from "../../components/Modal.vue";
import Button from "../../components/ui/Button.vue";
import { money, time } from "../../shared/format";
import { useWorkspace } from "../../shared/context";
import { entryKindLabels, methods } from "./register";

type Shift = {
    id: number;
    opened_at: string;
    closed_at: string;
    opening_cash: number;
    counted_cash: number;
    expected_cash: number;
    difference: number;
    opened_by: string | null;
    closed_by: string | null;
    sales: number;
    installments: number;
    income: number;
    expense: number;
    net: number;
};
type Detail = {
    shift: Shift;
    entries: {
        id: number;
        created_at: string;
        description: string;
        kind: string;
        payment_method: string | null;
        amount: number;
        payments: { method: string; amount: number }[];
    }[];
    net_by_method: Record<string, number>;
};
defineProps<{ history: Shift[] }>();
const { repos, tell } = useWorkspace();
const detail = ref<Detail | null>(null),
    loading = ref(false);
const label = (method: string) =>
    (methods as Record<string, string>)[method] || method;
const dateOf = (value: string) =>
    value
        ? `${value.slice(8, 10)}/${value.slice(5, 7)}/${value.slice(0, 4)}`
        : "—";
async function inspect(shift: Shift) {
    loading.value = true;
    try {
        detail.value = await repos.finance.shift(shift.id);
    } catch (e) {
        tell(e instanceof Error ? e.message : "No se pudo cargar el turno.", true);
    } finally {
        loading.value = false;
    }
}
</script>
<template>
    <section class="panel mb-5">
        <header class="panel-head">
            <div>
                <h2 class="flex items-center gap-2"><History :size="20" /> Cierres de turno</h2>
                <p class="muted">Consulta el conteo de efectivo y los movimientos de cada turno cerrado.</p>
            </div>
            <span class="pill">{{ history.length }}</span>
        </header>
        <div v-if="history.length" class="grid gap-3 p-4 sm:grid-cols-2">
            <article
                v-for="shift in history"
                :key="shift.id"
                class="rounded-xl border border-slate-200 bg-slate-50 p-4"
            >
                <div class="section-actions">
                    <div>
                        <b>Turno #{{ shift.id }}</b>
                        <small class="block"
                            >{{ dateOf(shift.opened_at) }} ·
                            {{ time(shift.opened_at) }} →
                            {{ time(shift.closed_at) }}</small
                        >
                    </div>
                    <Button
                        variant="outline"
                        size="sm"
                        :disabled="loading"
                        @click="inspect(shift)"
                        ><Eye :size="15" /> Ver movimientos</Button
                    >
                </div>
                <div class="action-row">
                    <span class="pill"
                        >Fondo {{ money(shift.opening_cash) }}</span
                    >
                    <span class="pill">Ventas {{ money(shift.sales) }}</span>
                    <span v-if="shift.installments" class="pill"
                        >Abonos {{ money(shift.installments) }}</span
                    >
                    <span v-if="shift.expense" class="pill"
                        >Egresos {{ money(shift.expense) }}</span
                    >
                    <span class="pill lista"
                        >Contado {{ money(shift.counted_cash) }}</span
                    >
                    <span
                        class="pill"
                        :class="shift.difference < 0 ? 'pendiente' : 'lista'"
                        >Diferencia {{ money(shift.difference) }}</span
                    >
                </div>
                <small class="muted block"
                    >Abrió {{ shift.opened_by || "—" }} · Cerró
                    {{ shift.closed_by || "—" }} · Esperado
                    {{ money(shift.expected_cash) }} · Neto
                    {{ money(shift.net) }}</small
                >
            </article>
        </div>
        <p v-else class="empty">
            Aún no hay cierres. Al cerrar un turno quedará guardado aquí con su
            arqueo, sin mezclarse con la caja abierta.
        </p>
    </section>
    <Modal
        v-if="detail"
        :title="`Turno #${detail.shift.id} · cerrado`"
        :eyebrow="`${dateOf(detail.shift.opened_at)} ${time(detail.shift.opened_at)} → ${time(detail.shift.closed_at)}`"
        @close="detail = null"
    >
        <div class="callout">
            Fondo {{ money(detail.shift.opening_cash) }} · Contado
            {{ money(detail.shift.counted_cash) }} · Esperado
            {{ money(detail.shift.expected_cash) }} · Diferencia
            {{ money(detail.shift.difference) }}
        </div>
        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th>Hora</th>
                        <th>Concepto</th>
                        <th>Tipo</th>
                        <th>Medio</th>
                        <th>Importe</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="e in detail.entries" :key="e.id">
                        <td>{{ time(e.created_at) }}</td>
                        <td>{{ e.description }}</td>
                        <td>{{ entryKindLabels[e.kind as keyof typeof entryKindLabels] || e.kind }}</td>
                        <td>
                            <template v-if="e.payments?.length"
                                ><small
                                    v-for="p in e.payments"
                                    :key="p.method"
                                    >{{ label(p.method) }} ·
                                    {{ money(Math.abs(p.amount)) }}</small
                                ></template
                            ><template v-else>{{
                                label(e.payment_method || "")
                            }}</template>
                        </td>
                        <td>
                            <b>{{ money(e.amount) }}</b>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p v-if="!detail.entries.length" class="empty">
            Este turno no tuvo movimientos.
        </p>
    </Modal>
</template>
