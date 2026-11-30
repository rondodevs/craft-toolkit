import type { Plugin } from 'vite'
import { fileURLToPath } from 'node:url'
import vue from '@vitejs/plugin-vue'
import UnoCSS from 'unocss/vite'
import AutoImport from 'unplugin-auto-import/vite'
import Components from 'unplugin-vue-components/vite'
import { defineConfig } from 'vite'

const app = fileURLToPath(new URL('./app', import.meta.url))

/**
 * One ES module loaded on every CP page by ToolkitAsset: it only mounts the islands, each
 * island is its own chunk. Fixed names, since Craft publishes the folder as it is.
 */
/**
 * Craft loads toolkit.js with `?v=`: a chunk that imports anything from it loads a second copy
 * without the query, which runs main.ts again and mounts every island twice (an island then breaks,
 * as the block presets button did). The build fails instead: what both need goes in its own chunk,
 * imported dynamically from main.ts's files.
 */
function entryStaysAlone(): Plugin {
  return {
    name: 'toolkit-entry-stays-alone',
    generateBundle(_, bundle) {
      const importers = Object.values(bundle)
        .filter(file => file.type === 'chunk' && !file.isEntry && file.imports.includes('toolkit.js'))
        .map(file => `${file.fileName} (${(file as { importedBindings?: Record<string, string[]> }).importedBindings?.['toolkit.js']?.join(', ') ?? '?'})`)

      if (importers.length)
        this.error(`These chunks import from toolkit.js, which would load it twice:\n${importers.join('\n')}\nImport what they share dynamically from the files of main.ts.`)
    },
  }
}

export default defineConfig(({ mode }) => ({
  // Chunks load next to toolkit.js, wherever Craft publishes it (cpresources/<hash>/)
  base: './',
  plugins: [
    entryStaysAlone(),
    vue(),
    UnoCSS(),
    // Imports as in the Nuxt projects: Vue, VueUse and our composables/utils without import lines
    AutoImport({
      imports: ['vue', '@vueuse/core'],
      dirs: [`${app}/composables`, `${app}/utils`],
      dts: `${app}/types/auto-imports.d.ts`,
      vueTemplate: true,
    }),
    Components({
      dirs: [`${app}/components`],
      directoryAsNamespace: false,
      dts: `${app}/types/components.d.ts`,
    }),
  ],
  resolve: {
    alias: { '~': app },
  },
  build: {
    outDir: 'src/web/dist',
    emptyOutDir: true,
    minify: mode !== 'development',
    sourcemap: mode === 'development',
    cssCodeSplit: false,
    modulePreload: false,
    rolldownOptions: {
      input: `${app}/main.ts`,
      output: {
        entryFileNames: 'toolkit.js',
        chunkFileNames: 'chunks/[name]-[hash].js',
        assetFileNames: 'toolkit[extname]',
        // Craft loads toolkit.js with `?v=`: a chunk importing anything from it would load a
        // second copy, and mount every island twice. Vite's preload helper gets its own chunk.
        codeSplitting: {
          groups: [{ name: 'preload', test: /preload-helper/ }],
        },
      },
    },
  },
}))
