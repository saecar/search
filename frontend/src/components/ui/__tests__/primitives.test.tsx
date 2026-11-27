import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { StatusBadge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { DataTable } from '@/components/ui/DataTable';
import { Dialog } from '@/components/ui/Dialog';
import {
  getCompanyStatusMeta,
  getCvScanStatusMeta,
  getMatchLabelMeta,
  getOutreachStatusMeta,
} from '@/lib/status';

interface SampleRow {
  id: number;
  nama: string;
  status: string;
}

describe('Komponen dasar UI dan pemetaan status', () => {
  it('memetakan seluruh status termasuk simulated dan status tak dikenal secara aman', () => {
    expect(getOutreachStatusMeta('simulated')).toMatchObject({ label: 'Simulasi', tone: 'warning' });
    expect(getOutreachStatusMeta('sent')).toMatchObject({ label: 'Terkirim', tone: 'success' });
    expect(getOutreachStatusMeta('needs_review')).toMatchObject({ label: 'Perlu ditinjau', tone: 'warning' });
    expect(getOutreachStatusMeta('invalid')).toMatchObject({ label: 'Tidak valid', tone: 'danger' });
    expect(getOutreachStatusMeta('custom_future_status')).toMatchObject({
      label: 'custom_future_status',
      tone: 'neutral',
    });

    expect(getMatchLabelMeta('cocok').label).toBe('Cocok');
    expect(getMatchLabelMeta('tidak_cocok').label).toBe('Tidak cocok');
    expect(getCompanyStatusMeta('verified').label).toBe('Terverifikasi');
    expect(getCvScanStatusMeta('idle').label).toBe('Belum ada');
    expect(getCvScanStatusMeta('processing').label).toBe('Sedang diproses');
    expect(getCvScanStatusMeta('completed').label).toBe('Selesai');

    render(<StatusBadge meta={getOutreachStatusMeta('simulated')} />);
    expect(screen.getByText('Simulasi')).toBeInTheDocument();
  });

  it('merender DataTable dengan tabel desktop sekaligus markup daftar kartu mobile', () => {
    const rows: SampleRow[] = [
      { id: 1, nama: 'PT Nusantara Digital', status: 'verified' },
      { id: 2, nama: 'PT Solusi Mandiri', status: 'pending' },
    ];

    render(
      <DataTable
        ariaLabel="Daftar perusahaan contoh"
        rows={rows}
        getRowId={(r) => r.id}
        mobileTitle={(r) => r.nama}
        columns={[
          { key: 'nama', header: 'Perusahaan', render: (r) => r.nama },
          {
            key: 'status',
            header: 'Status',
            render: (r) => <StatusBadge meta={getCompanyStatusMeta(r.status)} />,
          },
        ]}
      />,
    );

    expect(screen.getByRole('table', { name: 'Daftar perusahaan contoh' })).toBeInTheDocument();
    const mobileList = screen.getByTestId('datatable-mobile-cards');
    expect(mobileList).toHaveClass('md:hidden');
    expect(mobileList).toHaveTextContent('PT Nusantara Digital');
  });

  it('menutup Dialog saat tombol Esc ditekan', async () => {
    const user = userEvent.setup();
    let openState = true;

    const { rerender } = render(
      <Dialog
        open={openState}
        onOpenChange={(next) => {
          openState = next;
          rerender(
            <Dialog
              open={openState}
              onOpenChange={() => {}}
              title="Konfirmasi Aksi"
              footer={<Button variant="secondary">Tutup</Button>}
            >
              <p>Konten dialog</p>
            </Dialog>,
          );
        }}
        title="Konfirmasi Aksi"
      >
        <p>Konten dialog</p>
      </Dialog>,
    );

    expect(screen.getByRole('dialog')).toBeInTheDocument();
    await user.keyboard('{Escape}');
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
  });
});
