import * as esbuild from './node_modules/esbuild/lib/main.js';
await esbuild.build({
  entryPoints: ['src/index.js'],
  bundle: true,
  minify: true,
  format: 'iife',
  outfile: 'static/js/main.58f96a9b.js',
  loader: { '.js':'jsx','.jsx':'jsx','.css':'css','.png':'dataurl','.svg':'dataurl','.ico':'dataurl','.json':'json' },
  define: { 'process.env.NODE_ENV':'"production"','process.env.PUBLIC_URL':'""' },
  jsx: 'automatic',
  target: ['es2020'],
  logLevel: 'info',
});
console.log('Done.');
