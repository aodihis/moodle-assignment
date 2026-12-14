import { Button } from '@app/ui';
import { createFileRoute } from '@tanstack/react-router';

export const Route = createFileRoute('/')({
  component: () => (
    <>
      <h1 className="mb-4 text-2xl font-semibold">moodle-assignment</h1>
      <Button>Button from @app/ui</Button>
    </>
  ),
});
