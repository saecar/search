import * as React from 'react';
import * as CheckboxPrimitive from '@radix-ui/react-checkbox';
import { Check } from 'lucide-react';
import { cn } from '@/lib/cn';

export interface CheckboxProps {
  id: string;
  checked: boolean;
  onCheckedChange: (checked: boolean) => void;
  label?: React.ReactNode;
  description?: string;
  disabled?: boolean;
  required?: boolean;
  'aria-label'?: string;
  className?: string;
}

export function Checkbox({
  id,
  checked,
  onCheckedChange,
  label,
  description,
  disabled = false,
  required = false,
  'aria-label': ariaLabel,
  className,
}: CheckboxProps): React.ReactElement {
  return (
    <div className={cn('flex items-start gap-2', className)}>
      <div className="flex h-11 w-11 shrink-0 items-center justify-center">
        <CheckboxPrimitive.Root
          id={id}
          checked={checked}
          disabled={disabled}
          required={required}
          aria-label={ariaLabel}
          onCheckedChange={(state) => onCheckedChange(state === true)}
          className="flex h-5 w-5 items-center justify-center rounded-[4px] border border-[var(--border-strong)] bg-[var(--bg-surface)] text-[var(--accent-contrast)] ui-transition cursor-pointer data-[state=checked]:border-[var(--accent-primary)] data-[state=checked]:bg-[var(--accent-primary)] disabled:cursor-not-allowed disabled:opacity-50"
        >
          <CheckboxPrimitive.Indicator className="flex items-center justify-center">
            <Check className="h-3.5 w-3.5 stroke-[2.5]" aria-hidden="true" />
          </CheckboxPrimitive.Indicator>
        </CheckboxPrimitive.Root>
      </div>

      {label ? (
        <div className="pt-2.5">
          <label
            htmlFor={id}
            className="text-sm leading-5 font-medium text-[var(--text-primary)] cursor-pointer select-none"
          >
            {label}
          </label>
          {description ? (
            <p className="mt-0.5 text-sm leading-5 text-[var(--text-secondary)]">{description}</p>
          ) : null}
        </div>
      ) : null}
    </div>
  );
}
