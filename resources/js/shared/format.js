const currency = new Intl.NumberFormat("es-PE", {
    style: "currency",
    currency: "PEN",
});
export const money = (value) => currency.format(Number(value || 0) / 100);
export const fmtTable = (number) => String(number).padStart(2, "0");
export const time = (value) => (value || "").slice(11, 16);
export const statusText = {
    pendiente: "Pendiente",
    preparando: "En preparación",
    lista: "Lista para servir",
    servida: "Servida",
    anulada: "Anulada",
};
