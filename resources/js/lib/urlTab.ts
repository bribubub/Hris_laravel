export function getTabFromUrl<T extends string>(
    url: string,
    allowed: readonly T[],
    fallback: T
): T {
    const queryIndex = url.indexOf('?');
    if (queryIndex === -1) {
        return fallback;
    }

    const params = new URLSearchParams(url.slice(queryIndex + 1));
    const tab = params.get('tab');

    if (tab && (allowed as readonly string[]).includes(tab)) {
        return tab as T;
    }

    return fallback;
}
