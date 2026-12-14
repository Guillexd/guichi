import { shallowRef } from "vue";

export const installPrompt = shallowRef(null);

export function setupInstallation() {
    window.addEventListener("beforeinstallprompt", (event) => {
        event.preventDefault();
        installPrompt.value = event;
    });
    window.addEventListener("appinstalled", () => { installPrompt.value = null; });
    if (window.isSecureContext && "serviceWorker" in navigator) {
        navigator.serviceWorker.register("/sw.js").catch((error) => {
            console.warn("No se pudo habilitar la instalación de Guichi.", error);
        });
    }
}

export async function installGuichi() {
    const prompt = installPrompt.value;
    if (!prompt) return;
    installPrompt.value = null;
    try {
        await prompt.prompt();
    } catch {
        // The browser menu can still provide its installation action.
    }
}
