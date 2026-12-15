<script setup>
import { ref, computed } from "vue";
import {
    Package,
    Plus,
    Search,
    SlidersHorizontal,
    Pencil,
} from "lucide-vue-next";
import { money } from "../../shared/format";
import { useWorkspace } from "../../shared/context";
import Button from "../../components/ui/Button.vue";
import Modal from "../../components/Modal.vue";
import ProductIcon from "../../components/ProductIcon.vue";
import LifecycleActions from "../../components/LifecycleActions.vue";
import LifecycleDialog from "../../components/LifecycleDialog.vue";
import CategoryManagement from "./CategoryManagement.vue";
const { state, busy, run, repos } = useWorkspace();
const tab = ref("Existencias"),
    search = ref(""),
    statusFilter = ref("current"),
    categoryFilter = ref(""),
    modal = ref(""),
    form = ref({}),
    target = ref(null);
const confirmation = ref(null);
const statuses = { active: "Activo", suspended: "Suspendido", archived: "Archivado" };
const titles = { active: "Reactivar", suspended: "Suspender", archived: "Archivar" };
const rows = computed(() => (tab.value === "Existencias" ? state.ingredients : state.products).filter((record) => (
    (statusFilter.value === "current" ? record.status !== "archived" : record.status === statusFilter.value) &&
    (tab.value !== "Carta y recetas" || !categoryFilter.value || record.category_id === categoryFilter.value) &&
    `${record.name} ${record.category ?? ""}`.toLocaleLowerCase().includes(search.value.trim().toLocaleLowerCase())
)));
const low = computed(
    () => state.ingredients.filter((i) => i.status === "active" && i.stock <= i.minimum).length,
);
const ingredientForm = computed(() => ["Nuevo insumo", "Editar insumo"].includes(modal.value));
const recipeInUse = computed(() => modal.value === "Editar producto" && state.tickets.some((ticket) =>
    ticket.status === "pendiente" && ticket.items.some((item) => item.product_id === target.value?.id),
));
function open(type, i) {
    target.value = i;
    form.value = {
        name: i?.name ?? "",
        unit: i?.unit ?? "unid",
        minimum: i?.minimum ?? 0,
        delta: 1,
        reason: "",
        category_id: i?.category_id ?? state.menuCategories.find((category) => category.name === i?.category)?.id ?? categoryFilter.value,
        price: i?.price ? i.price / 100 : "",
        recipe: i?.recipe?.length ? i.recipe.map(({ ingredient_id, quantity }) => ({ ingredient_id, quantity })) : [{ ingredient_id: "", quantity: 1 }],
    };
    modal.value = type;
}
function canAdjustMovement(movement) {
    return state.ingredients.some((ingredient) => ingredient.id === movement.ingredient_id && ingredient.status !== "archived");
}
function adjustMovement(movement) {
    const ingredient = state.ingredients.find((item) => item.id === movement.ingredient_id);
    if (!ingredient || !canAdjustMovement(movement)) return;
    open("Ajustar stock", ingredient);
    form.value.delta = "";
    form.value.reason = `Corrección del movimiento #${movement.id}`;
}
function changeStatus(record, status, kind) {
    const descriptions = kind === "ingredient" ? {
        active: "El insumo se podrá usar nuevamente en las recetas de productos activos.",
        suspended: "Los platos que lo usan dejarán de admitir nuevas porciones. El stock y los movimientos siguen disponibles.",
        archived: "El insumo quedará en Archivados. Debe tener stock en cero y no tener comandas pendientes que puedan devolverlo.",
    } : {
        active: "Volverá a aparecer en la carta del salón. Todos los insumos de la receta deben estar activos.",
        suspended: "Se retira de la carta sin afectar las comandas que ya lo incluyen. Podrás volver a publicarlo.",
        archived: "Se retira de la carta y pasa a Archivados. Las comandas, las ventas y las notas conservan el producto.",
    };
    confirmation.value = { record, status, kind, description: descriptions[status] };
}
async function applyStatus() {
    const { record, status, kind } = confirmation.value;
    if (await run(() => repos.inventory[`${kind}Status`](record.id, status), "Estado actualizado")) confirmation.value = null;
}
async function save() {
    const f = form.value;
    let command;
    if (modal.value === "Ajustar stock") {
        command = () =>
            repos.inventory.adjust(target.value.id, {
                delta: f.delta,
                reason: f.reason,
            });
    } else if (ingredientForm.value) {
        const data = { name: f.name, unit: f.unit, minimum: f.minimum };
        command = () => target.value ? repos.inventory.updateIngredient(target.value.id, data) : repos.inventory.ingredient(data);
    } else {
        const data = { name: f.name, category_id: f.category_id, price: Math.round(f.price * 100), recipe: f.recipe };
        command = () => target.value ? repos.inventory.updateProduct(target.value.id, data) : repos.inventory.product(data);
    }
    if (await run(command, "Inventario actualizado")) modal.value = "";
}
</script>
<template>
    <section>
        <div class="page-title">
            <div>
                <h1>Insumos<span>.</span></h1>
                <p>
                    Controla las existencias, las porciones disponibles y el
                    consumo por comanda.
                </p>
            </div>
            <div class="page-stamp"><Package /> ALMACÉN</div>
        </div>
        <div class="section-actions">
            <div class="chips">
                <button
                    v-for="t in [
                        'Existencias',
                        'Carta y recetas',
                        'Categorías',
                        'Movimientos',
                    ]"
                    :key="t"
                    :class="{ on: t === tab }"
                    :aria-pressed="tab === t"
                    @click="tab = t; search = ''; statusFilter = 'current'; categoryFilter = ''"
                >
                    {{ t }}
                </button>
            </div>
            <Button
                v-if="tab === 'Existencias' || tab === 'Carta y recetas'"
                @click="
                    open(
                        tab === 'Existencias'
                            ? 'Nuevo insumo'
                            : 'Nuevo producto',
                    )
                "
                ><Plus />{{
                    tab === "Existencias" ? "Nuevo insumo" : "Nuevo producto"
                }}</Button
            >
        </div>
        <div v-if="tab === 'Existencias' || tab === 'Carta y recetas'" class="flex flex-wrap items-center gap-3 mb-4">
            <div class="search grow basis-60">
                <Search :size="17" />
                <input v-model="search" :placeholder="tab === 'Existencias' ? 'Buscar insumo' : 'Buscar producto o categoría'" aria-label="Buscar en inventario" />
            </div>
            <select v-model="statusFilter" aria-label="Filtrar por estado">
                <option value="current">Activos y suspendidos</option>
                <option value="active">Activos</option>
                <option value="suspended">Suspendidos</option>
                <option value="archived">Archivados</option>
            </select>
            <select v-if="tab === 'Carta y recetas'" v-model="categoryFilter" aria-label="Filtrar por categoría">
                <option value="">Todas las categorías</option>
                <option v-for="category in state.menuCategories" :key="category.id" :value="category.id">{{ category.name }}</option>
            </select>
        </div>
        <CategoryManagement v-if="tab === 'Categorías'" @products="tab = 'Carta y recetas'; categoryFilter = $event" />
        <section v-else class="panel">
            <template v-if="tab === 'Existencias'"
                ><header class="panel-head">
                    <div>
                        <h2>Stock disponible</h2>
                        <p class="muted">
                            {{ state.ingredients.length }} insumos registrados
                        </p>
                    </div>
                    <span class="pill" :class="low ? 'pendiente' : 'servida'"
                        >{{ low }} bajo mínimo</span
                    >
                </header>
                <div class="table-scroll">
                    <table>
                        <thead>
                            <tr>
                                <th>Insumo</th>
                                <th>Disponible</th>
                                <th>Mínimo</th>
                                <th>Acción</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="i in rows" :key="i.id">
                                <td>
                                    <b>{{ i.name }}</b>
                                    <small>{{ statuses[i.status] }}</small>
                                </td>
                                <td>
                                    <span
                                        class="pill"
                                        :class="
                                            i.status === 'active' && i.stock <= i.minimum
                                                ? 'pendiente'
                                                : 'servida'
                                        "
                                        >{{ i.stock }} {{ i.unit }}</span
                                    >
                                </td>
                                <td>{{ i.minimum }} {{ i.unit }}</td>
                                <td>
                                    <div class="action-row gap-2">
                                        <Button variant="outline" size="sm" @click="open('Editar insumo', i)"><Pencil />Editar</Button>
                                        <Button v-if="i.status !== 'archived'" variant="outline" size="sm" @click="open('Ajustar stock', i)"><SlidersHorizontal />Ajustar</Button>
                                        <LifecycleActions :status="i.status" :disabled="busy" @change="changeStatus(i, $event, 'ingredient')" />
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p v-if="!rows.length" class="empty">
                    No se encontraron insumos.
                </p></template
            ><template v-else-if="tab === 'Carta y recetas'"
                ><header class="panel-head">
                    <div>
                        <h2>Carta de la casa</h2>
                    </div>
                </header>
                <div v-if="rows.length" class="recipe-grid">
                    <article v-for="p in rows" :key="p.id" class="recipe">
                        <small class="eyebrow">{{ p.category }}</small>
                        <h3><ProductIcon :product="p" /> {{ p.name }}</h3>
                        <b>{{ money(p.price) }}</b>
                        <p>
                            {{
                                p.recipe
                                    .map(
                                        (r) =>
                                            `${r.quantity} ${r.unit} ${r.name}`,
                                    )
                                    .join(" · ")
                            }}
                        </p>
                        <span class="pill" :class="p.orderable ? 'servida' : 'pendiente'">
                            {{ p.status !== 'active' ? statuses[p.status] : !p.recipeReady ? 'Insumos fuera de uso' : `${p.available} porciones posibles` }}
                        </span>
                        <div class="action-row gap-2 mt-3">
                            <Button variant="outline" size="sm" @click="open('Editar producto', p)"><Pencil />Editar receta</Button>
                            <LifecycleActions :status="p.status" :disabled="busy" @change="changeStatus(p, $event, 'product')" />
                        </div>
                    </article>
                </div>
                <p v-else class="empty">No se encontraron productos.</p></template
            ><template v-else
                ><header class="panel-head">
                    <div>
                        <p class="eyebrow">Últimos 50 registros</p>
                        <h2>Historial de stock</h2>
                    </div>
                </header>
                <div class="table-scroll">
                    <table>
                        <thead>
                            <tr>
                                <th>Fecha</th>
                                <th>Insumo</th>
                                <th>Cambio</th>
                                <th>Motivo / responsable</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="m in state.movements" :key="m.id">
                                <td>{{ m.created_at }}</td>
                                <td>{{ m.name }}</td>
                                <td>
                                    <b
                                        >{{ m.delta > 0 ? "+" : ""
                                        }}{{ m.delta }} {{ m.unit }}</b
                                    >
                                </td>
                                <td>
                                    {{ m.reason }}<small>{{ m.actor }}</small>
                                </td>
                                <td><Button v-if="canAdjustMovement(m)" size="sm" variant="outline" :disabled="busy" @click="adjustMovement(m)"><SlidersHorizontal />Ajustar stock</Button></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p v-if="!state.movements.length" class="empty">
                    Todavía no hay movimientos.
                </p></template
            >
        </section>
        <LifecycleDialog
            v-if="confirmation"
            :title="titles[confirmation.status]"
            :name="confirmation.record.name"
            :description="confirmation.description"
            :destructive="confirmation.status === 'archived'"
            :busy="busy"
            @close="confirmation = null"
            @confirm="applyStatus"
        />
        <Modal
            v-if="modal"
            :title="modal"
            :eyebrow="target?.name || 'Almacén y carta'"
            @close="modal = ''"
            ><form @submit.prevent="save">
                <template v-if="modal === 'Ajustar stock'"
                    ><p class="hint">
                        Disponible: {{ target.stock }} {{ target.unit }}. Usa un
                        número positivo para entradas o negativo para salidas.
                    </p>
                    <label
                        >Cantidad del ajuste<input
                            v-model.number="form.delta"
                            type="number"
                            step="1"
                            required /></label
                    ><label
                        >Motivo<input
                            v-model="form.reason"
                            required
                            maxlength="140"
                            placeholder="Compra, merma, corrección…" /></label></template
                ><template v-else
                    ><label
                        >Nombre<input
                            v-model="form.name"
                            maxlength="70"
                            required /></label
                     ><template v-if="ingredientForm"
                        ><label
                            >Unidad<select v-model="form.unit">
                                <option value="unid">Unidades</option>
                                <option value="g">Gramos</option>
                                <option value="ml">Mililitros</option>
                            </select></label
                        ><label
                            >Stock mínimo<input
                                v-model.number="form.minimum"
                                type="number"
                                min="0"
                                required
                        /></label>
                         <p class="hint">{{ target ? 'La unidad solo se puede cambiar si el insumo no tiene stock, movimientos ni recetas.' : 'El insumo se crea en cero. Registra su primera entrada con «Ajustar».' }}</p></template
                    ><template v-else
                        ><label
                             >Categoría<select v-model="form.category_id" required>
                                 <option value="">Seleccionar categoría</option>
                                 <option v-for="category in state.menuCategories" :key="category.id" :value="category.id">{{ category.name }}</option>
                             </select></label
                        ><label
                            >Precio (S/)<input
                                v-model.number="form.price"
                                type="number"
                                min="0.01"
                                step="0.01"
                                required
                        /></label>
                         <h3 class="subheading">Receta por porción</h3>
                         <p v-if="recipeInUse" class="hint">Puedes guardar el nombre, la categoría y el precio. La receta se libera cuando ya no está en comandas pendientes.</p>
                         <fieldset :disabled="recipeInUse">
                         <div v-for="(r, n) in form.recipe" :key="n" class="inline-form">
                            <label
                                >Insumo<select
                                    v-model="r.ingredient_id"
                                    required
                                >
                                    <option value="">Seleccionar</option>
                                    <option
                                         v-for="i in state.ingredients"
                                         :key="i.id"
                                         :value="i.id"
                                         :disabled="i.status !== 'active' && i.id !== r.ingredient_id"
                                     >
                                         {{ i.name }} ({{ i.unit }}){{ i.status !== 'active' ? ' · ' + statuses[i.status] : '' }}
                                    </option>
                                </select></label
                            ><label
                                >Cantidad<input
                                    type="number"
                                    min="1"
                                    v-model.number="r.quantity"
                                    required /></label
                            ><button
                                type="button"
                                aria-label="Quitar insumo"
                                v-if="form.recipe.length > 1"
                                @click="form.recipe.splice(n, 1)"
                            >
                                ✕
                            </button>
                        </div>
                        <Button
                            variant="outline"
                            type="button"
                            size="sm"
                            @click="
                                form.recipe.push({
                                    ingredient_id: '',
                                    quantity: 1,
                                })
                            "
                            ><Plus />Otro insumo</Button
                         >
                         </fieldset></template
                    ></template
                ><Button class="w-full mt-4" :disabled="busy">Guardar</Button>
            </form></Modal
        >
    </section>
</template>
