/**
 * KMFRI Enterprise Services Hub — API server
 *
 *   npm run server        API on API_PORT (default 4000); Vite dev proxies /api here
 *   npm start             serves the built site (dist/) plus the API — run `npm run build` first
 *
 * On Vercel the same routes run as a serverless function (api/index.ts) instead.
 */
import fs from 'node:fs';
import path from 'node:path';
import express from 'express';
import app from './app.js';
import { config } from './db.js';

/* ------------------------ Built site (production) ---------------------- */
const dist = path.resolve(import.meta.dirname, '..', 'dist');
if (fs.existsSync(path.join(dist, 'index.html'))) {
  app.use(express.static(dist, { index: false, maxAge: '1h' }));
  app.get('*', (_req, res) => res.sendFile(path.join(dist, 'index.html')));
}

app.listen(config.apiPort, () => {
  console.log(`KMFRI Services Hub API listening on http://localhost:${config.apiPort} (db ${config.database}@${config.host})`);
});
