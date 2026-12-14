export const paymentLabels = {
    efectivo: "Efectivo",
    yape: "Yape",
    plin: "Plin",
    billetera: "Otra billetera",
} as const;
export type PaymentMethod = keyof typeof paymentLabels;
export interface PaymentPart {
    method: PaymentMethod;
    amount: number;
}
export interface Shift {
    id: number;
    opening_cash: number;
    opened_at: string;
    closed_at: string | null;
    counted_cash: number | null;
    expected_cash: number | null;
}
export interface Register {
    shift: Shift | null;
    last_closed: Shift | null;
    net_by_method: Partial<Record<PaymentMethod, number>>;
    expected_cash: number | null;
}
export interface PaymentCommand {
    shift_id: number;
    payments: PaymentPart[];
}
export interface TablePayment extends PaymentCommand {
    balance: number;
    amount: number;
    table_id: number;
    group: number[];
    release: boolean;
    operation: string;
}
export interface TableBill {
    visit: number;
    balance: number;
    tables: { id: number; number: number }[];
    initialTable: number;
    shift: number;
}

export function operationId(): string {
    if (crypto.randomUUID) return crypto.randomUUID();
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 15) | 64;
    bytes[8] = (bytes[8] & 63) | 128;
    return Array.from(
        bytes,
        (b, i) =>
            ([4, 6, 8, 10].includes(i) ? "-" : "") +
            b.toString(16).padStart(2, "0"),
    ).join("");
}
export const sumParts = (parts: PaymentPart[]): number =>
    parts.reduce((sum, p) => sum + p.amount, 0);
export function cents(value: string | number): number {
    const text = String(value).trim().replace(",", ".");
    if (!/^\d+(\.\d{0,2})?$/.test(text)) return 0;
    const [whole, fraction = ""] = text.split(".");
    return Number(whole) * 100 + Number(fraction.padEnd(2, "0"));
}
