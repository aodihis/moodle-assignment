import type { ImportPreview, ImportResult, ImportRows } from '@app/api-contract';
import { Button } from '@app/ui';
import { createFileRoute, Link, useRouter } from '@tanstack/react-router';
import { useState } from 'react';
import {
  applyImport,
  DataChanged,
  getPreview,
  getRows,
  rejectsUrl,
  rowsSearch,
} from '../modules/imports/api';
import { attempt, idle, messageOf } from '../modules/imports/attempt';

export const Route = createFileRoute('/imports/$id')({
  validateSearch: rowsSearch,
  loaderDeps: ({ search }) => rowsSearch(search),
  remountDeps: ({ params }) => params,
  loader: async ({ params, deps }) => {
    const [preview, page] = await Promise.all([getPreview(params.id), getRows(params.id, deps)]);

    return { preview, page };
  },
  component: PreviewPage,
  errorComponent: ({ error }) => (
    <>
      <p role="alert" className="mb-4 text-red-700">
        {messageOf(error)}
      </p>
      <Link to="/" className="underline">
        Upload a file
      </Link>
    </>
  ),
});

/** Apply names the revision first shown, so a later one is refused and reviewed before it is written. */
function PreviewPage() {
  const { id } = Route.useParams();
  const { preview, page } = Route.useLoaderData();
  const router = useRouter();
  const [status, setStatus] = useState(idle);
  const [result, setResult] = useState<ImportResult>();

  const [reviewed, setReviewed] = useState(() => Math.min(preview.revision, page.revision));
  const applied = result !== undefined || preview.applied;

  function handleApply() {
    void attempt(async () => {
      try {
        setResult(await applyImport(id, reviewed));
      } catch (error) {
        if (error instanceof DataChanged) setReviewed(error.revision);

        await router.invalidate();

        throw error;
      }
    }, setStatus);
  }

  return (
    <>
      <h1 className="mb-4 text-2xl font-semibold">{applied ? 'Import applied' : 'Preview'}</h1>

      <Counts id={id} rows={(result ?? preview).rows} counts={(result ?? preview).counts} />

      <div className="my-4 flex flex-wrap items-center gap-4">
        {!applied && (
          <Button onClick={handleApply} disabled={status.busy}>
            {status.busy ? 'Applying…' : 'Apply'}
          </Button>
        )}
        <a href={rejectsUrl(id)} className="underline">
          Download rejects.csv
        </a>
        <Link to="/" className="underline">
          Upload another file
        </Link>
      </div>

      {status.error && (
        <p role="alert" className="mb-4 text-red-700">
          {status.error}
        </p>
      )}

      <Rows id={id} page={page} />
    </>
  );
}

interface CountsProps {
  id: string;
  rows: number;
  counts: ImportPreview['counts'];
}

/** Each count links to the rows behind it. */
function Counts({ id, rows, counts }: CountsProps) {
  return (
    <ul className="flex flex-wrap gap-2 text-sm">
      <li>
        <Link to="/imports/$id" params={{ id }} search={{}} className="block border px-3 py-1">
          All rows: {rows}
        </Link>
      </li>
      {counts.map(({ action, reason, count }) => (
        <li key={`${action} ${reason}`}>
          <Link
            to="/imports/$id"
            params={{ id }}
            search={{ action, reason }}
            className="block border px-3 py-1"
          >
            {action} {reason}: {count}
          </Link>
        </li>
      ))}
    </ul>
  );
}

const IMPORTED_COLUMNS = [
  'email',
  'first_name',
  'last_name',
  'course_code',
  'role',
  'starts_at',
  'ends_at',
  'status',
  'source_updated_at',
];

/** One page of rows, with the values an update would overwrite. Columns an import does not read are left out, unless a row does not match the header. */
function Rows({ id, page }: { id: string; page: ImportRows }) {
  const shownColumns = page.columns
    .map((column, index) => ({ column: column.trim(), index }))
    .filter(({ column }) => IMPORTED_COLUMNS.includes(column));

  const current = page.page;
  const shown = page.rows.length;
  const first = (current - 1) * page.size + 1;

  return (
    <>
      <div className="max-h-[70vh] overflow-auto rounded border border-slate-300 bg-white">
        <table className="w-full border-separate border-spacing-0 text-left text-sm whitespace-nowrap">
          <thead className="sticky top-0 bg-slate-100">
            <tr>
              {[
                'line',
                'action',
                'reason',
                'changes',
                ...shownColumns.map(({ column }) => column),
              ].map((column, index) => (
                <th
                  key={index}
                  className="border-r border-b border-slate-300 px-3 py-2 font-semibold text-slate-700 last:border-r-0"
                >
                  {column}
                </th>
              ))}
            </tr>
          </thead>
          <tbody className="[&_td]:border-r [&_td]:border-b [&_td]:border-slate-200 [&_td]:px-3 [&_td]:py-1.5 [&_td:last-child]:border-r-0">
            {page.rows.map(({ line, action, reason, changes, cells }) => (
              <tr key={line} className="align-top even:bg-slate-50 hover:bg-sky-50">
                <td className="text-slate-500">{line}</td>
                <td>{action}</td>
                <td>{reason}</td>
                <td>
                  {Object.entries(changes).map(([field, change]) => (
                    <div key={field}>
                      {field}: <del className="text-slate-500">{change.old}</del> → {change.new}
                    </div>
                  ))}
                </td>
                {(cells.length === page.columns.length
                  ? shownColumns.map(({ index }) => cells[index])
                  : cells
                ).map((cell, index) => (
                  <td key={index}>{cell}</td>
                ))}
              </tr>
            ))}
          </tbody>
        </table>
      </div>

      <nav aria-label="Pages" className="mt-3 flex gap-4 text-sm">
        <span>
          {shown > 0 ? `Rows ${first}–${first + shown - 1} of ${page.total}` : 'No rows to show'}
        </span>
        {current > 1 && <PageLink id={id} page={current - 1} label="Previous" />}
        {first + shown - 1 < page.total && <PageLink id={id} page={current + 1} label="Next" />}
      </nav>
    </>
  );
}

/** Another page of the same filter. */
function PageLink({ id, page, label }: { id: string; page: number; label: string }) {
  const search = Route.useLoaderDeps();

  return (
    <Link to="/imports/$id" params={{ id }} search={{ ...search, page }} className="underline">
      {label}
    </Link>
  );
}
