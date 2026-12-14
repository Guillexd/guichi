export const diningRepository = (api) => ({
    snapshot: () => api("board"),
    open: (tables) => api("visits", "POST", { tables }),
    join: (visit, table) =>
        api(`visits/${visit}/join`, "POST", {
            table_id: table.id,
            other_visit: table.visit_id,
        }),
    serve: (ticket) =>
        api(`tickets/${ticket.id}/serve`, "POST", { version: ticket.version }),
    sendToRegister: (visit, total) =>
        api(`visits/${visit}/register`, "POST", { total }),
    add: (table) => api("tables", "POST", table),
});
