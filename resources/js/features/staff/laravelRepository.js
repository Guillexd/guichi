export const staffRepository = (api) => ({
    snapshot: () => api("staff"),
    history: (employee, page, search = "") => {
        const params = new URLSearchParams({ page: String(page) });
        if (employee) params.set("employee_id", employee);
        if (search) params.set("search", search);
        return api(`staff/payments?${params}`);
    },
    create: (data) => api("staff", "POST", data),
    update: (id, data) => api(`staff/${id}`, "PUT", data),
    status: (id, status) => api(`staff/${id}/status`, "PATCH", { status }),
    terms: (id, data) => api(`staff/${id}/terms`, "PUT", data),
    leave: (id, data) => api(`staff/${id}/leave`, "POST", data),
    updateLeave: (employee, id, data) => api(`staff/${employee}/leave/${id}`, "PUT", data),
    payPreview: (id) => api(`staff/${id}/pay`),
    pay: (p, command) =>
        api(`staff/${p.id}/pay`, "POST", {
            amount: p.terms.amount,
            due_on: p.terms.due_on,
            ...command,
        }),
});
