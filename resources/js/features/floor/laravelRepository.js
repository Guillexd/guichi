export const diningRepository = (api) => ({
    snapshot: (sections) => {
        if (!sections) return api("board");
        const params = new URLSearchParams();
        sections.forEach((section) => params.append("sections[]", section));
        return api(`board?${params}`);
    },
    open: (tables) => api("visits", "POST", { tables }),
    join: (visit, table) =>
        api(`visits/${visit}/join`, "POST", {
            table_id: table.id,
            other_visit: table.visit_id,
        }),
    split: (visit, command) => api(`visits/${visit}/split`, "POST", command),
    serve: (ticket) =>
        api(`tickets/${ticket.id}/serve`, "POST", { version: ticket.version }),
    sendToRegister: (visit, total) =>
        api(`visits/${visit}/register`, "POST", { total }),
    add: (table) => api("tables", "POST", table),
    update: (id, data) => api(`tables/${id}`, "PUT", data),
    setStatus: (id, status) => api(`tables/${id}/status`, "PATCH", { status }),
    remove: (id) => api(`tables/${id}`, "DELETE"),
});
