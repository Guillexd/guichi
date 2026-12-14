export const staffRepository = (api) => ({
    snapshot: () => api("staff"),
    create: (data) => api("staff", "POST", data),
    terms: (id, data) => api(`staff/${id}/terms`, "PUT", data),
    leave: (id, data) => api(`staff/${id}/leave`, "POST", data),
    pay: (p, command) =>
        api(`staff/${p.id}/pay`, "POST", {
            amount: p.terms.amount,
            due_on: p.terms.due_on,
            ...command,
        }),
});
