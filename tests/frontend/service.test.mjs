import test from "node:test";
import assert from "node:assert/strict";
import {
    groupTables,
    readyTransitions,
    tableSignals,
} from "../../resources/js/features/floor/service.js";
import { moveTicket } from "../../resources/js/features/kitchen/service.js";

test("arrastrar conserva la versión original y no permite terminar la comanda de otro cocinero", () => {
    const port = { advance: (...command) => command };
    assert.deepEqual(
        moveTicket(
            port,
            { id: 7, status: "pendiente", version: 2 },
            "preparando",
            5,
        ),
        [7, "claim", 2],
    );
    assert.throws(() =>
        moveTicket(
            port,
            { id: 7, status: "preparando", cook_id: 4, version: 3 },
            "lista",
            5,
        ),
    );
    assert.throws(() =>
        moveTicket(
            port,
            { id: 7, status: "pendiente", version: 2 },
            "lista",
            5,
        ),
    );
});
test("agrupar mesas conserva la ocupación que vio el mesero y nunca agrupa una cuenta consigo misma", () => {
    const port = {
        open: (ids) => ids,
        join: (visit, table) => [visit, table.id, table.visit_id],
    };
    const a = { id: 1, visit_id: null },
        b = { id: 2, visit_id: 8 };
    assert.deepEqual(groupTables(port, a, b), [8, 1, null]);
    assert.deepEqual(groupTables(port, b, a), [8, 1, null]);
    assert.deepEqual(groupTables(port, a, { ...b, visit_id: null }), [1, 2]);
    assert.throws(() => groupTables(port, b, { id: 3, visit_id: 8 }));
});
test("el aviso no suena al cargar ni al refrescar repetidamente el mismo pedido listo", () => {
    const ready = [{ id: 9, visit_id: 7, status: "lista" }];
    assert.deepEqual(readyTransitions(null, ready), []);
    assert.deepEqual(readyTransitions(ready, ready), []);
    assert.deepEqual(
        readyTransitions([{ ...ready[0], status: "preparando" }], ready),
        ready,
    );
    assert.ok(
        tableSignals({ visit_id: 7 }, ready, "2026-01-01").includes(
            "Por pagar",
        ),
    );
    assert.deepEqual(
        tableSignals(
            { visit_id: null, last_paid_at: "2026-01-01 11:00:00" },
            [],
            "2026-01-01",
        ),
        ["Pagada · libre"],
    );
});
