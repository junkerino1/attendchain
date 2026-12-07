import { defineConfig, loadEnv } from 'vite';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig(({ mode }) => {
  const { current_term } = loadEnv(mode, process.cwd(), 'current_term');
  return {
    base: '/',
    appType: 'spa',
    // Expose this one public setting; keep other unprefixed environment values private.
    define: { 'import.meta.env.current_term': JSON.stringify(current_term ?? '') },
    plugins: [react(), tailwindcss()],
    server: { port: 3000 },
  };
});
