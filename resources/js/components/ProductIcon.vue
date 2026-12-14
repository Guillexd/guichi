<script setup>
import { computed } from "vue";
import {
    Coffee,
    Sandwich,
    Beef,
    GlassWater,
    Layers,
    Fish,
    Utensils,
    Leaf,
} from "lucide-vue-next";
const props = defineProps({ product: { type: Object, required: true } });
const icon = computed(() => {
    const category = (props.product.category || "").toLowerCase(),
        name = props.product.name.toLowerCase();
    if (category.includes("hamburg")) return Beef;
    if (category.includes("sánd") || category.includes("sand")) return Sandwich;
    if (category.includes("jugo")) return GlassWater;
    if (name.startsWith("té")) return Leaf;
    if (category.includes("cafe")) return Coffee;
    if (category.includes("maki")) return Fish;
    if (category.includes("desayuno")) return Layers;
    return Utensils;
});
</script>
<template>
    <span class="food-icon" aria-hidden="true"
        ><component :is="icon" :size="17"
    /></span>
</template>
