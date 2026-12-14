<script setup>
// shadcn-vue / New York Button, adapted to Guichi's theme.
import { Primitive } from "reka-ui";
import { cva } from "class-variance-authority";
import { clsx } from "clsx";
import { twMerge } from "tailwind-merge";
const props = defineProps({
    variant: { type: String, default: "default" },
    size: { type: String, default: "default" },
    as: { type: String, default: "button" },
    class: String,
});
const variants = cva(
    "inline-flex items-center justify-center gap-2 rounded-lg font-semibold text-sm transition-all disabled:opacity-45 disabled:pointer-events-none focus-visible:ring-3 focus-visible:ring-sky-400 [&_svg]:size-4",
    {
        variants: {
            variant: {
                default: "bg-[#175880] text-white hover:bg-[#123d64]",
                outline:
                    "border border-slate-300 bg-white text-slate-700 hover:bg-sky-50",
                ghost: "text-slate-600 hover:bg-slate-100",
                destructive: "bg-[#a94431] text-white",
            },
            size: {
                default: "min-h-10 px-4 py-2",
                sm: "min-h-8 px-3 py-1",
                icon: "size-9",
            },
        },
    },
);
</script>
<template>
    <Primitive
        :as="as"
        data-slot="button"
        :class="twMerge(clsx(variants({ variant, size }), props.class))"
        ><slot
    /></Primitive>
</template>
