export const methods = {
    efectivo: "Efectivo",
    yape: "Yape",
    plin: "Plin",
    billetera: "Otra billetera",
};
export const entryKindLabels = {
    venta: "Venta",
    abono: "Abono",
    sueldo: "Sueldo",
    ingreso: "Ingreso manual",
    egreso: "Egreso manual",
};

export function pendingAccounts(tables, tickets, installments = []) {
    const accounts = new Map();
    for (const table of tables) {
        if (!table.sent_to_register_at || !table.visit_id) continue;
        if (!accounts.has(table.visit_id))
            accounts.set(table.visit_id, {
                id: table.visit_id,
                sent: table.sent_to_register_at,
                numbers: [],
                items: [],
                total: 0,
            });
        accounts.get(table.visit_id).numbers.push(table.number);
    }
    for (const ticket of tickets) {
        const account = accounts.get(ticket.visit_id);
        if (account && ticket.status === "servida") {
            account.items.push(...ticket.items);
            account.total += ticket.total;
        }
    }
    for (const payment of installments) {
        const bill = accounts.get(payment.visit_id);
        if (bill) bill.total -= payment.amount;
    }
    return [...accounts.values()].sort(
        (a, b) => a.sent.localeCompare(b.sent) || a.id - b.id,
    );
}
