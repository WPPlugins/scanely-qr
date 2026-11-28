const fs = require('node:fs');
const path = require('node:path');
require('esbuild').buildSync({entryPoints:['src/qr.js'],bundle:true,minify:true,platform:'browser',format:'iife',globalName:'ScanelyQR',outfile:'assets/vendor/qr.js'});
for (const [source,target] of [
 ['qrcode/LICENSE','qrcode-LICENSE'],
 ['jszip/dist/jszip.min.js','jszip.min.js'],['jszip/LICENSE.markdown','jszip-LICENSE'],
 ['jspdf/dist/jspdf.umd.min.js','jspdf.umd.min.js'],['jspdf/LICENSE','jspdf-LICENSE']
]) fs.copyFileSync(path.join('node_modules',source),path.join('assets/vendor',target));
