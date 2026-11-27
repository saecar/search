import * as React from 'react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Button } from '@/components/ui/Button';
import { cn } from '@/lib/cn';

export interface PaginationProps {
  currentPage: number;
  lastPage: number;
  total?: number;
  onPageChange: (page: number) => void;
  className?: string;
}

export function Pagination({
  currentPage,
  lastPage,
  total,
  onPageChange,
  className,
}: PaginationProps): React.ReactElement | null {
  if (lastPage <= 1) {
    return null;
  }

  return (
    <nav
      aria-label="Navigasi halaman"
      className={cn(
        'flex flex-wrap items-center justify-between gap-3 border-t border-[var(--border-default)] pt-4',
        className,
      )}
    >
      <p className="text-sm leading-5 text-[var(--text-secondary)] tabular-nums">
        Halaman {currentPage} dari {lastPage}
        {typeof total === 'number' ? ` (${total} data)` : ''}
      </p>

      <div className="flex items-center gap-2">
        <Button
          variant="secondary"
          size="sm"
          disabled={currentPage <= 1}
          onClick={() => onPageChange(currentPage - 1)}
          aria-label="Halaman sebelumnya"
        >
          <ChevronLeft className="h-4 w-4" aria-hidden="true" />
          <span>Sebelumnya</span>
        </Button>

        <Button
          variant="secondary"
          size="sm"
          disabled={currentPage >= lastPage}
          onClick={() => onPageChange(currentPage + 1)}
          aria-label="Halaman berikutnya"
        >
          <span>Berikutnya</span>
          <ChevronRight className="h-4 w-4" aria-hidden="true" />
        </Button>
      </div>
    </nav>
  );
}
