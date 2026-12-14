import { ref, shallowRef, onBeforeUnmount } from "vue";
export interface DragFrame { x:number; y:number; width:number; tile:HTMLElement }

/** One pointer gesture for mouse, pen and touch. Only a successful drop calls the domain command. */
export function useTransfer<T extends { id: number }>(
    accept: (item: T, key: string) => boolean,
    commit: (item: T, key: string) => Promise<unknown> | unknown,
) {
    const dragged = shallowRef<T | null>(null),
        hovered = ref<string | null>(null),
        preview = shallowRef<DragFrame | null>(null);
    let lift: {tile:HTMLElement; width:number; dx:number;dy:number}|null=null;
    let pointer: number | null = null,
        point: Pick<PointerEvent, "clientX" | "clientY"> | null = null,
        scrolling = 0,
        origin: { x: number; y: number } | null = null,
        moved = false,
        suppressClickUntil = 0;
    const reset = () => {
        dragged.value = null;
        preview.value = null;
        hovered.value = null;
        pointer = null;
        point = null;
        origin = null;
        lift=null;
        moved = false;
        cancelAnimationFrame(scrolling);
        scrolling = 0;
    };
    function start(item: T) {
        dragged.value = { ...item };
    }
    async function finish(target?: string) {
        const item = dragged.value;
        reset();
        if (!item || target == null || !accept(item,target)) return;
        const destination=document.querySelector<HTMLElement>(`[data-drop-key="${CSS.escape(target)}"]`);
        const result=await commit(item,target);
        if(result && destination?.isConnected) {
            const reduced=matchMedia('(prefers-reduced-motion: reduce)').matches;
            destination.animate(reduced
                ? [{transform:'scale(1)',boxShadow:'0 0 0 0 rgba(32,161,191,0)'},{transform:'scale(1.02)',boxShadow:'0 0 0 6px rgba(32,161,191,0.6)'},{transform:'scale(1)',boxShadow:'0 0 0 0 rgba(32,161,191,0)'}]
                : [{scale:'.96',boxShadow:'0 0 0 5px #20a1bf88'},{scale:'1.025'},{scale:'1'}],
                {duration:reduced?420:470,easing:'ease-out'});
        }
    }
    const hit = (e: Pick<PointerEvent, "clientX" | "clientY">) =>
        document
            .elementFromPoint(e.clientX, e.clientY)
            ?.closest<HTMLElement>("[data-drop-key]")?.dataset.dropKey;
    function track() {
        if (!point || pointer === null || !lift) return;
        const speed = point.clientY < 64 ? -10 : point.clientY > innerHeight - 64 ? 10 : 0;
        if (speed) window.scrollBy(0, speed);
        const key = hit(point);
        const x=point.clientX-lift.dx,y=point.clientY-lift.dy;
        if(preview.value?.x!==x||preview.value?.y!==y)preview.value={x,y,width:lift.width,tile:lift.tile};
        hovered.value =
            key && dragged.value && accept(dragged.value, key) ? key : null;
        scrolling = requestAnimationFrame(track);
    }
    function source(item: T, enabled = true, wholeCard = false) {
        return {
            draggable: false,
            "data-transferable": enabled ? "" : undefined,
            onPointerdown: (e: PointerEvent) => {
                if (
                    !enabled ||
                    !e.isPrimary ||
                    e.button !== 0 ||
                    !(e.currentTarget instanceof HTMLElement) ||
                    (!wholeCard &&
                        e.target instanceof Element &&
                        e.target.closest("button,input,a,select")) ||
                    pointer!==null
                )
                    return;
                pointer = e.pointerId;
                origin = { x: e.clientX, y: e.clientY };
                const box=e.currentTarget.getBoundingClientRect();
                lift={tile:e.currentTarget,width:box.width,dx:e.clientX-box.left,dy:e.clientY-box.top};
                start(item);
                e.currentTarget.setPointerCapture(pointer);
            },
            onPointermove: (e: PointerEvent) => {
                if (pointer !== e.pointerId || !origin) return;
                if (
                    !moved &&
                    Math.hypot(e.clientX - origin.x, e.clientY - origin.y) < 5
                )
                    return;
                moved = true;
                point = { clientX: e.clientX, clientY: e.clientY };
                const key = hit(point);
                hovered.value =
                    key && accept(dragged.value!, key) ? key : null;
                if (!scrolling) track();
            },
            onPointerup: (e: PointerEvent) => {
                if (pointer !== e.pointerId) return;
                if (!moved) {
                    reset();
                    return;
                }
                suppressClickUntil = performance.now() + 350;
                e.preventDefault();
                finish(hit(e));
            },
            onClickCapture: (e: MouseEvent) => {
                if (e.detail && performance.now() < suppressClickUntil) {
                    e.stopImmediatePropagation();
                    e.preventDefault();
                }
            },
            onPointercancel: (e: PointerEvent) => {
                if (pointer === e.pointerId) reset();
            },
            onLostpointercapture: (e: PointerEvent) => {
                if (pointer === e.pointerId) reset();
            },
        };
    }
    function target(value: string | number) {
        const key = String(value);
        return {
            "data-drop-key": key,
        };
    }
    onBeforeUnmount(reset);
    return { dragged, hovered, preview, source, target };
}
