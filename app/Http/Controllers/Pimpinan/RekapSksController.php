<?php

namespace App\Http\Controllers\Pimpinan;

use App\Http\Controllers\Admin\RekapSksController as RekapSksAdmin;
use App\Support\TampilanJadwalPimpinan;
use Illuminate\Http\Request;

/**
 * Rekap SKS Dosen untuk pimpinan: tampilan dan unduhan sama dengan admin, hanya baca.
 * Pengelolaan beban tambahan dan SKS wajib tetap di sisi admin.
 */
class RekapSksController extends RekapSksAdmin
{
    protected function awalan(): string
    {
        return 'pimpinan';
    }

    protected function opsiTampil(): ?array
    {
        return TampilanJadwalPimpinan::opsi();
    }

    protected function penanda(array $f): ?string
    {
        return TampilanJadwalPimpinan::belumResmi($f['tampil'] ?? null) ? TampilanJadwalPimpinan::PENANDA : null;
    }

    /** Pimpinan memilih Dipublikasikan, Dalam peninjauan, atau keduanya; draf dan versi lama tidak pernah tampil. */
    protected function saring(Request $request): array
    {
        $data = $request->validate([
            'tampil'      => ['nullable', 'in:' . implode(',', array_keys(TampilanJadwalPimpinan::PILIHAN))],
            'semua_dosen' => ['nullable', 'boolean'],
        ]);
        $kunci = TampilanJadwalPimpinan::kunci($data['tampil'] ?? null);

        return ['status' => TampilanJadwalPimpinan::status($kunci), 'tampil' => $kunci, 'semua_dosen' => (bool) ($data['semua_dosen'] ?? false)];
    }
}
