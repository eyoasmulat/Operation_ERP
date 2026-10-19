import '../css/app.css';
import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';

createInertiaApp({
    resolve: (name) => {
        const pages = import.meta.glob('./pages/{auth/login,auth/set-password,dashboard/index,accounts/index,access/roles/index,access/roles/form,access/users/index,access/users/show,access/cross-unit/index,auth/forgot-password,auth/reset-password,organization/units/index,organization/units/form,employees/index,employees/form,employees/show}.tsx');
        const page = pages[`./pages/${name}.tsx`];

        if (!page) {
            throw new Error(`Inertia page "${name}" was not found.`);
        }

        return page();
    },
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
});
