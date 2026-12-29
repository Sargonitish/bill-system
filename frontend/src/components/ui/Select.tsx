import React, { useEffect, useId, useRef, useState } from 'react';
import { Check, ChevronDown } from 'lucide-react';

export interface SelectOption {
  value: string;
  label: string;
  disabled?: boolean;
}

interface SelectProps {
  label?: string;
  value: string;
  onChange: (value: string) => void;
  options: SelectOption[];
  placeholder?: string;
  error?: string;
  disabled?: boolean;
  className?: string;
}

/**
 * Accessible custom listbox Select replacing native <select>.
 * Supports ArrowUp, ArrowDown, Home, End, Enter/Space, Escape, and typeahead.
 */
export function Dropdown({
  label,
  value,
  onChange,
  options,
  placeholder = 'Select an option',
  error,
  disabled = false,
  className = '',
}: SelectProps) {
  const [open, setOpen] = useState(false);
  const [activeIndex, setActiveIndex] = useState<number>(-1);
  const containerRef = useRef<HTMLDivElement>(null);
  const typeaheadRef = useRef<string>('');
  const typeaheadTimer = useRef<number | null>(null);
  const id = useId();
  const listboxId = `${id}-listbox`;

  const selectedOption = options.find((o) => o.value === value);

  useEffect(() => {
    function handleOutside(e: MouseEvent) {
      if (containerRef.current && !containerRef.current.contains(e.target as Node)) {
        setOpen(false);
      }
    }
    document.addEventListener('mousedown', handleOutside);
    return () => document.removeEventListener('mousedown', handleOutside);
  }, []);

  const openMenu = () => {
    if (disabled) return;
    const idx = options.findIndex((o) => o.value === value && !o.disabled);
    setActiveIndex(idx >= 0 ? idx : options.findIndex((o) => !o.disabled));
    setOpen(true);
  };

  const commitIndex = (idx: number) => {
    const opt = options[idx];
    if (opt && !opt.disabled) {
      onChange(opt.value);
      setOpen(false);
    }
  };

  const handleKeyDown = (e: React.KeyboardEvent<HTMLButtonElement>) => {
    if (disabled) return;

    if (e.key === 'ArrowDown') {
      e.preventDefault();
      if (!open) {
        openMenu();
        return;
      }
      setActiveIndex((prev) => {
        for (let i = prev + 1; i < options.length; i++) {
          if (!options[i].disabled) return i;
        }
        return prev;
      });
      return;
    }

    if (e.key === 'ArrowUp') {
      e.preventDefault();
      if (!open) {
        openMenu();
        return;
      }
      setActiveIndex((prev) => {
        for (let i = prev - 1; i >= 0; i--) {
          if (!options[i].disabled) return i;
        }
        return prev;
      });
      return;
    }

    if (e.key === 'Home') {
      e.preventDefault();
      const first = options.findIndex((o) => !o.disabled);
      if (first >= 0) setActiveIndex(first);
      return;
    }

    if (e.key === 'End') {
      e.preventDefault();
      for (let i = options.length - 1; i >= 0; i--) {
        if (!options[i].disabled) {
          setActiveIndex(i);
          break;
        }
      }
      return;
    }

    if (e.key === 'Escape') {
      if (open) {
        e.preventDefault();
        setOpen(false);
      }
      return;
    }

    if (e.key === 'Enter' || e.key === ' ') {
      e.preventDefault();
      if (!open) {
        openMenu();
      } else if (activeIndex >= 0) {
        commitIndex(activeIndex);
      }
      return;
    }

    if (e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) {
      typeaheadRef.current += e.key.toLowerCase();
      if (typeaheadTimer.current) window.clearTimeout(typeaheadTimer.current);
      typeaheadTimer.current = window.setTimeout(() => {
        typeaheadRef.current = '';
      }, 600);

      const matchIdx = options.findIndex(
        (o) => !o.disabled && o.label.toLowerCase().startsWith(typeaheadRef.current)
      );
      if (matchIdx >= 0) {
        if (open) {
          setActiveIndex(matchIdx);
        } else {
          onChange(options[matchIdx].value);
        }
      }
    }
  };

  return (
    <div ref={containerRef} className={`relative flex flex-col gap-1.5 ${className}`}>
      {label && (
        <label id={`${id}-label`} className="text-sm font-medium text-ink">
          {label}
        </label>
      )}
      <button
        type="button"
        role="combobox"
        aria-labelledby={label ? `${id}-label` : undefined}
        aria-controls={listboxId}
        aria-expanded={open}
        aria-haspopup="listbox"
        aria-activedescendant={open && activeIndex >= 0 ? `${id}-opt-${activeIndex}` : undefined}
        disabled={disabled}
        onClick={() => (open ? setOpen(false) : openMenu())}
        onKeyDown={handleKeyDown}
        className={`flex min-h-10 w-full items-center justify-between gap-2 rounded-md border bg-surface px-3 py-2 text-left text-sm transition disabled:cursor-not-allowed disabled:bg-subtle disabled:opacity-60 ${
          error ? 'border-destructive' : 'border-line hover:border-line-strong'
        }`}
      >
        <span className={selectedOption ? 'truncate text-ink' : 'truncate text-muted'}>
          {selectedOption ? selectedOption.label : placeholder}
        </span>
        <ChevronDown
          className={`h-4 w-4 shrink-0 text-muted transition-transform ${open ? 'rotate-180' : ''}`}
          aria-hidden="true"
        />
      </button>

      {open && (
        <ul
          id={listboxId}
          role="listbox"
          className="absolute top-full right-0 left-0 z-40 mt-1 max-h-60 overflow-auto rounded-md border border-line bg-surface p-1 shadow-md"
        >
          {options.length === 0 ? (
            <li className="px-3 py-2 text-xs text-muted">No options available</li>
          ) : (
            options.map((opt, idx) => {
              const isSelected = opt.value === value;
              const isActive = idx === activeIndex;
              return (
                <li
                  key={opt.value}
                  id={`${id}-opt-${idx}`}
                  role="option"
                  aria-selected={isSelected}
                  aria-disabled={opt.disabled || undefined}
                  onMouseEnter={() => !opt.disabled && setActiveIndex(idx)}
                  onMouseDown={(e) => {
                    e.preventDefault();
                    commitIndex(idx);
                  }}
                  className={`flex cursor-pointer items-center justify-between rounded px-2.5 py-2 text-sm transition ${
                    opt.disabled
                      ? 'cursor-not-allowed opacity-45'
                      : isActive
                        ? 'bg-primary-tint text-ink'
                        : 'text-ink hover:bg-subtle'
                  } ${isSelected ? 'font-semibold' : ''}`}
                >
                  <span className="truncate">{opt.label}</span>
                  {isSelected && <Check className="h-4 w-4 shrink-0 text-primary" aria-hidden="true" />}
                </li>
              );
            })
          )}
        </ul>
      )}
      {error && <p className="text-xs font-medium text-danger-text">{error}</p>}
    </div>
  );
}
