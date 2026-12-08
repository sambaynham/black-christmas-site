import { fileURLToPath } from 'node:url';
import typescript from '@rollup/plugin-typescript';
import { compile } from 'sass';

const stylesheet = fileURLToPath(new URL('./assets/styles/playlist.scss', import.meta.url));

export default {
  input: {
    'playlist-styles': stylesheet,
    'playlist-share': './assets/scripts/playlist-share.ts',
    'playlist-spotify': './assets/scripts/playlist-spotify.ts',
  },
  output: { dir: 'public/build', format: 'es' },
  plugins: [{
    name: 'playlist-scss',
    transform(_source, id) {
      if (id !== stylesheet) {
        return null;
      }

      const result = compile(id, {
        loadPaths: ['node_modules'],
        style: 'compressed',
        quietDeps: true,
        silenceDeprecations: ['import'],
      });

      for (const url of result.loadedUrls) {
        if (url.protocol === 'file:') {
          this.addWatchFile(fileURLToPath(url));
        }
      }

      this.emitFile({ type: 'asset', fileName: 'playlist.css', source: result.css });
      return { code: '', map: null };
    },
    generateBundle(_options, bundle) {
      // The entry is Sass. Keep the stylesheet and discard Rollup's empty entry chunk.
      for (const [name, output] of Object.entries(bundle)) {
        if (output.type === 'chunk' && output.facadeModuleId === stylesheet) {
          delete bundle[name];
        }
      }
    },
  }, typescript()],
  onwarn(warning, warn) {
    if (warning.code !== 'EMPTY_BUNDLE') {
      warn(warning);
    }
  },
};
