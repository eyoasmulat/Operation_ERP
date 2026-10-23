import { useCallback, useState } from 'react';


export function useTab(keys: string[]): [string, (key: string) => void] {
    const read = () => {
        const hash = typeof window === 'undefined' ? '' : window.location.hash.replace('#', '');

        return keys.includes(hash) ? hash : keys[0];
    };

    const [tab, setTab] = useState<string>(read);

    const change = useCallback((key: string) => {
        setTab(key);
        window.history.replaceState(window.history.state, '', `${window.location.pathname}${window.location.search}#${key}`);
    }, []);

    return [tab, change];
}
