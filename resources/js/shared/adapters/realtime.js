import Echo from "laravel-echo";
import Pusher from "pusher-js";

let activeEcho;
export const socketId = () => activeEcho?.socketId();

export function subscribe(refresh, onConnection, needsRecovery = () => false) {
    let subscribed = false;
    const setConnected = (value) => {
        subscribed = value;
        onConnection(value);
    };
    let echo, debounce;
    const sync = () => {
        clearTimeout(debounce);
        debounce = setTimeout(refresh, 80);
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
                setConnected(true);
                sync();
            })
            .listen(".updated", sync)
            .error(() => setConnected(false));
        echo.connector.pusher.connection.bind("state_change", ({ current }) => {
            if (current !== "connected") setConnected(false);
        });
    }
    const clock = setInterval(() => {
        if (!document.hidden && (!subscribed || needsRecovery())) sync();
    }, 5000);
    const visible = () => {
        if (!document.hidden) sync();
    };
    document.addEventListener("visibilitychange", visible);
    return () => {
        echo?.disconnect();
        if (activeEcho === echo) activeEcho = undefined;
        clearInterval(clock);
        clearTimeout(debounce);
        document.removeEventListener("visibilitychange", visible);
    };
}
