import { createApp } from "vue";
import App from "./App.vue";

import { createWorkspace } from "./app/workspace";
import { workspaceKey } from "./shared/context";
import { createHttp } from "./shared/adapters/http";
import { socketId, subscribe } from "./shared/adapters/realtime";
import { createChime } from "./features/floor/audio";
import { diningRepository } from "./features/floor/laravelRepository";
import { kitchenRepository } from "./features/kitchen/laravelRepository";
import { orderRepository } from "./features/orders/laravelRepository";
import { inventoryRepository } from "./features/inventory/laravelRepository";
import { financeRepository } from "./features/finance/laravelRepository";
import { receiptRepository } from "./features/receipts/laravelRepository";
import { staffRepository } from "./features/staff/laravelRepository";
import { sessionRepository } from "./features/session/laravelRepository";
import { setupInstallation } from "./shared/pwa";

declare global {
    interface Window {
        restaurant: {
            user: {
                id: number;
                name: string;
                role: "mesero" | "cocinero" | "gerente" | "administrador";
            } | null;
            today: string;
            timezone: string;
            demo: boolean;
            justSignedIn: boolean;
        };
    }
}
const boot = window.restaurant;
setupInstallation();
const { request, api } = createHttp(
    document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')!.content,
    () => location.reload(),
    socketId,
);
const repos = {
    floor: diningRepository(api),
    kitchen: kitchenRepository(api),
    orders: orderRepository(api),
    inventory: inventoryRepository(api),
    finance: financeRepository(api),
    receipts: receiptRepository(api),
    staff: staffRepository(api),
    session: sessionRepository(request),
};
createApp(App, { justSignedIn: boot.justSignedIn })
    .provide(
        workspaceKey,
        createWorkspace({ boot, repos, subscribe, chime: createChime() }),
    )
    .mount("#app");
