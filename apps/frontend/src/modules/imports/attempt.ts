export interface Status {
  busy: boolean;
  error: string;
}

export const idle: Status = { busy: false, error: '' };

export function messageOf(error: unknown) {
  return error instanceof Error ? error.message : String(error);
}

/** Runs one request, reporting that it is running and then why it failed, if it did. */
export async function attempt(work: () => Promise<unknown>, report: (status: Status) => void) {
  report({ busy: true, error: '' });

  try {
    await work();
    report(idle);
  } catch (error) {
    report({ busy: false, error: messageOf(error) });
  }
}
