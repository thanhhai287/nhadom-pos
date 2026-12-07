import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import { VitePWA } from 'vite-plugin-pwa';

export default defineConfig({
    plugins: [
        laravel([
            'resources/sass/app.scss',
            'resources/js/app.js',
            'resources/js/chart-config.js',
        ]),
        vue(),
        VitePWA({
            buildBase: '/build/',
            scope: '/',
            registerType: 'autoUpdate',
            injectRegister: false,
            manifestFilename: 'manifest.webmanifest',
            manifest: {
                id: '/app/pos',
                name: 'Nha Dom POS',
                short_name: 'Nha Dom POS',
                description: 'Phần mềm quản lý bán hàng tại quầy hỗ trợ ngoại tuyến',
                lang: 'vi',
                dir: 'ltr',
                start_url: '/app/pos',
                scope: '/',
                display: 'standalone',
                theme_color: '#0e873f',
                background_color: '#ffffff',
                icons: [
                    {
                        src: '/images/pwa/icon-192x192.png',
                        sizes: '192x192',
                        type: 'image/png',
                        purpose: 'any',
                    },
                    {
                        src: '/images/pwa/icon-512x512.png',
                        sizes: '512x512',
                        type: 'image/png',
                        purpose: 'any',
                    },
                    {
                        src: '/images/pwa/icon-maskable-512x512.png',
                        sizes: '512x512',
                        type: 'image/png',
                        purpose: 'maskable',
                    },
                ],
            },
            workbox: {
                // SECURITY: Never precache or fallback-cache Blade/HTML documents containing CSRF tokens
                navigateFallback: null,
                globPatterns: ['**/*.{js,css,woff,woff2,ttf,eot,svg,png,jpg,jpeg,webp,ico}'],
                globIgnores: ['**/*.html', '**/*.php', '**/manifest.json'],
                cleanupOutdatedCaches: true,
                clientsClaim: true,
                skipWaiting: true,
                runtimeCaching: [
                    {
                        urlPattern: ({ request }) =>
                            request.mode === 'navigate' || request.destination === 'document',
                        handler: 'NetworkOnly',
                    },
                    {
                        urlPattern: ({ url }) =>
                            url.pathname.startsWith('/app/') ||
                            url.pathname.startsWith('/shop') ||
                            url.pathname.startsWith('/online-orders') ||
                            url.pathname.startsWith('/shipments') ||
                            url.pathname.startsWith('/api/') ||
                            url.pathname.startsWith('/webhooks/') ||
                            url.pathname === '/login' ||
                            url.pathname === '/logout',
                        handler: 'NetworkOnly',
                    },
                    {
                        urlPattern: ({ request, url }) =>
                            url.pathname.startsWith('/build/assets/') ||
                            ['style', 'script', 'font'].includes(request.destination),
                        handler: 'CacheFirst',
                        options: {
                            cacheName: 'nhadom-static-assets-v1',
                            expiration: {
                                maxEntries: 150,
                                maxAgeSeconds: 60 * 60 * 24 * 30,
                            },
                        },
                    },
                    {
                        urlPattern: ({ request, url }) =>
                            (request.destination === 'image' && url.pathname.startsWith('/images/')) ||
                            url.pathname === '/js/datatables-vi.json',
                        handler: 'StaleWhileRevalidate',
                        options: {
                            cacheName: 'nhadom-static-media-v1',
                            expiration: {
                                maxEntries: 120,
                                maxAgeSeconds: 60 * 60 * 24 * 30,
                            },
                        },
                    },
                ],
            },
        }),
    ],
    resolve: {
        alias: {
            vue: 'vue/dist/vue.esm-bundler.js',
        },
    },
    test: {
        environment: 'jsdom',
        globals: true,
        include: ['resources/js/**/*.test.js', 'tests/js/**/*.test.js'],
    },
});
