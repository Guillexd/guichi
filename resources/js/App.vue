<script setup>
import { onMounted, onUnmounted, watch, computed, nextTick, ref } from "vue";
import {
    LayoutGrid,
    ChefHat,
    Package,
    Wallet,
    Users,
    LogOut,
    CircleAlert,
    Check,
    Menu,
    RefreshCw,
    Volume2,
    VolumeX,
    X,
} from "lucide-vue-next";
import { useWorkspace } from "./shared/context";
import Login from "./features/session/Login.vue";
import Floor from "./features/floor/Floor.vue";
import Kitchen from "./features/kitchen/Kitchen.vue";
import Inventory from "./features/inventory/Inventory.vue";
import Finance from "./features/finance/Finance.vue";
import Staff from "./features/staff/Staff.vue";
import ServiceAnnouncements from "./components/ServiceAnnouncements.vue";
import AppSkeleton from "./components/AppSkeleton.vue";
import SessionWelcome from "./features/session/SessionWelcome.vue";
import { installGuichi, installPrompt } from "./shared/pwa";
import { roleLabels } from "./shared/format";
defineProps({ justSignedIn: Boolean });
const {
    user,
    admin,
    office,
    kitchen,
    page,
    pending,
    registerQueue,
    payrollDue,
    live,
    offline,
    initialLoading,
    notice,
    announcements,
    dismissAnnouncement,
    sound,
    toggleSound,
    unlockSound,
    refresh,
    refreshView,
    connect,
    repos,
    tell,
    date,
} = useWorkspace();
const mobile = ref(false);
const compact = ref(false);
const menuTrigger = ref(null);
const menuClose = ref(null);
const sidebar = ref(null);
const workspace = ref(null);
const instantView = ref(false);
const instantMenu = ref(false);
let mobileViewport;

function resetMenu(event) {
    compact.value = event.matches;
    if (!event.matches) mobile.value = false;
}

async function openMenu(event) {
    instantMenu.value = event.detail === 0;
    mobile.value = true;
    await nextTick();
    menuClose.value?.focus();
}

async function closeMenu(restoreFocus = true) {
    mobile.value = false;
    if (!restoreFocus) return;
    await nextTick();
    menuTrigger.value?.focus();
}

function onMenuKey(event) {
    if (!mobile.value) return;
    if (event.key === "Escape") {
        event.preventDefault();
        instantMenu.value = true;
        closeMenu();
    }
    if (event.key !== "Tab") return;
    const buttons = sidebar.value.querySelectorAll("button:not([disabled])");
    const first = buttons[0];
    const last = buttons[buttons.length - 1];
    if (event.shiftKey ? event.target === first : event.target === last) {
        event.preventDefault();
        (event.shiftKey ? last : first)?.focus();
    }
}

async function selectPage(name, event) {
    const wasMobile = mobile.value;
    instantView.value = event.detail === 0;
    if (wasMobile && instantView.value) instantMenu.value = true;
    page.value = name;
    closeMenu(false);
    if (wasMobile || instantView.value) {
        await nextTick();
        if (wasMobile) menuTrigger.value?.focus({ preventScroll: true });
        else workspace.value?.focus({ preventScroll: true });
    }
}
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
        mobileViewport = window.matchMedia("(max-width: 740px)");
        resetMenu(mobileViewport);
        mobileViewport.addEventListener("change", resetMenu);
        window.addEventListener("pointerdown", primeAudio, { passive: true });
        window.addEventListener("keydown", primeAudio);
        unlockSound();
        disconnect = connect();
    }
});
onUnmounted(() => {
    mobileViewport?.removeEventListener("change", resetMenu);
    window.removeEventListener("pointerdown", primeAudio);
    window.removeEventListener("keydown", primeAudio);
    disconnect?.();
});
watch([page, date], () => {
    mobile.value = false;
    refreshView();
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
        <Transition name="nav-scrim" :css="!instantMenu">
            <div
                v-if="mobile"
                class="nav-backdrop"
                aria-hidden="true"
                @click="closeMenu()"
            />
        </Transition>
        <aside
            id="app-sidebar"
            ref="sidebar"
            class="sidebar"
            :class="{ open: mobile, 'instant-menu': instantMenu }"
            :inert="compact && !mobile"
            :role="mobile ? 'dialog' : undefined"
            :aria-modal="mobile ? 'true' : undefined"
            :aria-label="mobile ? 'Navegación' : undefined"
            @keydown="onMenuKey"
        >
            <button
                v-if="mobile"
                ref="menuClose"
                type="button"
                class="mobile-nav-close"
                aria-label="Cerrar navegación"
                @click="
                    instantMenu = $event.detail === 0;
                    closeMenu();
                "
            >
                <X :size="19" />
            </button>
            <div class="brand">
                <img
                    class="brand-mark"
                    src="/guichi-mark.svg"
                    alt=""
                />guichi<span class="brand-dot">.</span>
            </div>
            <div class="brand-caption">COCINA & CAFÉ</div>
            <div class="side-rule" />
            <nav aria-label="Espacio de trabajo">
                <button
                    v-for="[name, icon] in pages"
                    :key="name"
                    :class="{ selected: page === name }"
                    :aria-current="page === name ? 'page' : undefined"
                    @click="selectPage(name, $event)"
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
                    <span
                        v-if="name === 'Equipo' && payrollDue"
                        class="nav-count payroll-count"
                        :aria-label="`${payrollDue} ${payrollDue === 1 ? 'sueldo por pagar' : 'sueldos por pagar'}`"
                    >{{ payrollDue }}</span>
                </button>
            </nav>
            <button v-if="installPrompt" class="install-app" type="button" @click="installGuichi">Instalar Guichi</button>
            <footer class="side-footer">
                <div class="avatar">{{ initials }}</div>
                <div>
                    <strong>{{ user.name }}</strong
                    ><small>{{ roleLabels[user.role] }}</small>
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
        <div class="main-shell" :inert="mobile">
            <a class="skip-link" href="#workspace">Ir al contenido</a>
            <header class="topbar">
                <button
                    ref="menuTrigger"
                    type="button"
                    class="mobile-menu"
                    aria-label="Abrir menú"
                    :aria-expanded="mobile"
                    aria-controls="app-sidebar"
                    @click="openMenu"
                >
                    <Menu /></button
                ><span class="breadcrumb"
                    >Operaciones &nbsp; / &nbsp;
                    <b>{{ sections[page] }}</b></span
                ><span class="sync" :class="{ warn: !live || offline }" role="status"
                    ><i />{{
                        offline
                             ? "Datos sin actualizar"
                            : live
                              ? "En vivo"
                               : "Sin tiempo real"
                    }}</span
                >
                <button v-if="!live || offline" class="global-audio" type="button" aria-label="Actualizar datos" title="Actualizar datos" @click="refresh()"><RefreshCw :size="16" /></button>
                <button
                    type="button"
                    class="global-audio"
                    aria-label="Sonido de avisos"
                    :aria-pressed="sound"
                    :title="sound ? 'Silenciar avisos' : 'Activar sonido de avisos'"
                    @click="toggleSound"
                >
                    <component :is="sound ? Volume2 : VolumeX" :size="17" />
                    <span>{{ sound ? 'Sonido activo' : 'Activar sonido' }}</span>
                </button>
            </header>
            <main id="workspace" ref="workspace" class="workspace" tabindex="-1">
                <Transition name="workspace-view" :css="!instantView">
                    <AppSkeleton v-if="initialLoading" />
                    <component v-else :is="components[page]" :key="page" />
                </Transition>
            </main>
        </div>
        <ServiceAnnouncements
            :items="announcements"
            :sound="sound"
            @dismiss="dismissAnnouncement"
            @enable-sound="toggleSound"
        />
        <Transition name="notice">
            <div
                v-if="notice"
                class="toast"
                :class="{ bad: notice.error }"
                role="status"
            >
                <component :is="notice.error ? CircleAlert : Check" :size="18" />
                {{ notice.text }}
                <button type="button" aria-label="Cerrar mensaje" @click="notice = null">
                    <X :size="14" />
                </button>
            </div>
        </Transition>
        <SessionWelcome v-if="justSignedIn" :role="user.role" />
    </div>
</template>
