import * as React from 'react';
import * as SelectPrimitive from '@radix-ui/react-select';
import { Check, ChevronDown } from 'lucide-react';
import { cn } from '@/lib/cn';

const EMPTY_SENTINEL = '__pkl_empty__';

export interface SelectOption {
  value: string;
  label: string;
  disabled?: boolean;
}

export interface SelectProps {
  id?: string;
  value: string;
  onValueChange: (value: string) => void;
  options: SelectOption[];
  placeholder?: string;
  hasError?: boolean;
  disabled?: boolean;
  'aria-label'?: string;
  'aria-describedby'?: string;
  'aria-invalid'?: boolean;
  className?: string;
}

export function Select({
  id,
  value,
  onValueChange,
  options,
  placeholder = 'Pilih opsi',
  hasError = false,
  disabled = false,
  'aria-label': ariaLabel,
  'aria-describedby': ariaDescribedBy,
  'aria-invalid': ariaInvalid,
  className,
}: SelectProps): React.ReactElement {
  const normalizedValue = value === '' ? EMPTY_SENTINEL : value;

  return (
    <SelectPrimitive.Root
      value={normalizedValue}
      onValueChange={(next) => {
        onValueChange(next === EMPTY_SENTINEL ? '' : next);
      }}
      disabled={disabled}
    >
      <SelectPrimitive.Trigger
        id={id}
        aria-label={ariaLabel}
        aria-describedby={ariaDescribedBy}
        aria-invalid={hasError || ariaInvalid || undefined}
        className={cn(
          'flex w-full min-h-11 items-center justify-between gap-2 rounded-[var(--radius-md)] border bg-[var(--bg-surface)] px-3 py-2 text-left text-base leading-6 text-[var(--text-primary)] ui-transition cursor-pointer disabled:cursor-not-allowed disabled:bg-[var(--bg-subtle)] disabled:opacity-70',
          hasError || ariaInvalid
            ? 'border-[var(--status-danger-text)]'
            : 'border-[var(--border-default)] hover:border-[var(--border-strong)]',
          className,
        )}
      >
        <SelectPrimitive.Value placeholder={placeholder} />
        <SelectPrimitive.Icon asChild>
          <ChevronDown className="h-4 w-4 shrink-0 text-[var(--text-secondary)]" aria-hidden="true" />
        </SelectPrimitive.Icon>
      </SelectPrimitive.Trigger>

      <SelectPrimitive.Portal>
        <SelectPrimitive.Content
          position="popper"
          sideOffset={4}
          className="z-50 min-w-[var(--radix-select-trigger-width)] max-h-72 overflow-y-auto rounded-[var(--radius-md)] border border-[var(--border-default)] bg-[var(--bg-surface)] p-1 shadow-[var(--shadow-popover)]"
        >
          <SelectPrimitive.Viewport className="flex flex-col gap-0.5">
            {options.map((opt) => {
              const itemValue = opt.value === '' ? EMPTY_SENTINEL : opt.value;
              return (
                <SelectPrimitive.Item
                  key={itemValue}
                  value={itemValue}
                  disabled={opt.disabled}
                  className="relative flex min-h-11 cursor-pointer select-none items-center justify-between gap-2 rounded-[var(--radius-sm)] px-3 py-2 text-sm leading-5 text-[var(--text-primary)] outline-none data-[highlighted]:bg-[var(--accent-tint)] data-[highlighted]:text-[var(--accent-primary)] data-[state=checked]:font-medium data-[disabled]:pointer-events-none data-[disabled]:opacity-50"
                >
                  <SelectPrimitive.ItemText>{opt.label}</SelectPrimitive.ItemText>
                  <SelectPrimitive.ItemIndicator>
                    <Check className="h-4 w-4 shrink-0 text-[var(--accent-primary)]" aria-hidden="true" />
                  </SelectPrimitive.ItemIndicator>
                </SelectPrimitive.Item>
              );
            })}
          </SelectPrimitive.Viewport>
        </SelectPrimitive.Content>
      </SelectPrimitive.Portal>
    </SelectPrimitive.Root>
  );
}
