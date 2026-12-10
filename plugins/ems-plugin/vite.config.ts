import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import { resolve } from 'path';
import { writeFileSync } from 'fs';

const buildTimestamp = new Date().toISOString();

function buildManifestPlugin() {
    return {
        name: 'ems-build-manifest',
        closeBundle() {
            const manifest = { built_at: buildTimestamp };
            writeFileSync(
                resolve( __dirname, 'assets/build-manifest.json' ),
                JSON.stringify( manifest, null, 2 )
            );
        },
    };
}

export default defineConfig({
    plugins: [react(), buildManifestPlugin()],
    define: {
        __EMS_BUILD_ID__: JSON.stringify(buildTimestamp),
    },
    build: {
        outDir: resolve( __dirname, 'assets/js' ),
        emptyOutDir: true,
        sourcemap: false,
        chunkSizeWarningLimit: 1000,
        rollupOptions: {
            input: {
                'expedition-board':  resolve( __dirname, 'resources/js/admin/expedition-board/index.tsx' ),
                'signups-board':     resolve( __dirname, 'resources/js/admin/signups-board/index.tsx' ),
                'email-templates':   resolve( __dirname, 'resources/js/admin/email-templates/index.tsx' ),
                'volunteers':        resolve( __dirname, 'resources/js/admin/volunteers/index.tsx' ),
                'volunteer-signup':   resolve( __dirname, 'resources/js/admin/volunteers/signup-wizard.tsx' ),
                'volunteer-portal':   resolve( __dirname, 'resources/js/volunteer-portal/index.tsx' ),
                'ems-portal':         resolve( __dirname, 'resources/js/portal/index.tsx' ),
                'ems-offer-confirm':  resolve( __dirname, 'resources/js/offer-confirm/index.tsx' ),
                'leader-dashboard':   resolve( __dirname, 'resources/js/leader-dashboard/index.tsx' ),
                'leader-invite':      resolve( __dirname, 'resources/js/admin/leader-invite/index.tsx' ),
                'fluent-forms-sync':  resolve( __dirname, 'resources/js/fluent-forms/index.ts' ),
                'route-card-studio': resolve( __dirname, 'resources/js/route-card/standalone/index.tsx' ),
            },
            output: {
                entryFileNames: '[name].js',
                chunkFileNames: '[name]-[hash].js',
                assetFileNames: '[name].[ext]',
                manualChunks: undefined,
            },
        },
    },
});
