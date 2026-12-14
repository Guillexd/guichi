<script setup>
import { onMounted, onUnmounted, watch, computed } from "vue";
import {
    Coffee,
    LayoutGrid,
    ChefHat,
    Package,
    Wallet,
    Users,
    LogOut,
    Radio,
    CircleAlert,
    Check,
    Menu,
    Volume2,VolumeX,
    X,
} from "lucide-vue-next";
import { ref } from "vue";
import { useWorkspace } from "./shared/context";
import Login from "./features/session/Login.vue";
import Floor from "./features/floor/Floor.vue";
import Kitchen from "./features/kitchen/Kitchen.vue";
import Inventory from "./features/inventory/Inventory.vue";
import Finance from "./features/finance/Finance.vue";
import Staff from "./features/staff/Staff.vue";
import ServiceAnnouncements from './components/ServiceAnnouncements.vue';
const {
    user,
    admin,
    office,
    kitchen,
    page,
    pending,
    registerQueue,
    live,
    offline,
    notice,
    announcements,dismissAnnouncement,sound,toggleSound,
    unlockSound,
    refresh,
    connect,
    repos,
    tell,
    date,
} = useWorkspace();
const mobile = ref(false);
const pages = [
    ["Salón", LayoutGrid, user?.role !== "cocinero"],
    ["Cocina", ChefHat, kitchen],
    ["Insumos", Package, admin],
    ["Caja", Wallet, office],
    ["Equipo", Users, office],
].filter((p) => p[2]);
const components = {
    Salón: Floor,
    Cocina: Kitchen,
    Insumos: Inventory,
    Caja: Finance,
    Equipo: Staff,
};
const sections = {
    Salón: "Servicio",
    Cocina: "Servicio",
    Insumos: "Administración",
    Caja: "Administración",
    Equipo: "Administración",
};
const initials = computed(() =>
    user?.name
        .split(" ")
        .map((v) => v[0])
        .slice(0, 2)
        .join(""),
);
let disconnect;
const primeAudio = () => unlockSound();
onMounted(() => {
    if (user) {
        window.addEventListener("pointerdown", primeAudio, { passive: true });
        window.addEventListener("keydown", primeAudio);
        unlockSound();
        refresh();
        disconnect = connect();
    }
});
onUnmounted(() => {
    window.removeEventListener("pointerdown", primeAudio);
    window.removeEventListener("keydown", primeAudio);
    disconnect?.();
});
watch([page, date], () => {
    mobile.value = false;
    refresh();
});
async function logout() {
    try {
        await repos.session.logout();
        location.reload();
    } catch (e) {
        tell(e.message, true);
    }
}
</script>
<template>
    <Login v-if="!user" />
    <div v-else class="app-shell">
        <button
            v-if="mobile"
            class="nav-backdrop"
            aria-label="Cerrar navegación"
            @click="mobile = false"
        />
        <aside class="sidebar" :class="{ open: mobile }">
            <div class="brand">
                <img
                    class="brand-mark"
                    src="/guichi-mark.svg"
                    alt=""
                />guichi<span class="brand-dot">.</span>
            </div>
            <div class="brand-caption">COCINA & CAFÉ</div>
            <div class="side-rule" />
            <small class="nav-label">ESPACIO DE TRABAJO</small>
            <nav>
                <button
                    v-for="[name, icon] in pages"
                    :key="name"
                    :class="{ selected: page === name }"
                    @click="
                        page = name;
                        mobile = false;
                    "
                >
                    <component :is="icon" :size="18" />{{ name
                    }}<span
                        v-if="name === 'Cocina' && pending"
                        class="nav-count"
                        >{{ pending }}</span
                    ><span
                        v-if="name === 'Caja' && registerQueue.length"
                        class="nav-count"
                        aria-label="Cuentas por cobrar"
                        >{{ registerQueue.length }}</span
                    >
                </button>
            </nav>
            <footer class="side-footer">
                <div class="avatar">{{ initials }}</div>
                <div>
                    <strong>{{ user.name }}</strong
                    ><small>{{ user.role }}</small>
                </div>
                <button
                    title="Cerrar sesión"
                    aria-label="Cerrar sesión"
                    @click="logout"
                >
                    <LogOut :size="17" />
                </button>
            </footer>
        </aside>
        <div class="main-shell">
            <header class="topbar">
                <button
                    class="mobile-menu"
                    aria-label="Abrir menú"
                    @click="mobile = true"
                >
                    <Menu /></button
                ><span class="breadcrumb"
                    >Operaciones &nbsp; / &nbsp;
                    <b>{{ sections[page] }}</b></span
                ><span class="sync" :class="{ warn: !live || offline }"
                    ><i />{{
                        offline
                            ? "Sin conexión"
                            : live
                              ? "En vivo"
                              : "Sincronización · 5 s"
                    }}</span
                >
                <button type="button" class="global-audio" :aria-pressed="sound" @click="toggleSound" :title="sound?'Silenciar avisos':'Activar sonido de avisos'"><component :is="sound?Volume2:VolumeX" :size="17"/>{{sound?'Sonido activo':'Activar sonido'}}</button>
            </header>
            <main class="workspace">
                <Transition name="fade" mode="out-in"
                    ><component :is="components[page]" :key="page"
                /></Transition>
            </main>
        </div>
        <ServiceAnnouncements
            :items="announcements"
            :sound="sound"
            @dismiss="dismissAnnouncement"
            @enable-sound="toggleSound"
        />
        <div
            v-if="notice"
            class="toast"
            :class="{ bad: notice.error }"
            role="status"
        >
            <component :is="notice.error ? CircleAlert : Check" :size="18" />{{
                notice.text
            }}<button aria-label="Cerrar mensaje" @click="notice = null">
                <X :size="14" />
            </button>
        </div>
    </div>
</template>
