import * as React from 'react';
import { Button } from '@/components/ui/Button';
import { Checkbox } from '@/components/ui/Checkbox';
import { EmptyState } from '@/components/ui/EmptyState';
import { CardListSkeleton } from '@/components/ui/Skeleton';
import { cn } from '@/lib/cn';

export interface DataTableColumn<T> {
  key: string;
  header: string;
  render: (row: T) => React.ReactNode;
  numeric?: boolean;
  hideInMobileCard?: boolean;
  cellClassName?: string;
}

export interface DataTableProps<T> {
  rows: T[];
  columns: DataTableColumn<T>[];
  getRowId: (row: T) => string | number;
  ariaLabel: string;
  isLoading?: boolean;
  errorMessage?: string | null;
  onRetry?: () => void;
  emptyTitle?: string;
  emptyDescription?: string;
  emptyAction?: React.ReactNode;
  selectedIds?: Set<string | number>;
  onToggleRow?: (id: string | number, selected: boolean) => void;
  onToggleAll?: (selected: boolean) => void;
  mobileTitle?: (row: T) => React.ReactNode;
  onRowClick?: (row: T) => void;
}

export function DataTable<T>({
  rows,
  columns,
  getRowId,
  ariaLabel,
  isLoading = false,
  errorMessage = null,
  onRetry,
  emptyTitle = 'Belum ada data',
  emptyDescription = 'Data akan tampil di sini setelah tersedia.',
  emptyAction,
  selectedIds,
  onToggleRow,
  onToggleAll,
  mobileTitle,
  onRowClick,
}: DataTableProps<T>): React.ReactElement {
  if (isLoading) {
    return <CardListSkeleton rows={4} />;
  }

  if (errorMessage) {
    return (
      <div
        role="alert"
        className="flex flex-col items-start justify-between gap-3 rounded-[var(--radius-md)] border border-[var(--status-danger-text)]/30 bg-[var(--status-danger-bg)] p-4 sm:flex-row sm:items-center"
      >
        <div>
          <p className="text-sm leading-5 font-semibold text-[var(--status-danger-text)]">
            Gagal memuat data
          </p>
          <p className="mt-0.5 text-sm leading-5 text-[var(--status-danger-text)]">
            {errorMessage}
          </p>
        </div>
        {onRetry ? (
          <Button variant="secondary" size="sm" onClick={onRetry}>
            Coba lagi
          </Button>
        ) : null}
      </div>
    );
  }

  if (rows.length === 0) {
    return (
      <EmptyState
        title={emptyTitle}
        description={emptyDescription}
        action={emptyAction}
      />
    );
  }

  const selectable = Boolean(selectedIds && onToggleRow);
  const allSelected =
    selectable && rows.length > 0 && rows.every((row) => selectedIds?.has(getRowId(row)));

  return (
    <div className="w-full">
      {/* Tabel desktop (>= 768px) */}
      <div className="hidden md:block overflow-x-auto rounded-[var(--radius-md)] border border-[var(--border-default)] bg-[var(--bg-surface)]">
        <table className="w-full border-collapse text-left text-sm leading-5" aria-label={ariaLabel}>
          <thead>
            <tr className="border-b border-[var(--border-default)] bg-[var(--bg-subtle)]">
              {selectable && onToggleAll ? (
                <th scope="col" className="w-12 px-2 py-2">
                  <Checkbox
                    id="select-all-rows"
                    checked={Boolean(allSelected)}
                    onCheckedChange={onToggleAll}
                    aria-label="Pilih semua baris"
                  />
                </th>
              ) : null}
              {columns.map((col) => (
                <th
                  key={col.key}
                  scope="col"
                  className={cn(
                    'px-4 py-3 font-semibold text-[var(--text-primary)] whitespace-nowrap',
                    col.numeric && 'text-right tabular-nums',
                  )}
                >
                  {col.header}
                </th>
              ))}
            </tr>
          </thead>
          <tbody className="divide-y divide-[var(--border-default)]">
            {rows.map((row) => {
              const id = getRowId(row);
              const isSelected = selectedIds?.has(id) ?? false;

              return (
                <tr
                  key={id}
                  onClick={onRowClick ? () => onRowClick(row) : undefined}
                  className={cn(
                    'ui-transition',
                    isSelected && 'bg-[var(--accent-tint)]',
                    onRowClick && 'cursor-pointer hover:bg-[var(--bg-subtle)]',
                  )}
                >
                  {selectable && onToggleRow ? (
                    <td
                      className="px-2 py-1"
                      onClick={(event) => event.stopPropagation()}
                    >
                      <Checkbox
                        id={`select-row-${id}`}
                        checked={isSelected}
                        aria-label={`Pilih baris ${id}`}
                        onCheckedChange={(checked) => onToggleRow(id, checked)}
                      />
                    </td>
                  ) : null}
                  {columns.map((col) => (
                    <td
                      key={col.key}
                      className={cn(
                        'px-4 py-3 align-top text-[var(--text-primary)]',
                        col.numeric && 'text-right tabular-nums',
                        col.cellClassName,
                      )}
                    >
                      {col.render(row)}
                    </td>
                  ))}
                </tr>
              );
            })}
          </tbody>
        </table>
      </div>

      {/* Daftar kartu mobile (< 768px) */}
      <ul
        aria-label={`${ariaLabel} (tampilan kartu)`}
        className="flex flex-col gap-3 md:hidden"
        data-testid="datatable-mobile-cards"
      >
        {rows.map((row) => {
          const id = getRowId(row);
          const isSelected = selectedIds?.has(id) ?? false;
          const visibleColumns = columns.filter((col) => !col.hideInMobileCard);

          return (
            <li
              key={id}
              className={cn(
                'rounded-[var(--radius-md)] border bg-[var(--bg-surface)] p-4',
                isSelected ? 'border-[var(--accent-primary)] bg-[var(--accent-tint)]' : 'border-[var(--border-default)]',
              )}
            >
              <div className="flex items-start justify-between gap-2">
                {mobileTitle ? (
                  <div className="min-w-0 flex-1 text-base leading-6 font-medium text-[var(--text-primary)]">
                    {mobileTitle(row)}
                  </div>
                ) : null}

                {selectable && onToggleRow ? (
                  <Checkbox
                    id={`select-mobile-${id}`}
                    checked={isSelected}
                    aria-label={`Pilih item ${id}`}
                    onCheckedChange={(checked) => onToggleRow(id, checked)}
                  />
                ) : null}
              </div>

              <dl className="mt-2 flex flex-col gap-2">
                {visibleColumns.map((col) => (
                  <div key={col.key} className="flex flex-col gap-0.5">
                    <dt className="text-xs leading-4 font-medium text-[var(--text-secondary)]">
                      {col.header}
                    </dt>
                    <dd
                      className={cn(
                        'text-sm leading-5 text-[var(--text-primary)] break-words',
                        col.numeric && 'tabular-nums',
                      )}
                    >
                      {col.render(row)}
                    </dd>
                  </div>
                ))}
              </dl>
            </li>
          );
        })}
      </ul>
    </div>
  );
}
