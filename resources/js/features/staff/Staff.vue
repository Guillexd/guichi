<script setup>
import { ref } from "vue";
import { Users, Plus, CalendarClock, Banknote, Pencil } from "lucide-vue-next";
import { money } from "../../shared/format";
import { useWorkspace } from "../../shared/context";
import Modal from "../../components/Modal.vue";
import Button from "../../components/ui/Button.vue";
import SplitPayment from "../finance/SplitPayment.vue";
import { sumParts } from "../finance/payments";
const payee = ref(null),
    payments = ref([]),
    shiftId = ref(null);
const { state, admin, busy, repos, run, today } = useWorkspace();
const tab = ref("Empleados"),
    modal = ref(""),
    person = ref(null),
    form = ref({});
function open(mode, p = null) {
    modal.value = mode;
    person.value = p;
    form.value = {
        name: "",
        email: "",
        role: "mesero",
        password: "",
        amount: p?.terms?.amount / 100 || "",
        frequency: p?.terms?.frequency || "semanal",
        due_on: p?.terms?.due_on || today,
        starts_at: today + "T08:00",
        ends_at: today + "T17:00",
        reason: "",
    };
}
async function save() {
    let command;
    const f = form.value;
    if (modal.value === "Nuevo empleado") {
        command = () =>
            repos.staff.create({
                name: f.name,
                email: f.email,
                password: f.password,
                role: f.role,
            });
    } else if (modal.value === "Condiciones de pago") {
        command = () =>
            repos.staff.terms(person.value.id, {
                amount: Math.round(f.amount * 100),
                frequency: f.frequency,
                due_on: f.due_on,
            });
    } else {
        command = () =>
            repos.staff.leave(person.value.id, {
                starts_at: f.starts_at,
                ends_at: f.ends_at,
                reason: f.reason,
            });
    }
    if (await run(command, "Cambios guardados")) modal.value = "";
}
async function pay(p) {
    payee.value = p;
    shiftId.value = state.register?.shift?.id;
    payments.value = [];
}
async function submitPay() {
    if (
        await run(
            () =>
                repos.staff.pay(payee.value, {
                    shift_id: shiftId.value,
                    payments: payments.value,
                }),
            "Sueldo pagado y registrado en caja",
        )
    )
        payee.value = null;
}
</script>
<template>
    <section>
        <p class="eyebrow section-tag"><span /> Gestión de personal</p>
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
        <div class="chips">
            <button
                v-for="t in ['Empleados', 'Tiempo libre', 'Pagos realizados']"
                :class="{ on: tab === t }"
                @click="tab = t"
            >
                {{ t }}
            </button>
        </div>
        <div class="team-grid" v-if="tab === 'Empleados'">
            <article class="panel person" v-for="p in state.employees">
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
                        <small class="capitalize">{{ p.role }}</small>
                    </div>
                </div>
                <p>{{ p.email }}</p>
                <div class="term">
                    <template v-if="p.terms"
                        ><b
                            >{{ money(p.terms.amount) }} ·
                            {{ p.terms.frequency }}</b
                        ><small
                            >Próximo pago: {{ p.terms.due_on }}</small
                        ></template
                    ><template v-else>Sin sueldo definido</template>
                </div>
                <div class="action-row">
                    <Button
                        size="sm"
                        variant="outline"
                        @click="open('Condiciones de pago', p)"
                        ><Pencil />Sueldo</Button
                    ><Button
                        size="sm"
                        variant="outline"
                        @click="open('Tiempo libre', p)"
                        ><CalendarClock />Permiso</Button
                    ><Button
                        v-if="p.terms"
                        size="sm"
                        :disabled="
                            busy ||
                            !state.register?.shift ||
                            p.terms.due_on > today
                        "
                        @click="pay(p)"
                        ><Banknote />Pagar</Button
                    >
                </div>
            </article>
        </div>
        <section v-else class="panel">
            <header class="panel-head">
                <div>
                    <p class="eyebrow">Últimos 100 registros</p>
                    <h2>{{ tab }}</h2>
                </div>
            </header>
            <div class="table-scroll">
                <table v-if="tab === 'Tiempo libre'">
                    <thead>
                        <tr>
                            <th>Empleado</th>
                            <th>Desde</th>
                            <th>Hasta</th>
                            <th>Motivo</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="l in state.leaves">
                            <td>{{ l.name }}</td>
                            <td>{{ l.starts_at.slice(0, 16) }}</td>
                            <td>{{ l.ends_at.slice(0, 16) }}</td>
                            <td>{{ l.reason }}</td>
                        </tr>
                    </tbody>
                </table>
                <table v-else>
                    <thead>
                        <tr>
                            <th>Empleado</th>
                            <th>Vencimiento</th>
                            <th>Pagado el</th>
                            <th>Importe</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="p in state.payments">
                            <td>{{ p.name }}</td>
                            <td>{{ p.pay_date }}</td>
                            <td>{{ p.created_at }}</td>
                            <td>{{ money(-p.amount) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p
                v-if="
                    !(tab === 'Tiempo libre' ? state.leaves : state.payments)
                        .length
                "
                class="empty"
            >
                Sin registros por ahora.
            </p>
        </section>
        <p v-if="!state.register?.shift" class="hint mt-3">
            Abre caja para registrar pagos de sueldos.
        </p>
        <Modal
            v-if="payee"
            title="Pagar sueldo"
            :eyebrow="payee.name"
            @close="payee = null"
            ><p class="callout">
                Vence {{ payee.terms.due_on }}
                <b>{{ money(payee.terms.amount) }}</b>
            </p>
            <SplitPayment
                v-model="payments"
                :total="payee.terms.amount"
            /><Button
                class="w-full"
                :disabled="
                    busy ||
                    shiftId !== state.register?.shift?.id ||
                    sumParts(payments) !== payee.terms.amount
                "
                @click="submitPay"
                >Confirmar pago</Button
            ></Modal
        >
        <Modal
            v-if="modal"
            :title="modal"
            :eyebrow="person?.name || 'Administración'"
            @close="modal = ''"
            ><form @submit.prevent="save">
                <template v-if="modal === 'Nuevo empleado'"
                    ><label>Nombre<input v-model="form.name" required /></label
                    ><label
                        >Correo<input
                            v-model="form.email"
                            type="email"
                            required /></label
                    ><label
                        >Contraseña inicial<input
                            v-model="form.password"
                            type="password"
                            minlength="12"
                            maxlength="72"
                            required
                            autocomplete="new-password" /></label
                    ><label
                        >Rol<select v-model="form.role">
                            <option
                                v-for="r in [
                                    'mesero',
                                    'cocinero',
                                    'gerente',
                                    'administrador',
                                ]"
                            >
                                {{ r }}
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
