<script setup>
import { ref } from "vue";
import {
    Coffee,
    ArrowRight,
    KeyRound,
    UtensilsCrossed,
    Eye,
    EyeOff,
    BookOpen,
    ChefHat,
    Layers3,
    Armchair,
} from "lucide-vue-next";
import Button from "../../components/ui/Button.vue";
import { useWorkspace } from "../../shared/context";
const { repos, demo } = useWorkspace();
const email = ref(""),
    password = ref(""),
    show = ref(false),
    error = ref(""),
    busy = ref(false);
const roles = [
    ["mesero", "Mesero", Armchair],
    ["cocina", "Cocina", ChefHat],
    ["gerente", "Gerencia", BookOpen],
    ["admin", "Administración", Layers3],
];
async function login() {
    busy.value = true;
    error.value = "";
    try {
        await repos.session.login({
            email: email.value,
            password: password.value,
        });
        location.reload();
    } catch (e) {
        error.value = e.message;
    } finally {
        busy.value = false;
    }
}
function choose(login) {
    email.value = login + "@guichi.test";
    password.value = "Guichi-demo-2026";
    error.value = "";
}
</script>
<template>
    <main class="login-layout">
        <section class="login-poster">
            <div class="brand">
                <img class="brand-mark" src="/guichi-mark.svg" alt="" />
                guichi<span class="brand-dot">.</span>
            </div>
            <div class="poster-content">
                <p class="eyebrow">
                    Cuaderno de servicio &nbsp; / &nbsp; Nº 01
                </p>
                <h1>De la mesa<br /><em>a la cocina.</em></h1>
                <p>
                    El salón, las comandas y la caja de tu restaurante en un
                    mismo lugar.
                </p>
                <div class="poster-art" aria-hidden="true">
                    <svg viewBox="0 0 400 130" fill="none">
                        <g
                            stroke="currentColor"
                            stroke-width="2.5"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        >
                            <path
                                d="M31 102h330M57 65h104c0 23-19 40-43 40H99c-24 0-42-17-42-40ZM163 69h12c18 0 12 24-18 24M74 112h89M89 50c11-13-10-15 0-30m22 30c11-13-9-17 1-30m22 30c12-14-7-19 2-34"
                            />
                            <path
                                d="M218 94c0-33 30-59 64-59s65 26 65 59zM208 100h148M274 34c-5-12 17-12 14 0M230 76c4-12 14-23 28-29"
                            />
                        </g>
                    </svg>
                </div>
            </div>
            <div class="poster-foot">
                <span>COCINA & CAFÉ</span
                ><span>✳ &nbsp; SERVICIO DE CASA</span>
            </div>
        </section>
        <section class="login-main">
            <form @submit.prevent="login" class="login-form">
                <div class="login-symbol"><UtensilsCrossed /></div>
                <p class="eyebrow">Acceso del equipo</p>
                <h2>Inicia tu turno</h2>
                <p class="muted">Ingresa con tu cuenta del restaurante.</p>
                <label
                    >Correo electrónico<input
                        v-model="email"
                        type="email"
                        autocomplete="username"
                        placeholder="nombre@restaurante.com"
                        required /></label
                ><label
                    >Contraseña<span class="pass"
                        ><input
                            v-model="password"
                            :type="show ? 'text' : 'password'"
                            autocomplete="current-password"
                            required
                            placeholder="Tu contraseña" /><button
                            type="button"
                            :aria-label="
                                show
                                    ? 'Ocultar contraseña'
                                    : 'Mostrar contraseña'
                            "
                            @click="show = !show"
                        >
                            <component
                                :is="show ? EyeOff : Eye"
                                :size="18"
                            /></button></span
                ></label>
                <p v-if="error" class="error" role="alert">{{ error }}</p>
                <Button :disabled="busy" class="w-full"
                    >{{ busy ? "Entrando…" : "Entrar al sistema" }} <ArrowRight
                /></Button>
                <div v-if="demo" class="demo">
                    <div class="eyebrow">
                        <KeyRound :size="14" /> Probar un rol · Demo local
                    </div>
                    <div class="demo-grid">
                        <button
                            type="button"
                            v-for="[key, label, icon] in roles"
                            :key="key"
                            @click="choose(key)"
                            :class="{ active: email === key + '@guichi.test' }"
                        >
                            <component :is="icon" :size="15" />{{ label }}
                        </button>
                    </div>
                </div>
            </form>
        </section>
    </main>
</template>
