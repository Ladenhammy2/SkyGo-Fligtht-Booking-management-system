import path from "node:path";
import react from "@vitejs/plugin-react";
import tailwindcss from "@tailwindcss/vite";
import { defineConfig } from "vite";

export default defineConfig({
  base: "/flight/admin/",
  plugins: [react(), tailwindcss()],
  resolve: {
    alias: { "@": path.resolve(__dirname, "src") },
  },
  server: {
    port: 5173,
    proxy: {
      // Sanctum SPA cookie auth needs same-site requests in dev.
      "/api": {
        target: "http://localhost:8000",
        changeOrigin: false,
      },
      "/sanctum": {
        target: "http://localhost:8000",
        changeOrigin: false,
      },
      // Reverb websockets through the same origin in dev (Echo wsPath).
      "/reverb": {
        target: "http://localhost:8080",
        ws: true,
        rewrite: (p) => p.replace(/^\/reverb/, ""),
      },
    },
  },
});
