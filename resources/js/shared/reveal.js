const subscriptions = new WeakMap();

// Keep content visible by default. Only a section encountered on scroll animates.
export const vReveal = {
    mounted(el) {
        if (
            !window.IntersectionObserver ||
            !window.matchMedia("(prefers-reduced-motion: no-preference)").matches
        ) return;

        let wasBelow = el.getBoundingClientRect().top >= window.innerHeight;

        const observer = new IntersectionObserver(([entry]) => {
            if (!entry.isIntersecting) {
                wasBelow ||= entry.boundingClientRect.top >= (entry.rootBounds?.bottom ?? window.innerHeight);
                return;
            }
            if (!wasBelow) return;
            observer.disconnect();
            subscriptions.delete(el);
            if (!el.contains(document.activeElement)) el.classList.add("scroll-revealed");
        });
        subscriptions.set(el, observer);
        observer.observe(el);
    },
    beforeUnmount(el) {
        subscriptions.get(el)?.disconnect();
        subscriptions.delete(el);
    },
};
