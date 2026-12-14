export const inventoryRepository = (api) => ({
    snapshot: () => api("inventory"),
    adjust: (id, data) => api(`ingredients/${id}/stock`, "POST", data),
    ingredient: (data) => api("ingredients", "POST", data),
    product: (data) => api("products", "POST", data),
});
