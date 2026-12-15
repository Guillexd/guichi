import { ref, reactive, computed } from "vue";
import { fmtTable, tablesLabel } from "../shared/format.js";
import { ticketActivity } from "../features/orders/activity.ts";
import { pendingAccounts } from "../features/finance/register.js";
import { changedSections } from "../shared/sync.js";

/** The presenter consumes named repositories and notification ports; no HTTP or browser audio dependencies. */
export function createWorkspace({ boot, repos, subscribe, chime }) {
    const { user, today, demo } = boot,
        admin = user?.role === "administrador",
        service = admin || user?.role === "mesero",
        office = admin || user?.role === "gerente",
        kitchen = admin || user?.role === "cocinero";
    const page = ref(user?.role === "cocinero" ? "Cocina" : "Salón"),
        date = ref(today),
        notice = ref(null),
        live = ref(false),
        busy = ref(false),
        initialLoading = ref(true),
        offline = ref(false),
        sound = ref(true);
    const state = reactive(
        Object.fromEntries(
            [
                "tables",
                "installments",
                "tickets",
                "products",
                "ingredients",
                "menuCategories",
                "movements",
                "days",
                "entries",
                "top",
                "employees",
                "leaves",
                "history",
            ].map((k) => [k, []]),
        ),
    );
    const tableNames = (id) =>
        state.tables
            .filter((t) => t.visit_id === id)
            .map((t) => fmtTable(t.number))
            .join(" + ");
    const registerQueue = computed(() =>
        office
            ? pendingAccounts(state.tables, state.tickets, state.installments)
            : [],
    );
    const payrollDue = computed(() => office && state.payroll
        ? state.payroll.overdue + state.payroll.dueToday
        : 0);
    const signals = reactive({ tickets: {}, visits: {}, bills: {} });
    const announcements=ref([]);
    let sequence = 0;
    const timers = new Map();
    function dismissAnnouncement(id){
        clearTimeout(timers.get(`alert:${id}`));timers.delete(`alert:${id}`);
        announcements.value=announcements.value.filter(a=>a.stamp!==id);
    }
    function announce(kind,label,detail){
        const stamp=++sequence;
        if(announcements.value.length>=3)dismissAnnouncement(announcements.value.at(-1).stamp);
        announcements.value=[{kind,label,detail,stamp},...announcements.value];
        timers.set(`alert:${stamp}`,setTimeout(()=>dismissAnnouncement(stamp),9500));
    }
    function mark(bucket, id, activity) {
        const key = `${bucket}:${id}`;
        clearTimeout(timers.get(key));
        signals[bucket][id] = { ...activity, stamp: ++sequence };
        timers.set(
            key,
            setTimeout(() => {
                delete signals[bucket][id];
                timers.delete(key);
            }, 5200),
        );
    }
    const boardSections = ["service", ...(service || office ? ["catalog", "shift"] : []), ...(office ? ["payroll"] : [])];
    const viewSections = { Caja: "finance", Insumos: "inventory", Equipo: "staff" };
    const pendingSections = new Set();
    let running, loaded = false, timer, payrollTimer;
    function tell(text, error = false) {
        notice.value = { text, error };
        clearTimeout(timer);
        timer = setTimeout(() => (notice.value = null), error ? 9000 : 4500);
    }
    function refresh(sections) {
        for (const section of sections ?? [...boardSections, ...Object.values(viewSections)]) pendingSections.add(section);
        if (pendingSections.size && !running) {
            running = Promise.resolve().then(async () => {
                try {
                    while (pendingSections.size) {
                        const batch = [...pendingSections];
                        pendingSections.clear();
                        await synchronize(batch);
                    }
                } finally {
                    running = undefined;
                }
            });
        }
        return running;
    }
    function refreshView() {
        const section = viewSections[page.value];
        if (section) return refresh([section]);
    }
    async function synchronize(sections) {
        const boardNeeded = boardSections.filter((section) => sections.includes(section));
        const screen = page.value;
        const day = date.value;
        const detail = viewSections[screen];
        const loadDetail = sections.includes(detail) && repos[detail]?.snapshot;
        if (!boardNeeded.length && !loadDetail) return;
        try {
            const [board, extra] = await Promise.all([
                boardNeeded.length ? repos.floor.snapshot(boardNeeded) : {},
                loadDetail ? repos[detail].snapshot(day) : {},
            ]);
            const events = Array.isArray(board.tickets) ? ticketActivity(
                loaded ? state.tickets : null,
                board.tickets,
            ) : [];
            const oldBills = new Set(registerQueue.value.map((b) => b.id));
            const previousPayroll = state.payroll;
            const wasLoaded = loaded;
            Object.assign(state, board);
            if (page.value === screen && date.value === day) Object.assign(state, extra);
            if (Array.isArray(board.tickets)) loaded = true;
            offline.value = false;
            if (board.payrollNextAt) {
                clearTimeout(payrollTimer);
                const delay = board.payrollNextAt - Date.now();
                if (delay > 0) payrollTimer = setTimeout(() => {
                    if (live.value) refresh(["payroll"]);
                }, delay + 1000);
            }
            if (office && board.payroll && payrollDue.value && (
                previousPayroll?.today !== board.payroll.today ||
                board.payroll.dueToday > (previousPayroll?.dueToday ?? 0) ||
                board.payroll.overdue > (previousPayroll?.overdue ?? 0)
            )) {
                const details = [
                    board.payroll.overdue ? `${board.payroll.overdue} en atraso` : null,
                    board.payroll.dueToday ? `${board.payroll.dueToday} para hoy` : null,
                ].filter(Boolean).join(" y ");
                announce("salary", "Sueldos por pagar", `${details}. Revisa la agenda en Equipo.`);
            }
            // Cada aviso se enruta a la estación que debe actuar, no a todo el equipo.
            const station = { new: kitchen, edited: kitchen, ready: service };
            for (const event of events) {
                const activity = { ...event, tables: tableNames(event.visit) };
                mark("tickets", event.id, activity);
                mark("visits", event.visit, activity);
                if (station[event.kind]) announce(event.kind, event.label, `${tablesLabel(activity.tables)} · Comanda #${event.id}`);
            }
            const arrivals = wasLoaded
                ? registerQueue.value.filter((b) => !oldBills.has(b.id))
                : [];
            if (arrivals.length) {
                for (const bill of arrivals)
                    mark("bills", bill.id, { label: "Nueva cuenta" });
                announce("bill", arrivals.length === 1 ? "Cuenta lista para cobrar" : "Cuentas listas para cobrar",
                    arrivals.map((bill) => tablesLabel(bill.numbers.map(fmtTable).join(" + "))).join(" · "));
            }
            if (sound.value) {
                if (arrivals.length) chime.play("caja");
                else if (station.new && events.some(e => e.kind === 'new')) chime.play('entrada');
                else if (station.edited && events.some(e => e.kind === 'edited')) chime.play('entrada');
                else if (station.ready && events.some(e => e.kind === 'ready')) chime.play('cocina');
            }
        } catch (e) {
            offline.value = true;
            tell(e.message, true);
        } finally {
            initialLoading.value = false;
        }
    }
    async function run(operation, message) {
        if (busy.value) return null;
        busy.value = true;
        try {
            const result = await operation();
            await refresh(result?.[changedSections]);
            tell(message);
            return result;
        } catch (e) {
            if (e.status === 409) await refresh();
            tell(e.message, true);
            return null;
        } finally {
            busy.value = false;
        }
    }
    async function toggleSound() {
        if (sound.value) {
            sound.value = false;
            return;
        }
        try {
            await chime.enable(
                page.value === "Caja"
                    ? "caja"
                    : page.value === "Cocina"
                      ? "entrada"
                      : "cocina",
            );
            sound.value = true;
        } catch {
            tell("El navegador no permitió activar el audio.", true);
        }
    }
    function unlockSound() {
        chime.unlock?.().catch(() => {});
    }
    return {
        repos,
        user,
        today,
        demo,
        admin,
        service,
        office,
        kitchen,
        page,
        date,
        notice,
        live,
        busy,
        initialLoading,
        offline,
        sound,
        state,
        tableNames,
        refresh,
        refreshView,
        run,
        tell,
        toggleSound,
        unlockSound,
        registerQueue,
        payrollDue,
        signals,
        announcements,dismissAnnouncement,
        pending: computed(
            () => state.tickets.filter((t) => t.status === "pendiente").length,
        ),
        connect: () => {
            const stop = subscribe(refresh, (v) => (live.value = v));
            return () => {
                stop();
                timers.forEach(clearTimeout);
                timers.clear();
                clearTimeout(timer);
                clearTimeout(payrollTimer);
            };
        },
    };
}
