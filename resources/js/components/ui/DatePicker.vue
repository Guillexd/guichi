<script setup>
// Date picker based on the shadcn-vue Calendar and Popover composition.
import { computed, ref } from "vue";
import { CalendarDays, ChevronLeft, ChevronRight } from "lucide-vue-next";
import { parseDate } from "@internationalized/date";
import {
    PopoverRoot,
    PopoverTrigger,
    PopoverContent,
    PopoverPortal,
    CalendarRoot,
    CalendarHeader,
    CalendarPrev,
    CalendarNext,
    CalendarHeading,
    CalendarGrid,
    CalendarGridHead,
    CalendarGridRow,
    CalendarHeadCell,
    CalendarGridBody,
    CalendarCell,
    CalendarCellTrigger,
} from "reka-ui";
import Button from "./Button.vue";
const model = defineModel({ type: String, required: true });
const props = defineProps({ today: String });
const open = ref(false);
const value = computed(() => parseDate(model.value));
const label = computed(() =>
    new Intl.DateTimeFormat("es-PE", {
        dateStyle: "long",
        timeZone: "UTC",
    }).format(value.value.toDate("UTC")),
);
function select(v) {
    if (v) {
        model.value = v.toString();
        open.value = false;
    }
}
</script>
<template>
    <PopoverRoot v-model:open="open"
        ><PopoverTrigger as-child
            ><Button variant="outline" :aria-label="'Día de caja: ' + label"
                ><CalendarDays />{{ label }}</Button
            ></PopoverTrigger
        ><PopoverPortal
            ><PopoverContent class="cash-calendar" align="end" :side-offset="6"
                ><p class="eyebrow mb-3">Elegir día de caja</p>
                <CalendarRoot
                    :model-value="value"
                    @update:model-value="select"
                    locale="es-PE"
                    :week-starts-on="1"
                    initial-focus
                    prevent-deselect
                    v-slot="{ grid, weekDays }"
                    ><CalendarHeader class="flex items-center justify-between"
                        ><CalendarPrev aria-label="Mes anterior"
                            ><ChevronLeft /></CalendarPrev
                        ><CalendarHeading
                            class="font-semibold capitalize" /><CalendarNext
                            aria-label="Mes siguiente"
                            ><ChevronRight /></CalendarNext></CalendarHeader
                    ><CalendarGrid
                        v-for="month in grid"
                        :key="month.value.toString()"
                        ><CalendarGridHead
                            ><CalendarGridRow
                                ><CalendarHeadCell
                                    v-for="(d, i) in weekDays"
                                    :key="i"
                                    >{{ d }}</CalendarHeadCell
                                ></CalendarGridRow
                            ></CalendarGridHead
                        ><CalendarGridBody
                            ><CalendarGridRow
                                v-for="(week, i) in month.rows"
                                :key="i"
                                ><CalendarCell
                                    v-for="d in week"
                                    :key="d.toString()"
                                    :date="d"
                                    ><CalendarCellTrigger
                                        as="button"
                                        :day="d"
                                        :month="
                                            month.value
                                        " /></CalendarCell></CalendarGridRow></CalendarGridBody></CalendarGrid></CalendarRoot
                ><Button
                    variant="ghost"
                    class="mt-2 w-full"
                    @click="select(props.today)"
                    >Volver a hoy</Button
                ></PopoverContent
            ></PopoverPortal
        ></PopoverRoot
    >
</template>
