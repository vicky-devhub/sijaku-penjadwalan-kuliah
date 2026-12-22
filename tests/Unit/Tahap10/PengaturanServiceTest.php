<?php

namespace Tests\Unit\Tahap10;

use App\Services\PengaturanService;
use PHPUnit\Framework\TestCase;

/** Bagian murni (tanpa database): daftar definisi harus utuh dan konsisten. */
class PengaturanServiceTest extends TestCase
{
    public function test_setiap_definisi_lengkap_dan_kunci_tidak_ganda(): void
    {
        $kunci = [];
        foreach (PengaturanService::DEFINISI as $kelompok => $isi) {
            foreach ($isi as $k => $d) {
                $this->assertCount(4, $d, "$kelompok.$k");
                $this->assertContains($d[1], ['teks', 'jam', 'angka', 'warna'], "$kelompok.$k");
                $this->assertNotContains($k, $kunci, "kunci ganda: $k");
                $kunci[] = $k;
            }
        }
        $this->assertGreaterThan(15, count($kunci));
        foreach (['nama_aplikasi', 'nama_singkat_aplikasi', 'singkatan_institusi', 'alamat_institusi', 'kontak_institusi', 'warna_utama', 'warna_aksen', 'warna_login'] as $k) {
            $this->assertContains($k, $kunci, "kunci tampilan hilang: $k");
        }
    }

    public function test_bawaan_jam_dan_retensi_sesuai_aturan_awal_sistem(): void
    {
        $this->assertSame('07:30', PengaturanService::bawaan('jam_mulai_operasional'));
        $this->assertSame('18:00', PengaturanService::bawaan('jam_selesai_operasional'));
        $this->assertSame('50', PengaturanService::bawaan('menit_per_sks'));
        $this->assertSame('365', PengaturanService::bawaan('retensi_log_hari'));
        $this->assertSame('90', PengaturanService::bawaan('retensi_notifikasi_hari'));
        $this->assertSame('24', PengaturanService::bawaan('retensi_impor_jam'));
        $this->assertSame('[1,2,3,4,5,6]', PengaturanService::bawaan('hari_aktif'));
    }

    public function test_validasi_dan_kecerahan_warna(): void
    {
        foreach (['#0B2A5B', '#c9a227', '#FFFFFF'] as $baik) {
            $this->assertSame(true, PengaturanService::warnaValid($baik), $baik);
        }
        foreach (['', 'red', '#FFF', '#12345G', '0B2A5B', '#0B2A5B;', 'url(x)'] as $buruk) {
            $this->assertSame(false, PengaturanService::warnaValid($buruk), $buruk);
        }
        $this->assertSame(false, PengaturanService::warnaTerang('#0B2A5B'));   // navy: teks putih
        $this->assertSame(true, PengaturanService::warnaTerang('#C9A227'));    // emas: terlalu terang untuk teks putih
        $this->assertSame(true, PengaturanService::warnaTerang('#F5E9C8'));
        $this->assertSame(true, PengaturanService::warnaTerang('#FFFFFF'));
        $this->assertSame(false, PengaturanService::warnaTerang('bukan warna'));
    }

    public function test_kontras_wcag_dihitung_benar(): void
    {
        $this->assertSame(21.0, round(PengaturanService::kontras('#000000', '#FFFFFF'), 1));
        $this->assertSame(1.0, round(PengaturanService::kontras('#0B2A5B', '#0B2A5B'), 1));
        $this->assertSame(PengaturanService::kontras('#0B2A5B', '#FFFFFF'), PengaturanService::kontras('#FFFFFF', '#0B2A5B'));   // simetris
        $this->assertSame(true, PengaturanService::kontras('#0B2A5B', '#FFFFFF') >= PengaturanService::KONTRAS_UTAMA_PUTIH);
        $this->assertSame(false, PengaturanService::kontras('#FFFF00', '#FFFFFF') >= PengaturanService::KONTRAS_UTAMA_PUTIH);   // kuning: tidak terbaca dengan teks putih
    }

    public function test_setiap_tema_siap_pakai_memenuhi_aturan_kontras_dan_berformat_benar(): void
    {
        $this->assertSame(true, count(PengaturanService::TEMA) >= 3);
        $this->assertSame('#0B2A5B', PengaturanService::TEMA['navy-emas'][1]);                 // tema pertama = bawaan sistem
        $this->assertSame('#C9A227', PengaturanService::TEMA['navy-emas'][2]);
        foreach (PengaturanService::TEMA as $slug => [$nama, $utama, $aksen]) {
            $this->assertSame(true, $nama !== '', $slug);
            $this->assertSame(true, PengaturanService::warnaValid($utama) && PengaturanService::warnaValid($aksen), $slug);
            $this->assertSame(true, PengaturanService::kontras($utama, '#FFFFFF') >= PengaturanService::KONTRAS_UTAMA_PUTIH, "$slug: utama terlalu terang");
            $this->assertSame(true, PengaturanService::kontras($aksen, $utama) >= PengaturanService::KONTRAS_AKSEN_UTAMA, "$slug: aksen kurang kontras");
        }
    }

    public function test_warna_hover_lebih_terang_dan_tetap_berformat_valid(): void
    {
        $hover = PengaturanService::warnaHover('#0B2A5B');

        $this->assertSame('#2D4872', $hover);
        $this->assertSame(true, PengaturanService::warnaValid($hover));
        $this->assertSame(true, PengaturanService::luminansi($hover) > PengaturanService::luminansi('#0B2A5B'));
        $this->assertSame('#000000' === PengaturanService::warnaHover('#000000'), false);         // hitam pun dicerahkan
        $this->assertSame('#FFFFFF', PengaturanService::warnaHover('#FFFFFF'));
    }

    public function test_label_kunci_dikenal_dan_kunci_asing_dikembalikan_apa_adanya(): void
    {
        $this->assertSame('Hari kuliah aktif', PengaturanService::label('hari_aktif'));
        $this->assertSame('Menit per SKS', PengaturanService::label('menit_per_sks'));
        $this->assertSame('kunci_asing', PengaturanService::label('kunci_asing'));
    }
}
