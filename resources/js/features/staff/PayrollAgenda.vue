<script setup>
import { computed } from "vue";
import { Banknote, CalendarClock, History } from "lucide-vue-next";
import Button from "../../components/ui/Button.vue";
import { money } from "../../shared/format";
import { payrollAgenda, payrollDate } from "./payroll";

const props = defineProps({
    employees: { type: Array, required: true },
    today: { type: String, required: true },
    shiftOpen: Boolean,
    busy: Boolean,
    loading: Boolean,
    searching: Boolean,
});
const emit = defineEmits(["pay", "history", "employees", "register"]);
const agenda = computed(() => payrollAgenda(props.employees, props.today));
</script>

<template>
    <section class="panel payroll-panel" aria-labelledby="salary-agenda">
        <header class="panel-head flex-wrap">
            <div>
                <h2 id="salary-agenda">Agenda de sueldos</h2>
                <p class="muted">{{ searching ? 'Vencimientos que coinciden con tu búsqueda.' : 'Próximo período por empleado, ordenado por fecha.' }}</p>
            </div>
            <Button variant="outline" @click="emit('history')"><History />Historial</Button>
        </header>
        <p v-if="loading" class="empty" role="status">Cargando agenda…</p>
        <template v-else>
            <dl class="payroll-summary">
                <div><dt>Vencidos</dt><dd>{{ agenda.overdue }}</dd></div>
                <div><dt>Vencen hoy</dt><dd>{{ agenda.dueToday }}</dd></div>
                <div><dt>Próximos</dt><dd>{{ agenda.upcoming }}</dd></div>
                <div><dt>A pagar ahora</dt><dd>{{ money(agenda.dueTotal) }}</dd></div>
            </dl>
            <div v-if="agenda.overdue + agenda.dueToday && !shiftOpen" class="payroll-banner">
                <p><strong>Caja cerrada.</strong> Abre un turno para registrar los pagos.</p>
                <Button variant="outline" size="sm" @click="emit('register')">Ir a Caja</Button>
            </div>
            <ul v-if="agenda.expected.length" class="payroll-list" aria-label="Vencimientos por empleado">
                <li v-for="person in agenda.expected" :key="person.id" class="payroll-row payroll-agenda-row">
                    <div>
                        <strong>{{ person.name }}</strong>
                        <small class="block capitalize">{{ person.terms.frequency }}</small>
                    </div>
                    <div>
                        <span class="pill" :class="person.terms.due_on < today ? 'pendiente' : person.terms.due_on === today ? 'preparando' : ''">
                            {{ person.terms.due_on < today ? 'Vencido' : person.terms.due_on === today ? 'Vence hoy' : 'Próximo' }}
                        </span>
                        <small class="block mt-1"><time :datetime="person.terms.due_on">{{ payrollDate(person.terms.due_on) }}</time></small>
                    </div>
                    <strong class="tabular-nums">{{ money(person.terms.amount) }}</strong>
                    <div class="payroll-row-actions">
                        <Button size="sm" variant="outline" @click="emit('history', person.id)">Ver historial</Button>
                        <Button
                            v-if="person.terms.due_on <= today"
                            size="sm"
                            :disabled="busy || !shiftOpen"
                            @click="emit('pay', person)"
                        ><Banknote />Pagar</Button>
                    </div>
                </li>
            </ul>
            <div v-else class="empty">
                <CalendarClock :size="22" />
                <h3>{{ searching ? 'No hay sueldos que coincidan con tu búsqueda' : 'No hay sueldos programados' }}</h3>
                <template v-if="!searching">
                    <p>Define el importe, la frecuencia y el próximo vencimiento en la ficha de cada empleado.</p>
                    <Button class="mt-3" variant="outline" @click="emit('employees')">Ver empleados</Button>
                </template>
            </div>
        </template>
    </section>
</template>
