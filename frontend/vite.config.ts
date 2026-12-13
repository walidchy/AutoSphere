import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'
import tailwind from '@tailwindcss/vite'
import { fileURLToPath } from 'node:url'

const target = process.env.AUTOSPHERE_API_URL || 'http://127.0.0.1:8000'
const proxy = { '/api': { target, changeOrigin: false }, '/sanctum': { target, changeOrigin: false } }

export default defineConfig(({ mode }) => ({
  plugins: [react(), tailwind()],
  ...(mode === 'portfolio' ? {
    root: fileURLToPath(new URL('./src/portfolio', import.meta.url)),
    publicDir: fileURLToPath(new URL('./public', import.meta.url)),
    base: './',
    build: { outDir: fileURLToPath(new URL('./dist-portfolio', import.meta.url)), emptyOutDir: true },
  } : {}),
  server: { proxy },
  preview: { proxy },
}))
