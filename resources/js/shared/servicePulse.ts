import type { Directive } from "vue";

type PulseSignal =
    | number
    | { stamp?: number; kind?: string }
    | undefined;

// Animate the existing element so keyboard focus survives refreshes.
const running = new WeakMap<HTMLElement, Animation>();
const tones: Record<string, string> = {
    new: "255, 179, 61",
    ready: "46, 214, 160",
    served: "142, 158, 255",
    bill: "255, 224, 122",
};
function ring(el: HTMLElement, signal: PulseSignal) {
    running.get(el)?.cancel();
    const value = typeof signal === "number" ? { stamp: signal } : signal;
    if (!value?.stamp || !el.animate) return;
    const tone = tones[value.kind ?? ""] ?? "255, 186, 48";
    // Phones ring even when Windows animations are off: keep a small pulse and a bright glow.
    const reduced = matchMedia("(prefers-reduced-motion: reduce)").matches;
    const shifts = reduced
        ? [0, -3, 3, -2, 2, -1, 1, 0]
        : [0, -7, 7, -6, 6, -5, 5, -3, 3, 0];
    const frames: Keyframe[] = shifts.map((shift) => ({
        transform: `translateX(${shift}px) rotate(${shift * 0.28}deg) scale(${shift === 0 ? 1 : 1.02})`,
        boxShadow: shift
            ? `0 0 0 ${Math.abs(shift) * 1.4}px rgba(${tone}, 0.75)`
            : `0 0 0 0 rgba(${tone}, 0)`,
    }));
    frames.push({
        transform: "translateX(0) rotate(0) scale(1.045)",
        boxShadow: `0 0 0 9px rgba(${tone}, 0.85)`,
    });
    frames.push({
        transform: "translateX(0) rotate(0) scale(1)",
        boxShadow: `0 0 0 0 rgba(${tone}, 0)`,
    });
    running.set(
        el,
        el.animate(frames, {
            duration: reduced ? 820 : 1400,
            easing: "ease-in-out",
            iterations: 2,
        }),
    );
}
export const vServicePulse: Directive<HTMLElement, PulseSignal> = {
    mounted: (el, binding) => ring(el, binding.value),
    updated: (el, binding) => {
        if (binding.value !== binding.oldValue) ring(el, binding.value);
    },
    unmounted: (el) => running.get(el)?.cancel(),
};
