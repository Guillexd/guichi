<script setup>
import { ref, computed } from "vue";
import {
    Package,
    Plus,
    Search,
    SlidersHorizontal,
    BookOpen,
    AlertTriangle,
} from "lucide-vue-next";
import { money } from "../../shared/format";
import { useWorkspace } from "../../shared/context";
import Button from "../../components/ui/Button.vue";
import Modal from "../../components/Modal.vue";
import ProductIcon from "../../components/ProductIcon.vue";
const { state, busy, run, repos } = useWorkspace();
const tab = ref("Existencias"),
    search = ref(""),
    modal = ref(""),
    form = ref({}),
    target = ref(null);
const rows = computed(() =>
    state.ingredients.filter((i) =>
        i.name.toLowerCase().includes(search.value.toLowerCase()),
    ),
);
const low = computed(
    () => state.ingredients.filter((i) => i.stock <= i.minimum).length,
);
function open(type, i) {
    target.value = i;
    form.value = {
        name: "",
        unit: "unid",
        minimum: 0,
        delta: 1,
        reason: "",
        category: "",
        price: "",
        recipe: [{ ingredient_id: "", quantity: 1 }],
    };
    modal.value = type;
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
    } else if (modal.value === "Nuevo insumo") {
        command = () =>
            repos.inventory.ingredient({
                name: f.name,
                unit: f.unit,
                minimum: f.minimum,
            });
    } else {
        command = () =>
            repos.inventory.product({
                name: f.name,
                category: f.category,
                price: Math.round(f.price * 100),
                recipe: f.recipe,
            });
    }
    if (await run(command, "Inventario actualizado")) modal.value = "";
}
</script>
<template>
    <section>
        <p class="eyebrow section-tag"><span /> Almacén y carta</p>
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
                        'Movimientos',
                    ]"
                    :class="{ on: t === tab }"
                    @click="tab = t"
                >
                    {{ t }}
                </button>
            </div>
            <Button
                v-if="tab !== 'Movimientos'"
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
        <section class="panel">
            <template v-if="tab === 'Existencias'"
                ><header class="panel-head">
                    <div>
                        <p class="eyebrow">
                            {{ state.ingredients.length }} insumos registrados
                        </p>
                        <h2>Stock disponible</h2>
                    </div>
                    <span class="pill" :class="low ? 'pendiente' : 'servida'"
                        >{{ low }} bajo mínimo</span
                    >
                </header>
                <div class="padded">
                    <div class="search">
                        <Search :size="17" /><input
                            v-model="search"
                            placeholder="Buscar insumo"
                            aria-label="Buscar insumo"
                        />
                    </div>
                </div>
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
                            <tr v-for="i in rows">
                                <td>
                                    <b>{{ i.name }}</b>
                                </td>
                                <td>
                                    <span
                                        class="pill"
                                        :class="
                                            i.stock <= i.minimum
                                                ? 'pendiente'
                                                : 'servida'
                                        "
                                        >{{ i.stock }} {{ i.unit }}</span
                                    >
                                </td>
                                <td>{{ i.minimum }} {{ i.unit }}</td>
                                <td>
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        @click="open('Ajustar stock', i)"
                                        ><SlidersHorizontal />Ajustar</Button
                                    >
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
                        <p class="eyebrow">Recetario</p>
                        <h2>Carta de la casa</h2>
                    </div>
                </header>
                <div class="recipe-grid">
                    <article v-for="p in state.products" class="recipe">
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
                        <span class="pill servida"
                            >{{ p.available }} porciones posibles</span
                        >
                    </article>
                </div></template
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
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="m in state.movements">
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
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p v-if="!state.movements.length" class="empty">
                    Todavía no hay movimientos.
                </p></template
            >
        </section>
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
                    ><template v-if="modal === 'Nuevo insumo'"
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
                        <p class="hint">
                            El insumo se crea en cero. Registra su primera
                            entrada con «Ajustar».
                        </p></template
                    ><template v-else
                        ><label
                            >Categoría<input
                                v-model="form.category"
                                required
                                placeholder="Ej.: Desayunos" /></label
                        ><label
                            >Precio (S/)<input
                                v-model.number="form.price"
                                type="number"
                                min="0.01"
                                step="0.01"
                                required
                        /></label>
                        <h3 class="subheading">Receta por porción</h3>
                        <div v-for="(r, n) in form.recipe" class="inline-form">
                            <label
                                >Insumo<select
                                    v-model="r.ingredient_id"
                                    required
                                >
                                    <option value="">Seleccionar</option>
                                    <option
                                        v-for="i in state.ingredients"
                                        :value="i.id"
                                    >
                                        {{ i.name }} ({{ i.unit }})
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
                        ></template
                    ></template
                ><Button class="w-full mt-4" :disabled="busy">Guardar</Button>
            </form></Modal
        >
    </section>
</template>
