import { execFileSync } from 'node:child_process';
import { afterAll, beforeAll, describe, expect, it } from 'vitest';
import { apiUrl, container, startStack } from '../e2e/stack';

const header =
  'email,first_name,last_name,course_code,role,starts_at,ends_at,status,source_updated_at';

const file = (role: string, updated: string) =>
  `${header}\nada@example.org,Ada,Lovelace,MATH101,${role},2026-02-01T09:00,2026-06-30T17:00,active,2026-${updated}-10T09:00\n`;

/** Runs `bin/sync import` in the API container on the given file, and returns what it printed. */
function sync(csv: string, ...flags: string[]) {
  execFileSync('docker', ['exec', '-i', container, 'sh', '-c', 'cat > /tmp/in.csv'], {
    input: csv,
  });

  return execFileSync(
    'docker',
    [
      'exec',
      '-w',
      '/app/apps/backend',
      container,
      'php',
      'bin/sync',
      'import',
      '--file',
      '/tmp/in.csv',
      ...flags,
    ],
    { encoding: 'utf8' },
  );
}

async function preview(csv: string) {
  const body = new FormData();
  body.set('file', new Blob([csv]), 'enrolments.csv');
  const upload = await fetch(`${apiUrl}/api/imports`, { method: 'POST', body });
  const { id } = (await upload.json()) as { id: string };
  const rows = await fetch(`${apiUrl}/api/imports/${id}/rows`);

  return { id, rows: ((await rows.json()) as { rows: { action: string; reason: string }[] }).rows };
}

describe('the command line and the API on one database', () => {
  let stop: () => void;

  beforeAll(async () => {
    stop = await startStack();
  }, 180_000);

  afterAll(() => stop?.());

  it('sees what the other wrote, and never replaces newer data with older', async () => {
    const older = file('student', '01');
    const newer = file('teacher', '02');

    const first = await preview(older);

    const applied = await fetch(`${apiUrl}/api/imports/${first.id}/apply?revision=1`, {
      method: 'POST',
    });

    expect(applied.status).toBe(200);

    const dryRun = JSON.parse(sync(older, '--dry-run', '--format=json')) as {
      rows: { action: string }[];
    };

    expect(dryRun.rows.map((row) => row.action)).toEqual(['unchanged']);

    sync(newer);

    const stale = await preview(older);

    expect(stale.rows).toEqual([
      expect.objectContaining({ action: 'skip', reason: 'stale_source' }),
    ]);
    expect((await preview(newer)).rows).toEqual([
      expect.objectContaining({ action: 'unchanged', reason: 'ok' }),
    ]);
  }, 120_000);
});
