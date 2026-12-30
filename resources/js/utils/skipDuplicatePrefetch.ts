type InertiaVisitEvent = CustomEvent<{ visit: { url: URL; prefetch: boolean; async: boolean } }>;

/**
 * A link that is clicked shortly after the mouse reached it is still prefetched by Inertia while
 * the visit is already running. Inertia then applies that second response to the page that was
 * just opened, which mounts it again: opened dropdowns close and typed text is lost.
 * Skip the prefetch when the same page is already being visited.
 */
export function skipDuplicatePrefetch(): () => void {
    let visitingUrl: string | null = null;

    const onStart = (event: Event): void => {
        const { visit } = (event as InertiaVisitEvent).detail;
        if (!visit.prefetch && !visit.async) {
            visitingUrl = visit.url.href;
        }
    };

    const onFinish = (event: Event): void => {
        const { visit } = (event as InertiaVisitEvent).detail;
        // An interrupted visit can finish after the next one has started.
        if (!visit.async && visit.url.href === visitingUrl) {
            visitingUrl = null;
        }
    };

    const onBefore = (event: Event): void => {
        const { visit } = (event as InertiaVisitEvent).detail;
        if (visit.prefetch && visit.url.href === visitingUrl) {
            event.preventDefault();
        }
    };

    document.addEventListener('inertia:start', onStart);
    document.addEventListener('inertia:finish', onFinish);
    document.addEventListener('inertia:before', onBefore);

    return () => {
        document.removeEventListener('inertia:start', onStart);
        document.removeEventListener('inertia:finish', onFinish);
        document.removeEventListener('inertia:before', onBefore);
    };
}
