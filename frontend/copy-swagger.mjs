import { copyFile } from 'node:fs/promises';
import { resolve } from 'node:path';

const root = resolve(import.meta.dirname, '..');
const source = resolve(root, 'node_modules/swagger-ui-dist');
const target = resolve(root, 'webroot/assets');

await Promise.all([
  copyFile(
    resolve(source, 'swagger-ui.css'),
    resolve(target, 'swagger-ui.css'),
  ),
  copyFile(
    resolve(source, 'swagger-ui-bundle.js'),
    resolve(target, 'swagger-ui-bundle.js'),
  ),
]);
