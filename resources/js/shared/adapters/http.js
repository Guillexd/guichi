import { changedSections } from "../sync.js";

export function createHttp(csrf, onSessionExpired, socketId = () => undefined) {
    const request = async (url, method = "GET", body) => {
        const socket = url.startsWith("/api/v1/") && method !== "GET" ? socketId() : undefined;
        const response = await fetch(url, {
            method,
            credentials: "same-origin",
            headers: {
                Accept: "application/json",
                "Content-Type": "application/json",
                "X-CSRF-TOKEN": csrf,
                ...(socket ? { "X-Socket-ID": socket } : {}),
            },
            body: body === undefined ? undefined : JSON.stringify(body),
        });
        if ([401, 419].includes(response.status)) onSessionExpired();
        if (!response.ok) {
            const data = await response.json().catch(() => ({}));
            const error = new Error(
                Object.values(data.errors || {}).flat()[0] ||
                    (response.status < 500 && data.message) ||
                    "No se pudo completar la operación.",
            );
            error.status = response.status;
            throw error;
        }
        const data = await response.json();
        if (url.startsWith("/api/v1/") && method !== "GET" && data && typeof data === "object") {
            const sections = response.headers.get("X-Guichi-Sections") || "";
            Object.defineProperty(data, changedSections, { value: sections.split(",").filter(Boolean) });
        }
        return data;
    };
    return {
        request,
        api: (path, method, body) => request("/api/v1/" + path, method, body),
    };
}
