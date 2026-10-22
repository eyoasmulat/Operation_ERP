import { useEffect, useState } from 'react';
import { usePage } from '@inertiajs/react';


export function useInertiaProps<T>(url: string, enabled: boolean) {
    const version = usePage().version;
    const [props, setProps] = useState<T | null>(null);
    const [failed, setFailed] = useState(false);

    useEffect(() => {
        if (!enabled) {
            return;
        }

        const controller = new AbortController();
        setProps(null);
        setFailed(false);

        fetch(url, {
            credentials: 'same-origin',
            signal: controller.signal,
            headers: {
                Accept: 'text/html, application/xhtml+xml',
                'X-Requested-With': 'XMLHttpRequest',
                'X-Inertia': 'true',
                ...(version ? { 'X-Inertia-Version': version } : {}),
            },
        })
            .then((response) => {
                if (!response.ok) {
                    throw new Error(String(response.status));
                }

                return response.json() as Promise<{ props: T }>;
            })
            .then((page) => setProps(page.props))
            .catch((error: Error) => {
                if (error.name !== 'AbortError') {
                    setFailed(true);
                }
            });

        return () => controller.abort();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [enabled, url]);

    return { props, failed };
}
