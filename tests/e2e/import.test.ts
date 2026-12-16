import { readFile } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import { type Browser, chromium, type Page } from 'playwright';
import { afterAll, beforeAll, describe, expect, it } from 'vitest';
import { apiUrl, appUrl, startStack } from './stack';

const output = fileURLToPath(new URL('output', import.meta.url));
const size = { width: 1280, height: 720 };
const names = ['Ada', 'Alan', 'Grace', 'Linus', 'Mira', 'Noor', 'Ravi', 'Sana', 'Tomas', 'Yuki'];

function row(number: number, { course = 'MATH101', role = 'student', updated = '01', email = '' }) {
  const name = names[number % names.length] ?? '';
  const address = email || `${name.toLowerCase()}.${number}@example.org`;

  return `${address},${name},Sample${number},${course},${role},2026-02-01T09:00,2026-06-30T17:00,active,2026-${updated}-10T09:00`;
}

function csv(rows: string[]) {
  const header =
    'email,first_name,last_name,course_code,role,starts_at,ends_at,status,source_updated_at,notes';

  return {
    name: 'enrolments.csv',
    mimeType: 'text/csv',
    buffer: Buffer.from(
      `${[header, ...rows.map((line) => `${line},Call before term`)].join('\n')}\n`,
    ),
  };
}

const range = (from: number, to: number) =>
  Array.from({ length: to - from + 1 }, (_, index) => from + index);

const shot = (page: Page, name: string) => page.screenshot({ path: `${output}/${name}.png` });

/** Long enough for someone watching the video to read the screen. */
const pause = (page: Page) => page.waitForTimeout(1200);

/** Three enrolments of one course, in the given role and as last updated in the given month. */
const enrolled = (role: string, updated: string, course = 'PHYS201', first = 101) =>
  range(first, first + 2).map((number) => row(number, { course, role, updated }));

async function preview(page: Page, rows: string[]) {
  await shot(page, 'upload-choose-file');
  await page.getByLabel('CSV file').setInputFiles(csv(rows));
  await page.getByText('enrolments.csv').waitFor();
  await shot(page, 'upload-file-chosen');
  await pause(page);
  await page.getByRole('button', { name: 'Preview' }).click();
  await page.getByRole('heading', { name: 'Preview' }).waitFor();
  await pause(page);
}

/** Imports rows through the API, as someone else would while a preview is open. */
async function importBehind(rows: string[]) {
  const body = new FormData();
  body.set('file', new Blob([csv(rows).buffer]), 'behind.csv');
  const upload = await fetch(`${apiUrl}/api/imports`, { method: 'POST', body });
  const { id } = (await upload.json()) as { id: string };
  const applied = await fetch(`${apiUrl}/api/imports/${id}/apply?revision=1`, { method: 'POST' });

  expect(applied.status).toBe(200);
}

describe('importing in the browser', () => {
  let browser: Browser;
  let stop: () => void;

  beforeAll(async () => {
    stop = await startStack();
    browser = await chromium.launch();
  }, 180_000);

  afterAll(async () => {
    await browser?.close();
    stop?.();
  });

  /** Runs a flow in a fresh page, and keeps its video under the given name. */
  async function record(video: string, flow: (page: Page) => Promise<void>) {
    const context = await browser.newContext({
      viewport: size,
      recordVideo: { dir: `${output}/raw`, size },
    });

    const page = await context.newPage();

    page.setDefaultTimeout(15_000);

    try {
      await page.goto(appUrl);
      await flow(page);
    } finally {
      await context.close();
      await page.video()?.saveAs(`${output}/${video}.webm`);
    }
  }

  it('previews a file by filter and page, applies it and gives the rejects', async () => {
    await importBehind(range(1, 40).map((number) => row(number, {})));

    await record('upload-preview-apply', async (page) => {
      await preview(page, [
        ...range(1, 5).map((number) => row(number, { role: 'assistant', updated: '02' })),
        ...range(6, 60).map((number) => row(number, {})),
        row(61, { email: 'not-an-email' }),
        row(62, {}),
        row(62, { role: 'teacher' }),
      ]);
      await page.getByRole('link', { name: 'create ok: 20' }).waitFor();
      await page.getByRole('link', { name: 'update ok: 5' }).waitFor();
      await page.getByRole('link', { name: 'unchanged ok: 35' }).waitFor();
      await page.getByRole('columnheader', { name: 'source_updated_at' }).waitFor();
      expect(await page.getByRole('columnheader', { name: 'notes' }).count()).toBe(0);
      expect(await page.getByText('Call before term').count()).toBe(0);
      await shot(page, 'preview-counts-and-changes');

      await page.getByRole('link', { name: 'conflict role_conflict_in_file: 2' }).click();
      await page.getByText('Rows 1–2 of 2').waitFor();
      await shot(page, 'preview-filtered');
      await pause(page);

      await page.getByRole('link', { name: 'All rows: 63' }).click();
      await page.getByRole('link', { name: 'Next' }).click();
      await page.getByText('Rows 51–63 of 63').waitFor();
      await shot(page, 'preview-second-page');
      await pause(page);

      const download = page.waitForEvent('download');
      await page.getByRole('link', { name: 'Download rejects.csv' }).click();
      const rejects = await readFile(await (await download).path(), 'utf8');
      expect(rejects).toContain('61,invalid_email,not-an-email');
      expect(rejects.trim().split('\n')).toHaveLength(4);

      await page.getByRole('button', { name: 'Apply' }).click();
      await page.getByRole('heading', { name: 'Import applied' }).waitFor();
      await shot(page, 'import-applied');
      await pause(page);

      await page.reload();
      await page.getByRole('heading', { name: 'Import applied' }).waitFor();
      expect(await page.getByRole('button', { name: 'Apply' }).count()).toBe(0);
    });
  }, 90_000);

  it('writes nothing when the data changed since the preview', async () => {
    await importBehind(enrolled('student', '01'));

    await record('data-changed-since-preview', async (page) => {
      await preview(page, enrolled('teacher', '02'));
      await page.getByRole('link', { name: 'update ok: 3' }).waitFor();

      await importBehind(enrolled('assistant', '03'));
      await page.getByRole('button', { name: 'Apply' }).click();

      await page.getByRole('alert').filter({ hasText: 'The data changed' }).waitFor();
      await page.getByRole('link', { name: 'skip stale_source: 3' }).waitFor();
      await shot(page, 'data-changed-since-preview');
      await pause(page);
    });
  }, 90_000);

  it('keeps the newer data when two people apply files of the same enrolments at once', async () => {
    const olderFile = enrolled('student', '01', 'CHEM301', 201);
    const newerFile = enrolled('teacher', '02', 'CHEM301', 201);
    const [older, newer] = await Promise.all([browser.newPage(), browser.newPage()]);

    try {
      for (const page of [older, newer]) {
        page.setDefaultTimeout(15_000);
        await page.goto(appUrl);
      }

      await preview(older, olderFile);
      await preview(newer, newerFile);

      await Promise.all([
        older.getByRole('button', { name: 'Apply' }).click(),
        newer.getByRole('button', { name: 'Apply' }).click(),
      ]);
      await Promise.all(
        [older, newer].map((page) =>
          page
            .getByRole('heading', { name: 'Import applied' })
            .or(page.getByRole('alert').filter({ hasText: 'The data changed' }))
            .waitFor(),
        ),
      );

      const refused = newer.getByRole('alert').filter({ hasText: 'The data changed' });

      if (await refused.count()) {
        await newer.getByRole('button', { name: 'Apply' }).click();
        await newer.getByRole('heading', { name: 'Import applied' }).waitFor();
      }

      await older.goto(appUrl);
      await preview(older, newerFile);
      await older.getByRole('link', { name: 'unchanged ok: 3' }).waitFor();

      await older.goto(appUrl);
      await preview(older, olderFile);
      await older.getByRole('link', { name: 'skip stale_source: 3' }).waitFor();
    } finally {
      await Promise.all([older.close(), newer.close()]);
    }
  }, 90_000);

  it('says why a file is refused', async () => {
    await record('refused-file', async (page) => {
      await page.getByLabel('CSV file').setInputFiles({
        name: 'enrolments.csv',
        mimeType: 'text/csv',
        buffer: Buffer.from('email,first_name\nada@example.org,Ada\n'),
      });
      await page.getByRole('button', { name: 'Preview' }).click();
      await page.getByRole('alert').filter({ hasText: 'Missing columns' }).waitFor();
      await shot(page, 'upload-missing-columns');
    });
  }, 60_000);
});
