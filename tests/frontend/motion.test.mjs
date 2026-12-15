import test from "node:test";
import assert from "node:assert/strict";
import { ticketActivity } from "../../resources/js/features/orders/activity.ts";
import { createWorkspace } from "../../resources/js/app/workspace.js";
import { changedSections } from "../../resources/js/shared/sync.js";

const pending = { id: 7, visit_id: 1, status: "pendiente", version: 1 };
const station = {
    mesero: { sounds: ["cocina"], labels: ["Comanda lista para servir"] },
    cocinero: {
        sounds: ["entrada", "entrada"],
        labels: ["Comanda actualizada", "Nueva comanda"],
    },
    gerente: { sounds: [], labels: [] },
    administrador: {
        sounds: ["entrada", "entrada", "cocina"],
        labels: ["Comanda lista para servir", "Comanda actualizada", "Nueva comanda"],
    },
};
for (const [role, expected] of Object.entries(station)) {
    test(`${role}: recibe solo los avisos y tonos de su estación`, async () => {
        let tickets = [];
        const sounds = [];
        const app = createWorkspace({boot:{user:{role}},repos:{floor:{snapshot:async()=>({tables:[{id:1,number:1,visit_id:1}],tickets:[...tickets],installments:[]})}},subscribe:()=>()=>{},chime:{enable:async()=>{},play:key=>sounds.push(key)}});
        const disconnect = app.connect();
        try {
            await app.refresh();
            tickets = [pending];
            await app.refresh();
            await app.refresh();
            tickets = [{ ...pending, version: 2 }];
            await app.refresh();
            tickets = [{ ...pending, status: "lista" }];
            await app.refresh();
            tickets = [{ ...pending, status: "servida" }];
            await app.refresh();
            assert.deepEqual(sounds, expected.sounds);
            assert.deepEqual(app.announcements.value.map((a) => a.label), expected.labels);
        } finally {
            disconnect();
        }
    });
}
test("cada novedad tiene un aviso distinto y el refresco de la misma comanda no lo repite", () => {
    assert.deepEqual(ticketActivity(null, [pending]), []);
    assert.equal(ticketActivity([], [pending])[0].kind, "new");
    assert.equal(
        ticketActivity([pending], [{ ...pending, version: 2 }])[0].kind,
        "edited",
    );
    assert.equal(
        ticketActivity([pending], [{ ...pending, status: "lista" }])[0].kind,
        "ready",
    );
    assert.equal(
        ticketActivity([pending], [{ ...pending, status: "servida" }])[0].kind,
        "served",
    );
    assert.deepEqual(ticketActivity([pending], [{ ...pending }]), []);
});
test("gerente recibe un timbre por cuenta nueva, incluso en Salón; respeta silencio y carga inicial", async () => {
    let tables = [];
    const sounds = [];
    const table = (id) => ({
        id,
        number: id,
        visit_id: id,
        sent_to_register_at: "2026-12-13 12:00:00",
    });
    const app = createWorkspace({
        boot: { user: { id: 1, role: "gerente" } },
        repos: {
            floor: {
                snapshot: async () => ({
                    tables: [...tables],
                    tickets: [],
                    installments: [],
                }),
            },
        },
        subscribe: () => () => {},
        chime: { enable: async () => {}, play: (key) => sounds.push(key) },
    });
    const disconnect = app.connect();
    try {
        tables = [table(1)];
        await app.toggleSound();
        await app.refresh();
        assert.deepEqual(sounds, []);
        assert.equal(app.sound.value, false);
        await app.toggleSound();
        assert.equal(app.sound.value, true);
        tables.push(table(2));
        await app.refresh();
        await app.refresh();
        assert.deepEqual(sounds, ["caja"]);
        assert.equal(app.signals.bills[2].label, "Nueva cuenta");
        await app.toggleSound();
        tables.push(table(3));
        await app.refresh();
        assert.deepEqual(sounds, ["caja"]);
        assert.equal(app.registerQueue.value.length, 3);
    } finally {
        disconnect();
    }
});

test("los avisos de sueldos son privados, silenciosos y no se repiten en cada refresco", async () => {
    for (const role of ["gerente", "administrador", "mesero", "cocinero"]) {
        const office = role === "gerente" || role === "administrador";
        const sounds = [];
        let payroll = { today: "2026-12-13", overdue: 1, dueToday: 1 };
        const app = createWorkspace({
            boot: { user: { role } },
            repos: { floor: { snapshot: async () => ({ tables: [], tickets: [], payroll }) } },
            subscribe: () => () => {},
            chime: { play: (key) => sounds.push(key) },
        });
        const disconnect = app.connect();
        try {
            await app.refresh();
            await app.refresh();
            assert.equal(app.payrollDue.value, office ? 2 : 0);
            assert.deepEqual(app.announcements.value.map((notice) => notice.kind), office ? ["salary"] : []);

            payroll = { ...payroll, dueToday: 0 };
            await app.refresh();
            assert.equal(app.payrollDue.value, office ? 1 : 0);
            assert.equal(app.announcements.value.length, office ? 1 : 0);

            payroll = { ...payroll, today: "2026-12-14" };
            await app.refresh();
            assert.equal(app.announcements.value.length, office ? 2 : 0);
            assert.deepEqual(sounds, []);
        } finally {
            disconnect();
        }
    }
});

test("los avisos simultáneos consultan solo los ámbitos afectados y la vista abierta", async () => {
    const calls = [];
    let receive;
    const app = createWorkspace({
        boot: { user: { role: "administrador" }, today: "2026-12-14" },
        repos: {
            floor: { snapshot: async (sections) => { calls.push(sections); return {}; } },
            finance: { snapshot: async (date) => { calls.push(`caja:${date}`); return {}; } },
            inventory: { snapshot: async () => { calls.push("inventario"); return {}; } },
            staff: { snapshot: async () => { calls.push("equipo"); return {}; } },
        },
        subscribe: (refresh) => { receive = refresh; return () => {}; },
        chime: { play() {} },
    });
    const disconnect = app.connect();
    try {
        await receive();
        assert.deepEqual(calls.splice(0), [["service", "catalog", "shift", "payroll"]]);

        app.page.value = "Caja";
        await app.refreshView();
        assert.deepEqual(calls.splice(0), ["caja:2026-12-14"]);
        await Promise.all([receive(["service"]), receive(["catalog", "inventory"]), receive(["staff"])]);
        assert.deepEqual(calls.splice(0), [["service", "catalog"]]);

        await app.run(async () => ({ ok: true, [changedSections]: ["finance"] }), "Movimiento guardado");
        assert.deepEqual(calls.splice(0), ["caja:2026-12-14"]);

        await receive(); // Reconnect: reconcile the current screen and live data once.
        assert.deepEqual(calls, [["service", "catalog", "shift", "payroll"], "caja:2026-12-14"]);
    } finally {
        disconnect();
    }
});
