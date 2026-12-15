<script setup>
import { computed, ref } from "vue";
import { Plus, CalendarClock, Banknote, Check, Pencil, Search } from "lucide-vue-next";
import { money, roleLabels } from "../../shared/format";
import { useWorkspace } from "../../shared/context";
import Modal from "../../components/Modal.vue";
import Button from "../../components/ui/Button.vue";
import LifecycleActions from "../../components/LifecycleActions.vue";
import LifecycleDialog from "../../components/LifecycleDialog.vue";
import PayrollAgenda from "./PayrollAgenda.vue";
import PayrollHistory from "./PayrollHistory.vue";
import SalaryPaymentDialog from "./SalaryPaymentDialog.vue";
import { hasScheduledPay, payrollDate } from "./payroll";
const payee = ref(null);
const { state, user, admin, busy, repos, run, today, page, offline, refresh } = useWorkspace();
const payrollToday = computed(() => state.payroll?.today ?? today);
const historyEmployee = ref("");
const lastPayment = ref(null);
const confirmation = ref(null);
const editingLeave = ref(null);
const employeeFilter = ref("current");
const search = ref("");
const normalize = (value) => value.normalize("NFD").replace(/\p{M}/gu, "").toLowerCase();
const words = computed(() => normalize(search.value).split(/\s+/).filter(Boolean));
function matches(...values) {
    if (!words.value.length) return true;
    const text = normalize(values.join(" "));
    return words.value.every((word) => text.includes(word));
}
const matchingEmployees = computed(() => state.employees.filter((p) => matches(p.name, p.email)));
const profiles = computed(() => matchingEmployees.value.filter((p) => employeeFilter.value === "current" ? p.status !== "archived" : p.status === employeeFilter.value));
const leaves = computed(() => state.leaves.filter((leave) => matches(leave.name, leave.reason)));
const statuses = { active: "Activa", suspended: "Suspendida", archived: "De baja" };
const actions = { active: "Reactivar", suspended: "Suspender", archived: "Dar de baja" };
const tab = ref("Sueldos"),
    modal = ref(""),
    person = ref(null),
    form = ref({});
function open(mode, p = null) {
    editingLeave.value = null;
    modal.value = mode;
    person.value = p;
    form.value = {
        name: p?.name ?? "",
        email: p?.email ?? "",
        role: p?.role ?? "mesero",
        password: "",
        amount: p?.terms?.amount / 100 || "",
        frequency: p?.terms?.frequency || "semanal",
        due_on: hasScheduledPay(p ?? {}) ? p.terms.due_on : (p?.archived_on ?? payrollToday.value),
        starts_at: today + "T08:00",
        ends_at: today + "T17:00",
        reason: "",
    };
}
function editLeave(leave) {
    open("Editar permiso", { id: leave.user_id, name: leave.name });
    editingLeave.value = leave.id;
    form.value.starts_at = leave.starts_at.slice(0, 16).replace(" ", "T");
    form.value.ends_at = leave.ends_at.slice(0, 16).replace(" ", "T");
    form.value.reason = leave.reason;
}
function confirmStatus(person, status) {
    const descriptions = {
        active: "El empleado podrá volver a iniciar sesión con su rol actual.",
        suspended: "Se cerrará su acceso. Otro cocinero podrá continuar las comandas en preparación que tenía asignadas. Los pagos mantienen su calendario.",
        archived: "Se cerrará su acceso de forma definitiva. Se conservará su historial y se podrán registrar pagos pendientes hasta la fecha de baja.",
    };
    confirmation.value = { person, status, description: descriptions[status] };
}
async function applyStatus() {
    const { person, status } = confirmation.value;
    if (await run(() => repos.staff.status(person.id, status), "Estado de la cuenta actualizado")) confirmation.value = null;
}
async function save() {
    let command;
    const f = form.value;
    if (["Nuevo empleado", "Editar empleado"].includes(modal.value)) {
        const data = { name: f.name, email: f.email, role: f.role, ...(f.password ? { password: f.password } : {}) };
        command = () => person.value ? repos.staff.update(person.value.id, data) : repos.staff.create(data);
    } else if (modal.value === "Condiciones de pago") {
        command = () =>
            repos.staff.terms(person.value.id, {
                amount: Math.round(f.amount * 100),
                frequency: f.frequency,
                due_on: f.due_on,
            });
    } else {
        const data = { starts_at: f.starts_at, ends_at: f.ends_at, reason: f.reason };
        command = () => editingLeave.value ? repos.staff.updateLeave(person.value.id, editingLeave.value, data) : repos.staff.leave(person.value.id, data);
    }
    if (await run(command, "Cambios guardados")) modal.value = "";
}
function viewHistory(employee = "") {
    if (employee) search.value = "";
    historyEmployee.value = employee;
    tab.value = "Historial de pagos";
}
function pay(p) {
    payee.value = p;
}
function paid(result) {
    const person = payee.value;
    if (!person) return;
    payee.value = null;
    lastPayment.value = { employee: person.id, name: person.name, amount: result.net_amount, next: result.next_due_on };
}
</script>
<template>
    <section>
        <div class="page-title">
            <div>
                <h1>Equipo<span>.</span></h1>
                <p>
                    Organiza los pagos, los vencimientos y el tiempo libre del
                    equipo.
                </p>
            </div>
            <Button v-if="admin" @click="open('Nuevo empleado')"
                ><Plus />Nuevo empleado</Button
            >
        </div>
        <div class="chips mb-4" role="group" aria-label="Secciones de equipo">
            <button
                v-for="t in ['Sueldos', 'Historial de pagos', 'Empleados', 'Tiempo libre']"
                :key="t"
                :class="{ on: tab === t }"
                :aria-pressed="tab === t"
                @click="t === 'Historial de pagos' ? viewHistory() : (tab = t)"
            >
                {{ t }}
            </button>
        </div>
        <div class="search mb-4">
            <Search :size="17" aria-hidden="true" />
            <input
                v-model="search"
                type="search"
                maxlength="100"
                :placeholder="tab === 'Tiempo libre' ? 'Buscar por nombre o motivo' : 'Buscar por nombre o correo'"
                :aria-label="tab === 'Tiempo libre' ? 'Buscar permisos por nombre o motivo' : 'Buscar empleados por nombre o correo'"
            />
        </div>
        <div v-if="lastPayment && tab !== 'Historial de pagos'" class="payroll-banner payroll-confirmation">
            <p><strong><Check :size="16" />{{ lastPayment.amount === 0 ? 'Liquidado sin desembolso' : 'Pago registrado' }}: {{ lastPayment.name }} · {{ money(lastPayment.amount) }}</strong><br />
                {{ lastPayment.next ? `Próximo vencimiento: ${payrollDate(lastPayment.next)}.` : 'No quedan vencimientos programados hasta la fecha de baja.' }}
            </p>
            <Button size="sm" variant="outline" @click="viewHistory(lastPayment.employee)">Ver en historial</Button>
        </div>
        <div v-if="tab === 'Sueldos' && offline && state.payrollRevision === undefined" class="panel padded">
            <p class="error" role="alert">No se pudo cargar la agenda de sueldos.</p>
            <Button variant="outline" @click="refresh()">Reintentar</Button>
        </div>
        <PayrollAgenda
            v-else-if="tab === 'Sueldos'"
            :employees="matchingEmployees"
            :searching="words.length > 0"
            :today="payrollToday"
            :shift-open="!!state.register?.shift"
            :busy="busy || offline"
            :loading="state.payrollRevision === undefined"
            @pay="pay"
            @history="viewHistory"
            @employees="tab = 'Empleados'"
            @register="page = 'Caja'"
        />
        <PayrollHistory v-else-if="tab === 'Historial de pagos'" v-model="historyEmployee" :search="search.trim()" />
        <div v-else-if="tab === 'Empleados'">
            <p v-if="!admin" class="muted mb-3">La edición de cuentas y los cambios de acceso los realiza Administración.</p>
            <select v-model="employeeFilter" aria-label="Filtrar empleados por estado">
                <option value="current">Activos y suspendidos</option>
                <option value="active">Activos</option>
                <option value="suspended">Suspendidos</option>
                <option value="archived">Bajas</option>
            </select>
            <div v-if="profiles.length" class="team-grid">
            <article class="panel person" v-for="p in profiles" :key="p.id">
                <div class="person-head">
                    <div class="avatar">
                        {{
                            p.name
                                .split(" ")
                                .map((s) => s[0])
                                .slice(0, 2)
                                .join("")
                        }}
                    </div>
                    <div>
                        <h3>{{ p.name }}</h3>
                        <small>{{ roleLabels[p.role] }}</small>
                    </div>
                </div>
                <p>{{ p.email }}</p>
                <span class="pill" :class="p.status === 'active' ? 'servida' : p.status === 'suspended' ? 'pendiente' : 'anulada'">{{ statuses[p.status] }}</span>
                <small v-if="p.archived_on" class="ml-2">{{ payrollDate(p.archived_on) }}</small>
                <div class="term">
                    <template v-if="hasScheduledPay(p)"
                        ><b
                            >{{ money(p.terms.amount) }} ·
                            {{ p.terms.frequency }}</b
                        ><small
                            >Próximo vencimiento: {{ payrollDate(p.terms.due_on) }}</small
                        ></template
                    ><template v-else>{{ p.status === 'archived' ? 'Sin pagos programados hasta la baja' : 'Sin sueldo definido' }}</template>
                </div>
                <div class="action-row">
                    <Button
                        size="sm"
                        variant="outline"
                        @click="open('Condiciones de pago', p)"
                        ><Pencil />{{ p.status === 'archived' ? 'Pago final' : 'Sueldo' }}</Button
                     ><Button size="sm" variant="outline" @click="viewHistory(p.id)">Ver historial</Button><Button
                        size="sm"
                        variant="outline"
                        v-if="p.status !== 'archived'"
                        @click="open('Tiempo libre', p)"
                        ><CalendarClock />Permiso</Button
                    ><Button
                        v-if="hasScheduledPay(p)"
                        size="sm"
                        :disabled="
                            busy || offline ||
                            !state.register?.shift ||
                             p.terms.due_on > payrollToday
                        "
                        @click="pay(p)"
                        ><Banknote />Pagar</Button
                    >
                </div>
                <div v-if="admin && p.status !== 'archived'" class="action-row gap-2 mt-3 border-t border-(--border) pt-3">
                    <Button size="sm" variant="outline" @click="open('Editar empleado', p)"><Pencil />Editar cuenta</Button>
                    <LifecycleActions v-if="p.id !== user.id" final-archive :status="p.status" :disabled="busy" @change="confirmStatus(p, $event)" />
                </div>
            </article>
            </div>
            <p v-else class="empty">{{ words.length ? 'No hay empleados que coincidan con tu búsqueda y el estado seleccionado.' : 'No hay empleados con este estado.' }}</p>
        </div>
        <section v-else class="panel">
            <header class="panel-head">
                <div>
                    <h2>Tiempo libre</h2>
                    <p class="muted">Últimos 100 registros</p>
                </div>
            </header>
            <div v-if="leaves.length" class="table-scroll">
                <table>
                    <thead>
                        <tr>
                            <th>Empleado</th>
                            <th>Desde</th>
                            <th>Hasta</th>
                            <th>Motivo</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="l in leaves" :key="l.id">
                            <td>{{ l.name }}</td>
                            <td>{{ l.starts_at.slice(0, 16) }}</td>
                            <td>{{ l.ends_at.slice(0, 16) }}</td>
                            <td>{{ l.reason }}</td>
                            <td><Button size="sm" variant="outline" :disabled="busy || offline" @click="editLeave(l)"><Pencil />Editar permiso</Button></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-else class="empty">{{ words.length ? 'No hay permisos que coincidan con tu búsqueda.' : 'Sin registros por ahora.' }}</p>
        </section>
        <LifecycleDialog
            v-if="confirmation"
            :title="actions[confirmation.status]"
            :name="confirmation.person.name"
            :description="confirmation.description"
            :destructive="confirmation.status === 'archived'"
            :busy="busy"
            @close="confirmation = null"
            @confirm="applyStatus"
        />
        <SalaryPaymentDialog
            v-if="payee"
            :employee="payee"
            @close="payee = null"
            @paid="paid"
        />
        <Modal
            v-if="modal"
            :title="modal === 'Tiempo libre' ? 'Registrar permiso' : modal"
            :eyebrow="person?.name || 'Administración'"
            @close="modal = ''"
            ><form @submit.prevent="save">
                 <template v-if="modal === 'Nuevo empleado' || modal === 'Editar empleado'"
                    ><label>Nombre<input v-model="form.name" required /></label
                    ><label
                        >Correo<input
                            v-model="form.email"
                            type="email"
                            required /></label
                    ><label
                         >{{ person ? 'Nueva contraseña (opcional)' : 'Contraseña inicial' }}<input
                            v-model="form.password"
                            type="password"
                            minlength="12"
                            maxlength="72"
                             :required="!person"
                            autocomplete="new-password" /></label
                    ><label
                         >Rol<select v-model="form.role" :disabled="person?.id === user.id">
                             <option v-for="(label, role) in roleLabels" :key="role" :value="role">
                                 {{ label }}
                            </option>
                        </select></label
                    ></template
                ><template v-else-if="modal === 'Condiciones de pago'"
                    ><label
                        >Sueldo por período (S/)<input
                            v-model.number="form.amount"
                            type="number"
                            step="0.01"
                            min="0.01"
                            required /></label
                    ><label
                        >Frecuencia<select v-model="form.frequency">
                            <option
                                v-for="f in [
                                    'diario',
                                    'semanal',
                                    'quincenal',
                                    'mensual',
                                ]"
                            >
                                {{ f }}
                            </option>
                        </select></label
                    ><label
                        >Próximo vencimiento<input
                             v-model="form.due_on"
                             type="date"
                             :max="person?.archived_on || undefined"
                            required /></label></template
                ><template v-else
                    ><p class="hint">
                        Indica el intervalo completo del descanso, desde unas
                        horas hasta varios días.
                    </p>
                    <label
                        >Desde<input
                            type="datetime-local"
                            v-model="form.starts_at"
                            required /></label
                    ><label
                        >Hasta<input
                            type="datetime-local"
                            v-model="form.ends_at"
                            required /></label
                    ><label
                        >Motivo<input
                            v-model="form.reason"
                            required
                            maxlength="140" /></label></template
                ><Button class="w-full" :disabled="busy">Guardar</Button>
            </form></Modal
        >
    </section>
</template>
