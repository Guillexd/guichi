export const orderRepository = (api) => ({
    save: (visit, ticket, items, note) =>
        ticket
            ? api(`visits/${visit}/tickets/${ticket.id}`, "PUT", {
                  items,
                  note,
                  version: ticket.version,
              })
            : api(`visits/${visit}/tickets`, "POST", { items, note }),
});
