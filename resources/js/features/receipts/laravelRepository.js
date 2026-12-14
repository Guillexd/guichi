export const receiptRepository = (api) => ({
    url: (visit, format) =>
        `/api/v1/receipts/${visit}?format=${encodeURIComponent(format)}`,
    send: (visit, details) => api(`receipts/${visit}/send`, "POST", details),
});
