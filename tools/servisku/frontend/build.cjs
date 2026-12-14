'use strict';
// Jalankan setelah npm ci --ignore-scripts di direktori ini. Hanya dibutuhkan saat mengubah gaya.
const path=require('node:path'),fs=require('node:fs');
const {createRequire}=require('node:module');
const deps=createRequire(path.join(process.argv[2]||__dirname,'package.json'));
const root=path.resolve(__dirname,'../../..');
const config={
    darkMode: "class",
    theme: {
        extend: {
            "colors": {
                "secondary-fixed": "#e1e2e8",
                "on-secondary-fixed-variant": "#595c61",
                "tertiary-fixed": "#dbdefe",
                "surface-dim": "#cfdce3",
                "primary-fixed-dim": "#b9d7ff",
                "outline-variant": "#a9b4b9",
                "surface-bright": "#f7f9fb",
                "on-primary-fixed-variant": "#395e87",
                "on-error": "#fff7f6",
                "on-tertiary": "#faf8ff",
                "tertiary": "#5a5d78",
                "surface-container-low": "#f0f4f7",
                "secondary-container": "#e1e2e8",
                "inverse-on-surface": "#9a9d9f",
                "surface-container-lowest": "#ffffff",
                "on-secondary": "#f7f9ff",
                "error": "#9f403d",
                "inverse-surface": "#0b0f10",
                "on-secondary-fixed": "#3d3f44",
                "inverse-primary": "#a5c9f8",
                "on-surface-variant": "#566166",
                "on-tertiary-fixed": "#383c55",
                "on-tertiary-container": "#4b4e69",
                "secondary": "#5c5f64",
                "surface-variant": "#d9e4ea",
                "on-primary-fixed": "#194169",
                "surface": "#f7f9fb",
                "surface-tint": "#3c608a",
                "on-primary-container": "#2f547c",
                "on-primary": "#f5f7ff",
                "surface-container-high": "#e1e9ee",
                "on-secondary-container": "#4f5257",
                "surface-container": "#e8eff3",
                "secondary-fixed-dim": "#d3d4da",
                "tertiary-dim": "#4e516c",
                "surface-container-highest": "#d9e4ea",
                "tertiary-container": "#dbdefe",
                "primary": "#3c608a",
                "primary-hover": "#2f547d",
                "primary-container": "#d2e4ff",
                "secondary-dim": "#505358",
                "primary-fixed": "#d2e4ff",
                "background": "#f7f9fb",
                "primary-dim": "#2f547d",
                "on-surface": "#2a3439",
                "on-background": "#2a3439",
                "tertiary-fixed-dim": "#cdd0ef",
                "error-dim": "#4e0309",
                "outline": "#717c82",
                "on-error-container": "#752121",
                "error-container": "#fe8983",
                "on-tertiary-fixed-variant": "#545873",
                "status-success": "#2e7d32",
                "status-success-bg": "rgba(46, 125, 50, 0.12)",
                "status-warning": "#b45309",
                "status-warning-bg": "rgba(180, 83, 9, 0.12)",
                "status-danger": "#9f403d",
                "status-danger-bg": "rgba(159, 64, 61, 0.12)",
                "status-info": "#3c608a",
                "status-info-bg": "rgba(60, 96, 138, 0.12)"
            },
            "borderRadius": {
                "DEFAULT": "0.25rem",
                "lg": "0.5rem",
                "xl": "0.75rem",
                "full": "9999px"
            }
        }
    }
};
config.content=['*.php','templates/*.php','includes/*.php','assets/js/*.js','!assets/js/chart.umd.min.js'];
config.plugins=[deps('@tailwindcss/forms')];
config.safelist=[{pattern:/^(bg|text|border)-status-(success|danger|warning|info)(-bg)?$/}];
async function build(){
  process.chdir(root);
  const mods=path.join(process.argv[2]||__dirname,'node_modules');
  for(const [name,version] of Object.entries(require('./package.json').dependencies)){
    if(require(path.join(mods,name,'package.json')).version!==version)throw Error('Periksa versi '+name);
  }
  for(const [source,dest] of Object.entries({
    '@fontsource-variable/inter/files/inter-latin-wght-normal.woff2':'css/inter.woff2',
    'material-symbols/material-symbols-outlined.woff2':'css/symbols.woff2',
    'qrcode-generator/qrcode.js':'js/qrcode.js',
    'chart.js/dist/chart.umd.min.js':'js/chart.umd.min.js',
    '@fontsource-variable/inter/LICENSE':'css/inter-LICENSE.txt',
    'material-symbols/LICENSE':'css/symbols-LICENSE.txt',
    'chart.js/LICENSE.md':'js/chart-LICENSE.txt',
    'tailwindcss/LICENSE':'css/tailwind-LICENSE.txt',
    '@tailwindcss/forms/LICENSE':'css/forms-LICENSE.txt',
  })) fs.copyFileSync(path.join(mods,source),path.join('assets',dest));
  const source=path.join(__dirname,'input.css');
  const result=await deps('postcss')([deps('tailwindcss')(config)]).process(fs.readFileSync(source,'utf8'),{from:source});
  fs.writeFileSync('assets/css/local.css',result.css);
}
build().catch(err=>{console.error(err);process.exitCode=1;});
