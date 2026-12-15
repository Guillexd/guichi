import type { PaymentCommand, TablePayment } from "./payments";
type Api = (path: string, method?: string, data?: object) => Promise<unknown>;
type ManualMovement = PaymentCommand & { kind: "ingreso" | "egreso"; amount: number; description: string };
export const financeRepository = (api: Api) => ({
    tablePayment: (visit: number, data: TablePayment) =>
        api(`visits/${visit}/payments`, "POST", data),
    snapshot: (date: string) => api(`finance?date=${encodeURIComponent(date)}`),
    open: (opening_cash: number) => api("shifts", "POST", { opening_cash }),
    shift: (shift: number) => api(`shifts/${shift}`),
    close: (shift: number, counted_cash: number, expected_cash: number) =>
        api(`shifts/${shift}/close`, "POST", { counted_cash, expected_cash }),
    record: (data: ManualMovement) => api("cash", "POST", data),
    edit: (id: number, data: ManualMovement & { revision: number }) => api(`cash/${id}`, "PUT", data),
    edits: (id: number) => api(`cash/${id}/edits`),
    collect: (visit: number, total: number, command: PaymentCommand) =>
        api(`visits/${visit}/checkout`, "POST", {
            total,
            ...command,
        }),
});
