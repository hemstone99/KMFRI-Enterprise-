import path from 'node:path';
import dotenv from 'dotenv';
import mysql from 'mysql2/promise';

// .env.local (machine-specific credentials) takes precedence over .env
const root = path.resolve(import.meta.dirname, '..');
dotenv.config({ path: path.join(root, '.env.local'), quiet: true });
dotenv.config({ path: path.join(root, '.env'), quiet: true });

export const config = {
  host: process.env.DB_HOST ?? '127.0.0.1',
  port: Number(process.env.DB_PORT ?? 3306),
  user: process.env.DB_USER ?? 'kmfri_hub',
  password: process.env.DB_PASSWORD ?? '',
  database: process.env.DB_NAME ?? 'kmfri_services_db',
  apiPort: Number(process.env.API_PORT ?? 4000),
};

/**
 * TLS for a hosted MySQL server (Aiven, Railway, ...). Set DB_SSL=true and DB_SSL_CA to
 * the provider's CA certificate in PEM form. Literal "\n" sequences are accepted so the
 * certificate fits in a single-line environment variable. Without a CA the connection
 * is still encrypted but the server certificate is not verified.
 */
const sslCa = process.env.DB_SSL_CA?.replace(/\\n/g, '\n');
export const ssl =
  sslCa ? { ca: sslCa, rejectUnauthorized: true }
  : process.env.DB_SSL === 'true' ? { rejectUnauthorized: false }
  : undefined;

export const pool = mysql.createPool({
  host: config.host,
  port: config.port,
  user: config.user,
  password: config.password,
  database: config.database,
  ssl,
  charset: 'utf8mb4',
  timezone: '+03:00',
  // DECIMAL columns come back as strings by default; tariffs are well within double precision.
  decimalNumbers: true,
  // Each serverless instance holds its own pool, so keep it small on Vercel.
  connectionLimit: Number(process.env.DB_CONNECTION_LIMIT ?? (process.env.VERCEL ? 2 : 10)),
  waitForConnections: true,
});
