import { execFileSync, spawn } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../..', import.meta.url));
const frontend = `${root}/apps/frontend`;
const container = 'sync-e2e-api';
const database = 'sync_e2e';

export const apiUrl = 'http://127.0.0.1:8001';
export const appUrl = 'http://localhost:5174';

function docker(...args: string[]) {
  execFileSync('docker', args, { cwd: root, stdio: 'pipe' });
}

async function answers(url: string) {
  const deadline = Date.now() + 60_000;

  while (Date.now() < deadline) {
    const up = await fetch(url).then(
      () => true,
      () => false,
    );

    if (up) return;

    await new Promise((resolve) => setTimeout(resolve, 250));
  }

  throw new Error(`Nothing answers at ${url}.`);
}

/**
 * Starts the API on an empty database of its own, and the UI in front of it. Returns a stop. `psql`
 * runs in the container's shell, which knows the user that `.env` gave the database.
 */
export async function startStack() {
  const psql = [
    'compose',
    'exec',
    '-T',
    'db',
    'sh',
    '-c',
    'psql -U "$POSTGRES_USER" -d postgres -c "$0"',
  ];

  const api = ['-e', `DB_NAME=${database}`, 'api'];

  docker('compose', 'up', '-d', '--wait', 'db');
  docker(...psql, `DROP DATABASE IF EXISTS ${database} WITH (FORCE)`);
  docker(...psql, `CREATE DATABASE ${database}`);
  docker('rm', '-f', container);
  docker('compose', 'run', '--rm', '-T', ...api, 'php', 'bin/sync', 'create-schema');
  docker('compose', 'run', '-d', '--name', container, '-p', '127.0.0.1:8001:8000', ...api);

  const ui = spawn(
    process.execPath,
    ['node_modules/vite/bin/vite.js', '--port', '5174', '--strictPort'],
    { cwd: frontend, env: { ...process.env, API_URL: apiUrl }, stdio: 'ignore' },
  );

  await Promise.all([answers(apiUrl), answers(appUrl)]);

  return () => {
    ui.kill();
    docker('rm', '-f', container);
  };
}
