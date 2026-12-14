<template>
    <section class="workspace-skeleton">
        <p class="sr-only" role="status">Cargando espacio de trabajo…</p>
        <div class="skeleton-title" aria-hidden="true">
            <span class="skeleton-block" />
            <span class="skeleton-block" />
        </div>
        <div class="panel skeleton-panel" aria-hidden="true">
            <div class="skeleton-block" v-for="row in 4" :key="row" />
        </div>
    </section>
</template>
