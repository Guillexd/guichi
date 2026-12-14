<script setup>
import { computed, ref } from "vue";
import { Pencil, Plus, Trash2 } from "lucide-vue-next";
import Button from "../../components/ui/Button.vue";
import Modal from "../../components/Modal.vue";
import { useWorkspace } from "../../shared/context";

const { state, repos, run, busy } = useWorkspace();
const emit = defineEmits(["products"]);
const form = ref(null), removingId = ref(null), destination = ref("");
const removing = computed(() => state.menuCategories.find((category) => category.id === removingId.value));
const destinations = computed(() => state.menuCategories.filter((category) => category.id !== removingId.value));
function open(category = null) {
    form.value = { id: category?.id, name: category?.name ?? "", position: category?.position ?? 100 };
}
async function save() {
    const { id, name, position } = form.value;
    if (await run(() => id ? repos.inventory.updateCategory(id, { name, position }) : repos.inventory.category({ name, position }), "Categoría guardada")) form.value = null;
}
async function remove() {
    if (!removing.value) return;
    const id = removing.value.id;
    if (await run(() => repos.inventory.deleteCategory(id, { destination_id: destination.value || null }), "Categoría eliminada")) removingId.value = null;
}
</script>

<template>
    <section class="panel" aria-labelledby="menu-category-title">
        <header class="panel-head flex-wrap">
            <div><h2 id="menu-category-title">Categorías de la carta</h2><p class="muted">Agrupa los productos y elige el orden en que aparecen en el salón.</p></div>
            <Button @click="open()"><Plus />Nueva categoría</Button>
        </header>
        <ul v-if="state.menuCategories.length" class="category-list">
            <li v-for="category in state.menuCategories" :key="category.id">
                <div><h3>{{ category.name }}</h3><small>Orden {{ category.position }} · {{ category.product_count }} {{ Number(category.product_count) === 1 ? 'producto' : 'productos' }}</small></div>
                <div class="action-row gap-2">
                    <Button variant="ghost" size="sm" @click="emit('products', category.id)">Ver productos</Button>
                    <Button variant="outline" size="sm" @click="open(category)"><Pencil />Editar</Button>
                    <Button variant="ghost" size="sm" @click="removingId = category.id; destination = ''"><Trash2 />Eliminar</Button>
                </div>
            </li>
        </ul>
        <p v-else class="empty">Crea una categoría para empezar a organizar la carta.</p>
    </section>
    <Modal v-if="form" :title="form.id ? 'Editar categoría' : 'Nueva categoría'" @close="form = null">
        <form @submit.prevent="save">
            <label>Nombre<input v-model.trim="form.name" required maxlength="50" placeholder="Ej.: Menú del día" /></label>
            <label>Orden en la carta<input v-model.number="form.position" type="number" inputmode="numeric" min="0" max="9999" required /></label>
            <p class="hint">Los números menores aparecen primero. Si coinciden, se ordenan por nombre.</p>
            <Button class="w-full" :disabled="busy">Guardar categoría</Button>
        </form>
    </Modal>
    <Modal v-if="removing" title="Eliminar categoría" :eyebrow="removing.name" @close="removingId = null">
        <form @submit.prevent="remove">
            <template v-if="Number(removing.product_count)">
                <p class="hint">Mueve los productos a otra categoría antes de eliminar esta. Sus recetas e historial se conservan.</p>
                <label>Categoría de destino<select v-model="destination" required><option value="">Seleccionar categoría</option><option v-for="category in destinations" :key="category.id" :value="category.id">{{ category.name }}</option></select></label>
                <p v-if="!destinations.length" class="hint">Crea otra categoría para poder mover estos productos.</p>
            </template>
            <p v-else class="hint">Esta categoría está vacía. Se quitará de la carta.</p>
            <div class="action-row justify-end">
                <Button type="button" variant="outline" @click="removingId = null">Cancelar</Button>
                <Button variant="destructive" :disabled="busy || (Number(removing.product_count) > 0 && !destination)">{{ Number(removing.product_count) ? 'Mover y eliminar' : 'Eliminar categoría' }}</Button>
            </div>
        </form>
    </Modal>
</template>
