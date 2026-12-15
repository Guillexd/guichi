<script setup>
import { ref } from "vue";
import { useWorkspace } from "../../shared/context";
import Modal from "../../components/Modal.vue";
import Button from "../../components/ui/Button.vue";
const { repos, state, run, busy } = useWorkspace(),
    emit = defineEmits(["close"]);
const { table } = defineProps({ table: Object });
const form = ref({
    number: table?.number ?? 1 + Math.max(0, ...state.tables.map((t) => t.number)),
    seats: table?.seats ?? 4,
    zone: table?.zone ?? "Salón",
});
async function save() {
    const command = () => table ? repos.floor.update(table.id, form.value) : repos.floor.add(form.value);
    if (await run(command, table ? "Mesa actualizada" : "Mesa agregada al plano"))
        emit("close");
}
</script>
<template>
    <Modal
        :title="table ? 'Editar mesa' : 'Nueva mesa'"
        eyebrow="Administración del salón"
        @close="emit('close')"
        ><form @submit.prevent="save">
            <label
                >Número<input
                    type="number"
                    v-model.number="form.number"
                    min="1"
                    max="9999"
             required /></label
            ><label
                >Plazas<input
                    type="number"
                    min="1"
                    max="100"
                    required
                    v-model.number="form.seats" /></label
            ><label
                >Zona<input
                    v-model.trim="form.zone"
                    maxlength="60"
                    required /></label
             ><Button :disabled="busy">{{ table ? 'Guardar cambios' : 'Crear mesa' }}</Button>
        </form></Modal
    >
</template>
