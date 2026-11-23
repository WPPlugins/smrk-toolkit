import { defineConfig } from 'vite';

export default defineConfig({
  build: {
    manifest: true,
    outDir: 'assets/dist',
    emptyOutDir: true,
    rollupOptions: {
      input: {
        admin: 'resources/js/admin.js',
        'duplicate-editor': 'resources/js/duplicate-editor.js',
        'seo-meta-box': 'resources/js/seo-meta-box.js',
        'seo-settings': 'resources/js/seo-settings.js',
        reorder: 'resources/js/reorder.js',
        'cookie-consent': 'resources/js/cookie-consent.js',
        'cookie-consent-admin': 'resources/js/cookie-consent-admin.js',
        'breadcrumbs-admin': 'resources/js/breadcrumbs-admin.js',
        'media-folders': 'resources/js/media-folders.js',
        'two-factor-profile': 'resources/js/two-factor-profile.js',
      },
    },
  },
});
