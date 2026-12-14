<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { Move, CornerDownLeft } from 'lucide-vue-next';
import type { DragFrame } from '../shared/useTransfer';
const props=defineProps<{point:DragFrame;kind:'table'|'ticket';label:string;destination?:string}>();
const face=ref<HTMLDivElement|null>(null);
const placement=computed(()=>({width:`${props.point.width}px`,transform:`translate3d(${props.point.x}px,${props.point.y}px,0)`}));
onMounted(()=>{
    const tile=props.point.tile.cloneNode(true) as HTMLElement;
    tile.classList.remove('transfer-origin','drop-active','group-highlight');
    tile.removeAttribute('data-drop-key');tile.removeAttribute('id');tile.inert=true;
    tile.querySelectorAll('[id]').forEach(el=>el.removeAttribute('id'));
    tile.style.cssText+=';width:100%;margin:0;opacity:1;transform:none;';
    face.value?.append(tile);
});
</script>
<template><Teleport to="body"><div aria-hidden="true" class="transfer-float" :style="placement"><div class="lifted-card" :class="{'can-land':destination}"><div ref="face" class="lifted-face"/><span class="lifted-caption"><component :is="destination?CornerDownLeft:Move" :size="16"/>{{destination||label+' · En movimiento'}}</span></div></div></Teleport></template>
