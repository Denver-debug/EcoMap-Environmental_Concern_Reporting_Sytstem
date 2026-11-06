import tailwindcss from '@tailwindcss/vite'
import react from '@vitejs/plugin-react'
import { defineConfig, loadEnv } from 'vite'

// https://vite.dev/config/
export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd(), '')
  const apiTarget = env.VITE_API_PROXY_TARGET || 'http://localhost:8000'

  return {
    plugins: [react(), tailwindcss()],
    build: {
      // MapLibre (the optional 3D view) is one ~1 MB chunk, loaded only when
      // someone opens 3D; every other chunk stays far below this.
      chunkSizeWarningLimit: 1100,
    },
    server: {
      port: 5173,
      // Same-origin API in development: cookies and CSRF work without CORS.
      // /oauth carries the Google sign-in redirects, so the session cookie
      // they set belongs to this host.
      proxy: {
        '/api': { target: apiTarget, changeOrigin: false },
        '/sanctum': { target: apiTarget, changeOrigin: false },
        '/oauth': { target: apiTarget, changeOrigin: false },
      },
    },
    preview: {
      port: 4173,
      proxy: {
        '/api': { target: apiTarget, changeOrigin: false },
        '/sanctum': { target: apiTarget, changeOrigin: false },
        '/oauth': { target: apiTarget, changeOrigin: false },
      },
    },
  }
})
