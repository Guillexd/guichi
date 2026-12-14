/** Dining port: open(tableIds), join(destinationVisit, otherTable). Inputs are occupancy snapshots. */
export function groupTables(repository, source, destination) {
    if (
        !source ||
        !destination ||
        source.id === destination.id ||
        (source.visit_id && source.visit_id === destination.visit_id)
    )
        throw new Error("Elige dos mesas de grupos distintos.");
    if (!source.visit_id && !destination.visit_id)
        return repository.open([source.id, destination.id]);
    return destination.visit_id
        ? repository.join(destination.visit_id, source)
        : repository.join(source.visit_id, destination);
}
export function tableSignals(table, tickets, today) {
    if (table.sent_to_register_at) return ["En caja · por cobrar"];
    if (!table.visit_id)
        return [
            table.last_paid_at?.startsWith(today) ? "Pagada · libre" : "Libre",
        ];
    const active = tickets.filter(
        (t) => t.visit_id === table.visit_id && t.status !== "anulada",
    );
    const statuses = [
        ["lista", "lista", "listas"],
        ["preparando", "en cocina", "en cocina"],
        ["pendiente", "pendiente", "pendientes"],
    ].flatMap(([status, one, many]) => {
        const n = active.filter((t) => t.status === status).length;
        return n ? [`${n} ${n === 1 ? one : many}`] : [];
    });
    return [...statuses, active.length ? "Por pagar" : "Cuenta abierta"];
}
export function readyTransitions(previous, next) {
    if (!previous) return [];
    const ready = new Set(
        previous.filter((t) => t.status === "lista").map((t) => t.id),
    );
    return next.filter((t) => t.status === "lista" && !ready.has(t.id));
}
