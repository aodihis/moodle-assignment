import { Button } from '@app/ui';
import { createFileRoute, useNavigate } from '@tanstack/react-router';
import { type FormEvent, useState } from 'react';
import { uploadFile } from '../modules/imports/api';
import { attempt, idle } from '../modules/imports/attempt';

export const Route = createFileRoute('/')({
  component: UploadPage,
});

function UploadPage() {
  const navigate = useNavigate();
  const [status, setStatus] = useState(idle);

  function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const file = new FormData(event.currentTarget).get('file');

    if (!(file instanceof File)) return;

    void attempt(async () => {
      const { id } = await uploadFile(file);
      await navigate({ to: '/imports/$id', params: { id } });
    }, setStatus);
  }

  return (
    <>
      <h1 className="mb-2 text-2xl font-semibold">Enrolment Sync</h1>
      <p className="mb-4 text-slate-600">
        Upload an enrolment CSV to see what it would change. Nothing is imported until you apply it.
      </p>

      <form onSubmit={handleSubmit} className="flex flex-col items-start gap-3">
        <label className="flex flex-col gap-1 font-medium">
          CSV file
          <input type="file" name="file" accept=".csv,text/csv" required className="font-normal" />
        </label>

        <Button type="submit" disabled={status.busy}>
          {status.busy ? 'Reading the file…' : 'Preview'}
        </Button>
      </form>

      {status.error && (
        <p role="alert" className="mt-4 text-red-700">
          {status.error}
        </p>
      )}
    </>
  );
}
