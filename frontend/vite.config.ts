import { defineConfig, loadEnv } from 'vite';
import react from '@vitejs/plugin-react';

export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd(), '');
  const apiTarget = env.VITE_API_TARGET || 'http://127.0.0.1:8018';

  return {
    // 构建产物由 php think apidoc:publish 复制到 public/apidoc-static，
    // SPA 挂载页在 /apidoc，静态资源走 /apidoc-static/*
    base: '/apidoc-static/',
    plugins: [react()],
    server: {
      port: 5199,
      proxy: {
        '/apidoc': {
          target: apiTarget,
          changeOrigin: true,
        },
      },
    },
    build: {
      outDir: 'dist',
      sourcemap: false,
    },
  };
});
