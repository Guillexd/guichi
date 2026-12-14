import Echo from "laravel-echo";
import Pusher from "pusher-js";

let activeEcho;
export const socketId = () => activeEcho?.socketId();

export function subscribe(refresh, onConnection) {
    const setConnected = (value) => {
        onConnection(value);
    };
    let echo, debounce, initial, full = false;
    const sections = new Set();
    const sync = (updates) => {
        if (!Array.isArray(updates) || updates.length === 0) full = true;
        else updates.forEach((section) => sections.add(section));
        if (debounce !== undefined) return;
        debounce = setTimeout(() => {
            const affected = full ? undefined : [...sections];
            debounce = undefined;
            full = false;
            sections.clear();
            refresh(affected);
        }, 80);
    };
    const key = import.meta.env.VITE_REVERB_APP_KEY;
    if (key) {
        window.Pusher = Pusher;
        echo = new Echo({
            broadcaster: "reverb",
            key,
            wsHost:
                import.meta.env.VITE_REVERB_HOST === "localhost"
                    ? location.hostname
                    : import.meta.env.VITE_REVERB_HOST || location.hostname,
            wsPort: Number(import.meta.env.VITE_REVERB_PORT || 8080),
            wssPort: Number(import.meta.env.VITE_REVERB_PORT || 443),
            forceTLS: import.meta.env.VITE_REVERB_SCHEME === "https",
            enabledTransports: ["ws", "wss"],
            auth: {
                headers: {
                    "X-CSRF-TOKEN": document.querySelector(
                        'meta[name="csrf-token"]',
                    ).content,
                },
            },
        });
        activeEcho = echo;
        echo.private("restaurant")
            .subscribed(() => {
                clearTimeout(initial);
                setConnected(true);
                sync();
            })
            .listen(".updated", (event) => sync(event?.sections))
            .error(() => setConnected(false));
        echo.connector.pusher.connection.bind("state_change", ({ current }) => {
            if (current !== "connected") setConnected(false);
        });
        initial = setTimeout(() => sync(), 250);
    } else {
        sync();
    }
    const restored = (event) => {
        if (event.persisted) sync();
    };
    window.addEventListener("pageshow", restored);
    return () => {
        echo?.disconnect();
        if (activeEcho === echo) activeEcho = undefined;
        clearTimeout(initial);
        clearTimeout(debounce);
        window.removeEventListener("pageshow", restored);
    };
}
