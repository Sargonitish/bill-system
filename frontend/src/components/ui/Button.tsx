import React from 'react';
import { Loader2 } from 'lucide-react';

type ButtonVariant = 'primary' | 'secondary' | 'ghost' | 'destructive';
type ButtonSize = 'sm' | 'md' | 'lg';

interface ButtonProps extends React.ButtonHTMLAttributes<HTMLButtonElement> {
  variant?: ButtonVariant;
  size?: ButtonSize;
  loading?: boolean;
  selected?: boolean;
}

export function Button({
  variant = 'primary',
  size = 'md',
  loading = false,
  selected = false,
  disabled,
  className = '',
  children,
  type = 'button',
  ...rest
}: ButtonProps) {
  const isDisabled = disabled || loading;

  const variantClass: Record<ButtonVariant, string> = {
    primary:
      'bg-primary text-[var(--action-primary-text)] border-transparent hover:bg-primary-hover active:scale-[0.99]',
    secondary:
      'bg-surface text-ink border-line hover:bg-subtle active:bg-subtle',
    ghost:
      'bg-transparent text-ink border-transparent hover:bg-subtle active:bg-subtle',
    destructive:
      'bg-destructive text-[var(--action-destructive-text)] border-transparent hover:bg-destructive-hover active:scale-[0.99]',
  };

  const sizeClass: Record<ButtonSize, string> = {
    sm: 'min-h-9 px-3 py-1.5 text-xs gap-1.5',
    md: 'min-h-10 px-4 py-2 text-sm gap-2',
    lg: 'min-h-11 px-5 py-2.5 text-base gap-2',
  };

  const selectedClass = selected ? 'ring-2 ring-primary ring-offset-1' : '';

  return (
    <button
      type={type}
      disabled={isDisabled}
      aria-busy={loading || undefined}
      className={`inline-flex items-center justify-center rounded-md border font-medium transition duration-150 disabled:cursor-not-allowed disabled:opacity-50 ${variantClass[variant]} ${sizeClass[size]} ${selectedClass} ${className}`}
      {...rest}
    >
      {loading && <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />}
      {children}
    </button>
  );
}
