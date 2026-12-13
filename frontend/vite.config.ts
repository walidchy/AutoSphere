import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'
import tailwind from '@tailwindcss/vite'

const target = process.env.AUTOSPHERE_API_URL || 'http://127.0.0.1:8000'
const proxy = { '/api': { target, changeOrigin: false }, '/sanctum': { target, changeOrigin: false } }

export default defineConfig({
  plugins: [react(), tailwind()],
  server: { proxy },
  preview: { proxy },
})
