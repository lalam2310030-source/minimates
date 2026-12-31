import { build } from 'esbuild';
import { mkdir, copyFile } from 'node:fs/promises';
await mkdir('public/assets/fonts', { recursive: true });
await copyFile('node_modules/@fontsource-variable/manrope/files/manrope-latin-wght-normal.woff2', 'public/assets/fonts/manrope-latin-variable.woff2');
await copyFile('node_modules/@fontsource-variable/manrope/LICENSE', 'public/assets/fonts/Manrope-OFL.txt');
await build({ entryPoints: ['resources/js/landing/index.js'], outfile: 'public/assets/js/features/home/home.js', bundle: true, minify: true, legalComments: 'eof', target: ['es2020'] });
console.log('Built local landing animation bundle and licensed font.');
