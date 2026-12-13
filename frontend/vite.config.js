import process from 'node:process'
import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'

export default defineConfig({
  plugins: [react()],
  server: {
    proxy: {
      '/api': { target: process.env.VITE_API_PROXY_TARGET || 'http://localhost:8000' },
      '/sanctum': { target: process.env.VITE_API_PROXY_TARGET || 'http://localhost:8000' },
      '/up': { target: process.env.VITE_API_PROXY_TARGET || 'http://localhost:8000' },
    },
  },
})
