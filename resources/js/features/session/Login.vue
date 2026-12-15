<script setup>
import { ref } from "vue";
import {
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
import { installGuichi, installPrompt } from "../../shared/pwa";
import { roleLabels } from "../../shared/format";
const { repos, demo } = useWorkspace();
const email = ref(""),
    password = ref(""),
    show = ref(false),
    error = ref(""),
    busy = ref(false);
const roles = [
    ["mesero", roleLabels.mesero, Armchair],
    ["cocina", roleLabels.cocinero, ChefHat],
    ["gerente", roleLabels.gerente, BookOpen],
    ["admin", roleLabels.administrador, Layers3],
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
                <h1>De la mesa<br />a la cocina.</h1>
                <p>
                    El salón, las comandas y la caja de tu restaurante en un
                    mismo lugar.
                </p>
                <div class="poster-art" aria-hidden="true">
                    <svg viewBox="0 0 460 164" fill="none" focusable="false">
                        <path d="M2 2h456v160H2zM278 2v92m0 36v32" stroke="#4b6a7e" />
                        <g stroke="currentColor" stroke-width="1.5">
                            <rect x="37" y="34" width="78" height="43" rx="8" />
                            <rect x="37" y="100" width="78" height="30" rx="8" />
                            <rect x="155" y="34" width="78" height="43" rx="8" />
                            <rect x="155" y="100" width="78" height="30" rx="8" />
                            <path d="M50 28h16m20 0h16M50 83h16m20 0h16m66-55h16m20 0h16m-52 55h16m20 0h16" stroke-linecap="round" />
                            <path d="M310 44h104v74H310zM324 63h76m-76 16h62m-62 16h40" stroke-linecap="round" />
                            <path d="M233 115h60q17 0 17-17" stroke-dasharray="3 5" />
                            <circle cx="241" cy="115" r="4" fill="currentColor" />
                        </g>
                    </svg>
                </div>
            </div>
            <div class="poster-foot">
                <span>Cocina &amp; Café</span>
            </div>
        </section>
        <section class="login-main">
            <form @submit.prevent="login" class="login-form" :aria-busy="busy">
                <div class="login-symbol"><UtensilsCrossed /></div>
                <h2>Inicia sesión</h2>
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
                <Transition name="form-error">
                    <p v-if="error" class="error" role="alert">{{ error }}</p>
                </Transition>
                <Button :disabled="busy" class="w-full"
                     >{{ busy ? "Iniciando sesión…" : "Iniciar sesión" }} <ArrowRight
                /></Button>
                <Button v-if="installPrompt" variant="outline" type="button" class="w-full mt-2" @click="installGuichi">Instalar Guichi</Button>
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
