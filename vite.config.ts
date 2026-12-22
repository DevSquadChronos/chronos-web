import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import { sentryVitePlugin } from '@sentry/vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import laravel from 'laravel-vite-plugin';
import { defineConfig, loadEnv } from 'vite';

/**
 * Version of the nearest release tag (`vX.Y.Z`), without the "v". Read from git
 * in a clone. Archive deploys (Envoyer, ZIP downloads) have no .git, so git
 * stamps the tag into .git-version when it builds the archive (export-subst).
 * "0.0.0" when neither has a tag.
 */
function releaseVersion(): string {
    let describe: string;

    try {
        describe = execFileSync(
            'git',
            ['describe', '--tags', '--abbrev=0', '--match', 'v*'],
            { encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] },
        );
    } catch {
        describe = readFileSync('.git-version', 'utf8');
    }

    // An archive of an untagged commit reads "v1.2.0-5-gabc1234".
    const tag = describe.trim().replace(/-\d+-g[0-9a-f]+$/, '');

    return /^v\d+\.\d+\.\d+/.test(tag) ? tag.slice(1) : '0.0.0';
}

export default defineConfig(({ mode }) => {
    const env = loadEnv(mode, process.cwd(), '');

    // Source maps are only generated and uploaded when a Sentry auth token is
    // available, so ordinary local builds stay fast and never leak sources.
    const uploadsSourceMaps = Boolean(env.SENTRY_AUTH_TOKEN);

    return {
        define: {
            __APP_VERSION__: JSON.stringify(releaseVersion()),
        },
        build: {
            sourcemap: uploadsSourceMaps ? 'hidden' : false,
        },
        plugins: [
            laravel({
                input: ['resources/css/app.css', 'resources/js/app.tsx'],
                refresh: true,
            }),
            inertia(),
            react({
                babel: {
                    plugins: ['babel-plugin-react-compiler'],
                },
            }),
            tailwindcss(),
            wayfinder({
                formVariants: true,
            }),
            ...(uploadsSourceMaps
                ? [
                      sentryVitePlugin({
                          org: env.SENTRY_ORG || 'devsquad',
                          project: env.SENTRY_PROJECT || 'dtt-admin',
                          authToken: env.SENTRY_AUTH_TOKEN,
                          release: { name: env.SENTRY_RELEASE || undefined },
                      }),
                  ]
                : []),
        ],
    };
});
