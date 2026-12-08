import { defineConfig, loadEnv } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig(({ mode }) => {
    const env = loadEnv(mode, process.cwd(), '');
    const appPath = new URL(env.APP_URL || 'http://localhost', 'http://localhost').pathname.replace(/\/+$/, '');

    return {
        base: `${appPath}/build/`,
        plugins: [
            laravel({
                input: ['resources/css/app.css', 'resources/css/adminator.css', 'resources/js/app.js'],
                refresh: true,
                fonts: [
                    bunny('Inter', {
                        weights: [400, 500, 600, 700],
                    }),
                    bunny('Inter Tight', {
                        weights: [600, 700],
                    }),
                    bunny('JetBrains Mono', {
                        weights: [400, 500, 600],
                    }),
                ],
            }),
            tailwindcss(),
        ],
        server: {
            watch: {
                ignored: ['**/storage/framework/views/**'],
            },
        },
    };
});
