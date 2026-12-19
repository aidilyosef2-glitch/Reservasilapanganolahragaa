import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const directory = path.dirname(fileURLToPath(import.meta.url));

export default defineConfig({
    root: directory,
    plugins: [react()],
    server: {
        host: '127.0.0.1',
        port: 5173,
        proxy: {
            '/api': 'http://127.0.0.1:3001',
            '/storage': 'http://127.0.0.1:3001',
        },
    },
    build: {
        outDir: 'dist',
        emptyOutDir: true,
    },
});
