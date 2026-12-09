
import '../css/app.css';
import { createInertiaApp, type ResolvedComponent } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import AppLayout from './layouts/app-layout';
import { configureEcho } from '@laravel/echo-react';

configureEcho({
    broadcaster: 'reverb',
});

const pages = import.meta.glob('./pages/**/*.tsx');

createInertiaApp({
    resolve: async (name) => {
        const importer = pages[`./pages/${name}.tsx`];

        if (!importer) {
            throw new Error(`Inertia page "${name}" was not found.`);
        }

        const module = (await importer()) as { default: ResolvedComponent };

        return module.default;
    },
    layout: (name) => {
        if (name.startsWith('auth/')) {
            return undefined;
        }

        return AppLayout;
    },
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
});
