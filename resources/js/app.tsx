import './bootstrap';

import '../css/app.css';
import { StrictMode, type ComponentType, type ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import { createInertiaApp } from '@inertiajs/react';
import Layout from './components/Layout';

type PageModule = { default: ComponentType & { layout?: (page: ReactNode) => ReactNode } };

createInertiaApp({
    title: (title) => (title ? `${title} · TrackFlow` : 'TrackFlow'),
    progress: { color: 'var(--brand)', delay: 150 },
    resolve: async (name) => {
        const pages = import.meta.glob<PageModule>('./Pages/**/*.tsx');
        const page = pages[`./Pages/${name}.tsx`];

        if (!page) {
            throw new Error(`Page not found: ${name}`);
        }

        const module = await page();
        module.default.layout ??= (content) => <Layout>{content}</Layout>;

        return module.default;
    },
    setup({ el, App, props }) {
        createRoot(el!).render(
            <StrictMode>
                <App {...props} />
            </StrictMode>,
        );
    },
});
