<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;

/** Riwayat aktivitas (audit log). Hanya dibaca; tidak ada ubah atau hapus dari antarmuka. */
class AktivitasController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate([
            'q'      => ['nullable', 'string', 'max:100'],
            'aksi'   => ['nullable', 'string', 'max:40'],
            'user_id' => ['nullable', 'integer'],
            'dari'   => ['nullable', 'date'],
            'sampai' => ['nullable', 'date', 'after_or_equal:dari'],
        ]);

        $daftar = ActivityLog::with('user')
            ->when($data['q'] ?? null, fn ($q, $k) => $q->where('deskripsi', 'like', "%$k%"))
            ->when($data['aksi'] ?? null, fn ($q, $v) => $q->where('aksi', $v))
            ->when($data['user_id'] ?? null, fn ($q, $v) => $q->where('user_id', $v))
            ->when($data['dari'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($data['sampai'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v))
            ->latest('created_at')->latest('id')
            ->paginate(25)->withQueryString();

        return view('admin.aktivitas.index', [
            'daftar'  => $daftar,
            'opsiAksi' => ActivityLog::query()->select('aksi')->distinct()->orderBy('aksi')->pluck('aksi', 'aksi')->all(),
            'opsiUser' => User::whereIn('id', ActivityLog::query()->select('user_id')->whereNotNull('user_id')->distinct())->orderBy('name')->pluck('name', 'id')->all(),
        ]);
    }
}
