import '../css/app.css';
import { createInertiaApp } from '@inertiajs/react';
import type { ComponentType, ReactNode } from 'react';
import { createRoot } from 'react-dom/client';

type InertiaPage = ComponentType<any> & {
    layout?: (page: ReactNode) => ReactNode;
};

const pages = import.meta.glob<{ default: InertiaPage }>('./pages/**/*.tsx');

createInertiaApp({
    resolve: async (name) => {
        const page = pages[`./pages/${name}.tsx`];

        if (!page) {
            throw new Error(`Inertia page "${name}" was not found.`);
        }

        const module = await page();

        return module.default;
    },
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
});
