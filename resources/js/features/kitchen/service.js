export const canClaim = (ticket) => ["pendiente", "preparando"].includes(ticket.status) && !ticket.cook_id;

export function actionFor(ticket, target, actor) {
    if (target === "preparando" && canClaim(ticket))
        return "claim";
    if (
        ticket.status === "preparando" &&
        target === "lista" &&
        ticket.cook_id === actor
    )
        return "ready";
    return null;
}
/** Kitchen port: advance(id, action, expectedVersion). Both gestures use this command. */
export function moveTicket(repository, ticket, target, actor) {
    const action = actionFor(ticket, target, actor);
    if (!action) throw new Error("No puedes realizar ese cambio de estado.");
    return repository.advance(ticket.id, action, ticket.version);
}
