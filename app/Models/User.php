<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable;

    protected $fillable = ['name', 'username', 'email', 'password', 'role_id', 'is_aktif', 'wajib_ganti_sandi', 'jabatan'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password'          => 'hashed',
            'is_aktif'          => 'boolean',
            'wajib_ganti_sandi' => 'boolean',
        ];
    }

    public function role(): BelongsTo   { return $this->belongsTo(Role::class); }
    public function dosen(): HasOne     { return $this->hasOne(Dosen::class); }
    public function mahasiswa(): HasOne { return $this->hasOne(Mahasiswa::class); }

    /** Pimpinan berjabatan penerima saran (Ketua Program Studi, Direktur Akademik, Direktur Sistem Informasi). */
    public function menerimaSaran(): bool
    {
        $jabatan = mb_strtolower(trim((string) $this->jabatan));

        return $this->hasRole('pimpinan') && $jabatan !== ''
            && in_array($jabatan, array_map('mb_strtolower', config('saran.jabatan_penerima', [])), true);
    }

    /** Pimpinan berjabatan penyetuju jadwal (Ketua Program Studi). */
    public function bolehMenyetujuiJadwal(): bool
    {
        $jabatan = mb_strtolower(trim((string) $this->jabatan));

        return $this->is_aktif && $this->hasRole('pimpinan') && $jabatan !== ''
            && in_array($jabatan, array_map('mb_strtolower', config('persetujuan.jabatan_penyetuju', [])), true);
    }

    /** Pimpinan yang juga dosen: akunnya ditautkan ke data dosen (Tahap 10H). */
    public function punyaDataDosen(): bool
    {
        return $this->hasRole('pimpinan') && $this->dosen !== null;
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role?->nama, $roles, true);
    }
}
