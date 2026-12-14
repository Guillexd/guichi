export const inventoryRepository = (api) => ({
    snapshot: () => api("inventory"),
    adjust: (id, data) => api(`ingredients/${id}/stock`, "POST", data),
    ingredient: (data) => api("ingredients", "POST", data),
    product: (data) => api("products", "POST", data),
    category: (data) => api("menu-categories", "POST", data),
    updateCategory: (id, data) => api(`menu-categories/${id}`, "PUT", data),
    deleteCategory: (id, data) => api(`menu-categories/${id}`, "DELETE", data),
    updateIngredient: (id, data) => api(`ingredients/${id}`, "PUT", data),
    updateProduct: (id, data) => api(`products/${id}`, "PUT", data),
    ingredientStatus: (id, status) => api(`ingredients/${id}/status`, "PATCH", { status }),
    productStatus: (id, status) => api(`products/${id}/status`, "PATCH", { status }),
});
