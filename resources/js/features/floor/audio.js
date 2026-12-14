/** Each alert has its own melody and vibration pattern so staff can tell them apart with the phone in the pocket. */
const patterns = {
    entrada: {
        notes: [988, 0, 1175, 988, 0, 1175, 0, 0, 988, 0, 1175, 988, 0, 1175],
        rate: 0.11,
        type: "triangle",
        volume: 0.22,
        vibrate: [260, 90, 260, 220, 260, 90, 260],
    },
    cocina: {
        notes: [659, 830, 1046, 0, 659, 830, 1046],
        rate: 0.13,
        type: "triangle",
        volume: 0.2,
        vibrate: [140, 70, 140, 260, 140, 70, 140],
    },
    caja: {
        notes: [1319, 1568, 0, 1976],
        rate: 0.12,
        type: "sine",
        volume: 0.24,
        vibrate: [90, 60, 90],
    },
    entrega: {
        notes: [1046, 880, 659],
        rate: 0.14,
        type: "sine",
        volume: 0.18,
        vibrate: [60],
    },
};
export function createChime() {
    let ctx;
    async function unlock() {
        ctx ??= new AudioContext();
        if (ctx.state !== "running") await ctx.resume();
    }
    function play(kind = "entrada") {
        const pattern = patterns[kind] ?? patterns.entrada;
        if (ctx?.state !== "running") return;
        navigator.vibrate?.(pattern.vibrate);
        for (const [index, hz] of pattern.notes.entries()) {
            if (!hz) continue;
            const start = ctx.currentTime + 0.02 + index * pattern.rate,
                osc = ctx.createOscillator(),
                gain = ctx.createGain();
            osc.frequency.value = hz;
            osc.type = pattern.type;
            gain.gain.setValueAtTime(0.001, start);
            gain.gain.exponentialRampToValueAtTime(
                pattern.volume,
                start + 0.015,
            );
            gain.gain.exponentialRampToValueAtTime(0.001, start + 0.34);
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.start(start);
            osc.stop(start + 0.35);
            osc.onended = () => {
                osc.disconnect();
                gain.disconnect();
            };
        }
    }
    return {
        play,
        unlock,
        async enable(kind = "entrada") {
            await unlock();
            play(kind);
        },
    };
}
