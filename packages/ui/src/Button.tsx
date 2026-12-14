import type { ComponentProps } from 'react';

export function Button({ className = '', type = 'button', ...props }: ComponentProps<'button'>) {
  return (
    <button
      type={type}
      className={`rounded bg-slate-900 px-4 py-2 text-white disabled:opacity-50 ${className}`}
      {...props}
    />
  );
}
