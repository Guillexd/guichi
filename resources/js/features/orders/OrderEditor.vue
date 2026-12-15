<script setup>
import { ref, computed, watch } from "vue";
import { Search, Plus, Minus, Send, ShoppingBag } from "lucide-vue-next";
import { money, tablesLabel } from "../../shared/format";
import { useWorkspace } from "../../shared/context";
import Modal from "../../components/Modal.vue";
import Button from "../../components/ui/Button.vue";
import ProductIcon from "../../components/ProductIcon.vue";
import { ToggleGroupRoot, ToggleGroupItem } from "reka-ui";
const { state, busy, tableNames, run, repos } = useWorkspace();
const props = defineProps({ visit: Number, ticket: Object, tableId: Number });
const emit = defineEmits(["close"]);
const initial = props.ticket,
    version = initial?.version,
    quantities = ref(
        Object.fromEntries(
            (initial?.items || []).map((i) => [i.product_id, i.quantity]),
        ),
    ),
    note = ref(initial?.note || ""),
    search = ref(""),
    category = ref("Todo");
const knownProducts = new Map();
watch(() => state.products, (products) => {
    for (const product of products) knownProducts.set(product.id, product);
}, { immediate: true });
const menu = computed(() => {
    const assigned = new Map((initial?.items ?? []).map((item) => [item.product_id, item]));
    const result = state.products.filter((product) => product.orderable !== false || assigned.has(product.id) || quantities.value[product.id] > 0).map((product) => {
        const line = assigned.get(product.id);
        assigned.delete(product.id);
        return line ? { ...product, name: line.name, category: line.category, price: line.price } : product;
    });
    for (const line of assigned.values()) result.push({ ...line, id: line.product_id, available: 0, orderable: false });
    const shown = new Set(result.map((product) => product.id));
    for (const [key, quantity] of Object.entries(quantities.value)) {
        const id = Number(key);
        if (quantity > 0 && !shown.has(id) && knownProducts.has(id)) {
            result.push({ ...knownProducts.get(id), available: 0, orderable: false });
        }
    }
    return result;
});
const categories = computed(() => [
    "Todo",
    ...new Set(menu.value.map((p) => p.category)),
]);
const products = computed(() =>
    menu.value.filter(
        (p) =>
            (category.value === "Todo" || p.category === category.value) &&
            p.name
                .toLocaleLowerCase()
                .includes(search.value.toLocaleLowerCase()),
    ),
);
const items = computed(() =>
    Object.entries(quantities.value)
        .filter(([, q]) => q > 0)
        .map(([id, quantity]) => ({ product_id: Number(id), quantity })),
);
const total = computed(() =>
    items.value.reduce(
        (s, i) =>
            s +
            i.quantity *
                (menu.value.find((p) => p.id === i.product_id)?.price || 0),
        0,
    ),
);
const stale = computed(
    () =>
        initial &&
        state.tickets.find((t) => t.id === initial.id)?.version !== version,
);
const unavailableItems = computed(() => items.value.some(({ product_id, quantity }) => {
    const product = menu.value.find((p) => p.id === product_id);
    return product?.orderable === false && quantity > max(product);
}));
function max(p) {
    return Math.min(
        99,
        p.available +
            (initial?.items.find((i) => i.product_id === p.id)?.quantity || 0),
    );
}
async function save() {
    if (
        !items.value.length &&
        !window.confirm("¿Anular la comanda y devolver los insumos?")
    )
        return;
    const result = await run(
        () => repos.orders.save(props.visit, initial, items.value, note.value, props.tableId),
        initial ? "Comanda actualizada" : "Comanda enviada a cocina",
    );
    if (result) emit("close");
}
</script>
<template>
    <Modal
        wide
        :title="initial ? 'Editar comanda #' + initial.id : 'Nueva comanda'"
        :eyebrow="`${tablesLabel(tableNames(visit))} · Carta de la casa`"
        @close="emit('close')"
         ><p v-if="stale" class="error">
            Esta comanda ha cambiado. Cierra el editor y revisa su estado.
         </p>
        <p v-if="unavailableItems" class="error">Quita las porciones que agregaste de productos que ya no están disponibles.</p>
        <div class="search">
            <Search :size="17" /><input
                v-model="search"
                placeholder="Buscar en la carta"
                aria-label="Buscar producto"
            />
        </div>
        <ToggleGroupRoot
            type="single"
            :model-value="category"
            @update:model-value="
                (v) => {
                    if (v) category = v;
                }
            "
            aria-label="Categoría de productos"
            class="chips"
        >
            <ToggleGroupItem
                v-for="c in categories"
                :key="c"
                :value="c"
                :class="{ on: c === category }"
            >
                <ProductIcon :product="{ name: c, category: c }" /> {{ c }}
            </ToggleGroupItem>
        </ToggleGroupRoot>
        <div class="product-list menu-grid">
            <div
                class="menu-item"
                v-for="p in products"
                :key="p.id"
                :class="{ 'in-order': quantities[p.id] > 0 }"
            >
                <button
                    type="button"
                    class="menu-pick"
                    :disabled="(quantities[p.id] || 0) >= max(p)"
                    :aria-label="`Agregar una unidad de ${p.name}`"
                    @click="quantities[p.id] = (quantities[p.id] || 0) + 1"
                >
                    <strong><ProductIcon :product="p" /> {{ p.name }}</strong
                    ><small
                        >{{ money(p.price) }} ·
                        {{
                            p.orderable === false ? "No admite más porciones" : p.available
                                ? p.available + " disponibles"
                                : "Agotado"
                        }}</small
                    >
                </button>
                <div class="stepper">
                    <button
                        :aria-label="'Quitar ' + p.name"
                        :disabled="!quantities[p.id]"
                        @click="quantities[p.id]--"
                    >
                        <Minus /></button
                    ><b>{{ quantities[p.id] || 0 }}</b
                    ><button
                        :aria-label="'Agregar ' + p.name"
                        :disabled="(quantities[p.id] || 0) >= max(p)"
                        @click="quantities[p.id] = (quantities[p.id] || 0) + 1"
                    >
                        <Plus />
                    </button>
                </div>
            </div>
            <p v-if="!products.length" class="empty">
                No se encontraron productos.
            </p>
        </div>
        <label
            >Nota para cocina<input
                v-model="note"
                maxlength="240"
                placeholder="Ej.: sin queso o poco cocido"
        /></label>
        <div class="callout">
            <ShoppingBag :size="17" /><span
                >{{ items.reduce((s, i) => s + i.quantity, 0) }} productos</span
            ><b>{{ money(total) }}</b>
        </div>
        <template #foot
            ><footer class="modal-foot">
                <Button variant="outline" @click="emit('close')">Volver</Button
                ><Button
                    :disabled="busy || stale || unavailableItems || (!initial && !items.length)"
                    @click="save"
                    ><Send />{{
                        initial
                            ? items.length
                                ? "Guardar cambios"
                                : "Anular comanda"
                            : "Enviar a cocina"
                    }}</Button
                >
            </footer></template
        ></Modal
    >
</template>
