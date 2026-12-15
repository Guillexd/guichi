type Ticket = { id: number; visit_id: number; status: string; version: number };
export type ActivityKind = "new" | "edited" | "preparing" | "ready" | "served";
export const activityLabels: Record<ActivityKind, string> = {
    new: "Nueva comanda",
    edited: "Comanda actualizada",
    preparing: "En preparación",
    ready: "Comanda lista para servir",
    served: "Entrega confirmada",
};
const byStatus: Record<string, ActivityKind> = {
    pendiente: "new",
    preparando: "preparing",
    lista: "ready",
    servida: "served",
};

export function ticketActivity(previous: Ticket[] | null, next: Ticket[]) {
    if (!previous) return [];
    const old = new Map(previous.map((ticket) => [ticket.id, ticket]));
    return next.flatMap((ticket) => {
        const before = old.get(ticket.id);
        const kind =
            before?.status === ticket.status
                ? ticket.status === "pendiente" &&
                  before.version !== ticket.version
                    ? "edited"
                    : undefined
                : byStatus[ticket.status];
        return kind
            ? [
                  {
                      kind,
                      id: ticket.id,
                      visit: ticket.visit_id,
                      label: activityLabels[kind],
                  },
              ]
            : [];
    });
}
