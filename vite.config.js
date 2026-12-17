import { defineConfig } from 'vite';

export default defineConfig({
    publicDir: false,
    build: {
        outDir: 'public/build',
        emptyOutDir: true,
        rollupOptions: {
            input: 'assets/js/app.jsx',
            output: { entryFileNames: 'app.js', assetFileNames: 'app[extname]' },
        },
    },
});
