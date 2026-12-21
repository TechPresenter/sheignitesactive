import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'
import tailwindcss from '@tailwindcss/vite'

// Local XAMPP serves the app under /Sheignites/. For a root domain build with: VITE_BASE=/ npm run build
const base = process.env.VITE_BASE || '/Sheignites/'

export default defineConfig({
  base,
  plugins: [react(), tailwindcss()],
  build: {
    outDir: '../dist',
    emptyOutDir: true,
    chunkSizeWarningLimit: 700,
    // the storefront, and the admin's visual designer (opened through admin/builder.php)
    rollupOptions: { input: { index: 'index.html', designer: 'designer.html' } },
  },
  server: {
    port: 5173,
    proxy: {
      [`${base}api`]: { target: 'http://localhost', changeOrigin: true },
      [`${base}uploads`]: { target: 'http://localhost', changeOrigin: true },
    },
  },
})
