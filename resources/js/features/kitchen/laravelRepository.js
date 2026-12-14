export const kitchenRepository = (api) => ({
    advance: (id, action, version) =>
        api(`kitchen/${id}/${action}`, "POST", { version }),
});
