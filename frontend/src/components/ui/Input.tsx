import React from 'react';

interface InputProps extends React.InputHTMLAttributes<HTMLInputElement> {
  label?: string;
  error?: string;
  hint?: string;
}

export function Input({ label, error, hint, id, className = '', ...rest }: InputProps) {
  const inputId = id || (label ? `input-${label.toLowerCase().replace(/[^a-z0-9]+/g, '-')}` : undefined);

  return (
    <div className="flex flex-col gap-1.5">
      {label && (
        <label htmlFor={inputId} className="text-sm font-medium text-ink">
          {label}
        </label>
      )}
      <input
        id={inputId}
        aria-invalid={error ? 'true' : undefined}
        className={`min-h-10 w-full rounded-md border bg-surface px-3 py-2 text-sm text-ink placeholder:text-muted/70 transition disabled:cursor-not-allowed disabled:bg-subtle disabled:opacity-60 ${
          error ? 'border-destructive' : 'border-line hover:border-line-strong'
        } ${className}`}
        {...rest}
      />
      {error && <p className="text-xs font-medium text-danger-text">{error}</p>}
      {!error && hint && <p className="text-xs text-muted">{hint}</p>}
    </div>
  );
}

interface TextareaProps extends React.TextareaHTMLAttributes<HTMLTextAreaElement> {
  label?: string;
  error?: string;
}

export function Textarea({ label, error, id, className = '', rows = 3, ...rest }: TextareaProps) {
  const inputId = id || (label ? `textarea-${label.toLowerCase().replace(/[^a-z0-9]+/g, '-')}` : undefined);

  return (
    <div className="flex flex-col gap-1.5">
      {label && (
        <label htmlFor={inputId} className="text-sm font-medium text-ink">
          {label}
        </label>
      )}
      <textarea
        id={inputId}
        rows={rows}
        aria-invalid={error ? 'true' : undefined}
        className={`w-full rounded-md border bg-surface px-3 py-2 text-sm text-ink placeholder:text-muted/70 transition disabled:cursor-not-allowed disabled:bg-subtle disabled:opacity-60 ${
          error ? 'border-destructive' : 'border-line hover:border-line-strong'
        } ${className}`}
        {...rest}
      />
      {error && <p className="text-xs font-medium text-danger-text">{error}</p>}
    </div>
  );
}
