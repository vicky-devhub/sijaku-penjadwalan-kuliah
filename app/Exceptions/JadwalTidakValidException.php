<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Dilempar JadwalManualService bila jadwal tidak boleh disimpan / diubah.
 * $hasil berisi daftar 'bentrok' (memblokir) dan 'peringatan' (boleh dilanjutkan setelah konfirmasi).
 */
class JadwalTidakValidException extends RuntimeException
{
    public function __construct(string $pesan, public array $hasil = ['bentrok' => [], 'peringatan' => []], public bool $perluKonfirmasi = false)
    {
        parent::__construct($pesan);
    }

    public static function dariPesan(string $pesan): self
    {
        return new self($pesan, ['bentrok' => [['jenis' => 'aturan', 'pesan' => $pesan, 'jadwal_id' => null]], 'peringatan' => []]);
    }
}
