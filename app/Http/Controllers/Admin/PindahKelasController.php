<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Kelas;
use App\Models\Mahasiswa;
use App\Models\TahunAkademik;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Memindahkan kelas utama banyak mahasiswa sekaligus saat periode baru dimulai.
 * Kelas tujuan harus milik periode aktif. Kelas lama tetap tercatat pada riwayat kelas mahasiswa.
 */
class PindahKelasController extends Controller
{
    public function index(Request $request)
    {
        $aktif = TahunAkademik::aktif();
        $asal = $request->filled('asal') ? Kelas::with('semester.tahunAkademik')->find($request->query('asal')) : null;

        return view('admin.pindah-kelas.index', [
            'aktif'      => $aktif,
            'opsiAsal'   => $this->opsiKelas(null, true),
            'opsiTujuan' => $aktif ? $this->opsiKelas($aktif->id) : [],
            'asal'       => $asal,
            'daftar'     => $asal ? Mahasiswa::where('kelas_id', $asal->id)->orderBy('nim')->get() : collect(),
        ]);
    }

    public function proses(Request $request)
    {
        $aktif = TahunAkademik::aktif();
        if (! $aktif) {
            return back()->with('error', 'Belum ada tahun akademik aktif.');
        }

        $data = $request->validate([
            'asal'          => ['required', 'exists:kelas,id'],
            'tujuan'        => ['required', 'exists:kelas,id', 'different:asal'],
            'mahasiswa'     => ['required', 'array', 'min:1'],
            'mahasiswa.*'   => ['integer'],
            'kosongkan_tambahan' => ['nullable', 'boolean'],
        ], [
            'tujuan.different'   => 'Kelas tujuan harus berbeda dari kelas asal.',
            'mahasiswa.required' => 'Pilih minimal satu mahasiswa.',
            'mahasiswa.min'      => 'Pilih minimal satu mahasiswa.',
        ]);

        $tujuan = Kelas::with('semester')->findOrFail($data['tujuan']);
        if ($tujuan->semester->tahun_akademik_id !== $aktif->id) {
            return back()->withInput()->withErrors(['tujuan' => "Kelas tujuan harus milik periode aktif ({$aktif->nama_lengkap})."]);
        }
        $asal = Kelas::findOrFail($data['asal']);
        $kosongkan = (bool) ($data['kosongkan_tambahan'] ?? true);

        // Hanya mahasiswa yang benar-benar masih di kelas asal yang dipindahkan.
        $daftar = Mahasiswa::where('kelas_id', $asal->id)->whereIn('id', $data['mahasiswa'])->get();

        DB::transaction(function () use ($daftar, $tujuan, $kosongkan, $aktif) {
            foreach ($daftar as $mhs) {
                $mhs->sinkronRiwayatKelas();   // pastikan kelas lama sudah tercatat sebelum diganti
                $mhs->update(['kelas_id' => $tujuan->id]);

                if ($kosongkan) {
                    $lama = $mhs->kelasTambahan()
                        ->whereHas('semester', fn ($q) => $q->where('tahun_akademik_id', '!=', $aktif->id))
                        ->pluck('kelas.id');
                    if ($lama->isNotEmpty()) {
                        $mhs->kelasTambahan()->detach($lama->all());
                    }
                }
                $mhs->kelasTambahan()->detach($tujuan->id);   // kelas utama tidak boleh sekaligus tambahan
                $mhs->sinkronRiwayatKelas();
            }
        });

        ActivityLog::catat(
            'ubah', null,
            "Memindahkan {$daftar->count()} mahasiswa dari kelas {$asal->kode} ke kelas {$tujuan->kode} ({$aktif->nama_lengkap})",
            ['kelas_id' => $asal->id], ['kelas_id' => $tujuan->id, 'nim' => $daftar->pluck('nim')->all()],
        );

        return redirect()->route('admin.pindah-kelas.index')
            ->with('success', "{$daftar->count()} mahasiswa dipindahkan ke kelas {$tujuan->kode}.");
    }

    /** @return array<int,string> */
    private function opsiKelas(?int $idTa, bool $denganPeriode = false): array
    {
        return Kelas::select('kelas.*')
            ->join('semester', 'semester.id', '=', 'kelas.semester_id')
            ->with('semester.tahunAkademik')
            ->when($idTa, fn ($q) => $q->where('semester.tahun_akademik_id', $idTa))
            ->orderByDesc('semester.tahun_akademik_id')->orderBy('semester.angka')->orderBy('kelas.kode')
            ->get()
            ->mapWithKeys(fn ($k) => [$k->id => ($denganPeriode ? $k->semester->tahunAkademik->nama_lengkap . ' - ' : '') . "Sem {$k->semester->angka} - {$k->kode}"])
            ->all();
    }
}
