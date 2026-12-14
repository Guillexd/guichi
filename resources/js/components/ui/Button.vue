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
    "inline-flex items-center justify-center gap-2 rounded-(--radius-control) text-sm font-semibold disabled:opacity-45 [&_svg]:size-4 [&_svg]:shrink-0",
    {
        variants: {
            variant: {
                default: "bg-(--terra) text-white enabled:hover:bg-(--accent-hover)",
                outline:
                    "border border-(--border-strong) bg-(--surface) text-(--ink) enabled:hover:bg-(--surface-quiet)",
                ghost: "text-(--ink) enabled:hover:bg-(--accent-soft)",
                destructive: "bg-(--danger) text-white enabled:hover:brightness-90",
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
