const calendar = new Intl.DateTimeFormat("es-PE", {
    day: "numeric",
    month: "short",
    year: "numeric",
    timeZone: "UTC",
});

export function payrollDate(value) {
    return value ? calendar.format(new Date(`${value.slice(0, 10)}T00:00:00Z`)) : "Sin dato";
}

export function workDuration(minutes) {
    const hours = Math.floor(minutes / 60);
    const rest = minutes % 60;
    return [hours ? `${hours} h` : "", rest ? `${rest} min` : ""].filter(Boolean).join(" ") || "0 min";
}

export function hasScheduledPay(person) {
    return !!person.terms && (person.status !== "archived" || person.terms.due_on <= person.archived_on);
}

export function payrollAgenda(employees, today) {
    const expected = employees.filter(hasScheduledPay).sort((a, b) =>
        a.terms.due_on.localeCompare(b.terms.due_on) || a.name.localeCompare(b.name, "es-PE"),
    );
    const due = expected.filter((person) => person.terms.due_on <= today);
    const overdue = due.filter((person) => person.terms.due_on < today).length;
    return {
        expected,
        overdue,
        dueToday: due.length - overdue,
        upcoming: expected.length - due.length,
        dueTotal: due.reduce((total, person) => total + Number(person.terms.amount), 0),
    };
}
