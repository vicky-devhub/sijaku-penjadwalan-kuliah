<?php

namespace Database\Seeders;

use App\Models\Dosen;
use App\Models\Kelas;
use App\Models\MataKuliah;
use App\Models\Ruangan;
use App\Models\Semester;
use App\Models\TahunAkademik;
use App\Support\PengelompokDosen;
use Illuminate\Database\Seeder;

/**
 * Data master awal yang DIBACA dari 4 PDF jadwal (ruangan, mata kuliah, dosen, kelas).
 * Semua baris ditandai "perlu_verifikasi" karena PDF memuat salah ketik dan label yang meragukan.
 * Tidak ada NIDN, kode mata kuliah, kapasitas ruangan, maupun data mahasiswa: PDF tidak memuatnya.
 * Penugasan dan jadwal TIDAK dibuat di sini (itu pekerjaan Tahap 3 dan Tahap 7).
 *
 * Aman dijalankan berulang (tidak membuat duplikat):
 *   php artisan db:seed --class=DataAwalPdfSeeder
 */
class DataAwalPdfSeeder extends Seeder
{
    public function run(): void
    {
        $ta = TahunAkademik::aktif();
        if (! $ta) {
            $this->command?->error('Tidak ada tahun akademik aktif. Jalankan dulu: php artisan db:seed --class=TahunAkademikSeeder');
            return;
        }

        $this->ruangan();
        $this->mataKuliah();
        $this->dosen();
        $this->kelas($ta);

        $this->command?->info('Data awal PDF dimuat. Semua baris berstatus "perlu verifikasi".');
    }

    private function ruangan(): void
    {
        foreach ($this->dataRuangan() as [$kode]) {
            $lab = str_starts_with($kode, 'LAB');
            Ruangan::firstOrCreate(['kode' => $kode], [
                'nama'              => $lab ? 'Laboratorium ' . substr($kode, 3) : 'Ruang ' . $kode,
                'jenis'             => $lab ? 'lab' : 'kelas',
                'is_aktif'          => true,
                'status_verifikasi' => 'perlu_verifikasi',
            ]);
        }
    }

    private function mataKuliah(): void
    {
        foreach ($this->dataMataKuliah() as [$nama, $sks, $jenis, $agama, $catatan]) {
            MataKuliah::firstOrCreate(
                ['nama_kunci' => MataKuliah::buatNamaKunci($nama), 'sks' => $sks],
                [
                    'nama'              => $nama,
                    'jenis_ruangan'     => $jenis,
                    'agama_khusus'      => $agama,
                    'wajib'             => true,
                    'status_verifikasi' => 'perlu_verifikasi',
                    'catatan'           => $catatan,
                ]
            );
        }
    }

    private function dosen(): void
    {
        $kelompok = PengelompokDosen::kelompokkan($this->dataDosen(), [Dosen::class, 'buatNamaKunci']);

        foreach ($kelompok as $d) {
            Dosen::firstOrCreate(['nama_kunci' => $d['nama_kunci']], [
                'nama_lengkap'      => $d['nama_lengkap'],
                'status_verifikasi' => 'perlu_verifikasi',
                'catatan'           => $d['catatan'],
            ]);
        }
    }

    private function kelas(TahunAkademik $ta): void
    {
        $semester = Semester::where('tahun_akademik_id', $ta->id)->pluck('id', 'angka');

        foreach ($this->daftarKelas() as $k) {
            if (! isset($semester[$k['semester']])) {
                continue;
            }
            Kelas::firstOrCreate(
                ['semester_id' => $semester[$k['semester']], 'kode' => $k['kode']],
                [
                    'nama'              => $k['nama'],
                    'tipe'              => $k['tipe'],
                    'konsentrasi'       => $k['konsentrasi'] ?? null,
                    'kelompok'          => $k['kelompok'] ?? null,
                    'status_verifikasi' => 'perlu_verifikasi',
                    'catatan'           => $k['catatan'] ?? null,
                ]
            );
        }
    }

    /** Daftar kelas sesuai label pada PDF. */
    private function daftarKelas(): array
    {
        $daftar = [];
        $genap = 'Sumber: PDF Genap 2025/2026. Periksa apakah masih berlaku pada periode aktif.';

        // Semester 1-3: kelas reguler berhuruf
        foreach ([1 => range('A', 'M'), 2 => range('A', 'N'), 3 => range('A', 'M')] as $sem => $huruf) {
            foreach ($huruf as $h) {
                $kode = $sem . $h;
                $catatan = null;
                if ($sem === 2) {
                    $catatan = $genap . ($kode === '2H' ? ' Label 2H muncul dua kali di PDF.' : '');
                }
                if ($sem === 3 && in_array($h, ['J', 'K', 'L', 'M'], true)) {
                    $catatan = 'Urutan label 3J sampai 3M pada PDF meragukan; periksa.';
                }
                $daftar[] = [
                    'semester' => $sem, 'kode' => $kode,
                    'nama' => ($sem === 1 ? 'Infor. ' : 'Informatika ') . $kode,
                    'tipe' => 'reguler', 'catatan' => $catatan,
                ];
            }
        }

        // Semester 4-7: kelas konsentrasi / gabungan. jumlah kelompok per konsentrasi menurut PDF.
        $peta = [
            4 => ['tipe' => 'gabungan',    'JAR' => 4, 'MUL' => 4, 'RPL' => 4, 'SIG' => 2, 'WEB' => 3],
            5 => ['tipe' => 'konsentrasi', 'JAR' => 4, 'MUL' => 4, 'RPL' => 3, 'SIG' => 2, 'WEB' => 3],
            6 => ['tipe' => 'gabungan',    'JAR' => 4, 'MUL' => 4, 'RPL' => 4, 'SIG' => 3, 'WEB' => 4],
            7 => ['tipe' => 'gabungan',    'JAR' => 4, 'MUL' => 4, 'RPL' => 3, 'SIG' => 3, 'WEB' => 4],
        ];
        foreach ($peta as $sem => $def) {
            $tipe = $def['tipe'];
            unset($def['tipe']);
            foreach ($def as $kons => $jumlah) {
                foreach (range(1, $jumlah) as $n) {
                    $kode = $tipe === 'konsentrasi' ? "$sem $kons $n" : "$sem GAB $n $kons";
                    $daftar[] = [
                        'semester' => $sem, 'kode' => $kode, 'nama' => $kode,
                        'tipe' => $tipe, 'konsentrasi' => $kons, 'kelompok' => $n,
                        'catatan' => in_array($sem, [4, 6], true) ? $genap : null,
                    ];
                }
            }
        }

        return $daftar;
    }

    /** [kode] - ruangan yang muncul pada PDF (spasi dihapus: "LAB 3" -> LAB3). */
    private function dataRuangan(): array
    {
        return [
        ['LAB1'],
        ['LAB2'],
        ['LAB3'],
        ['LAB4'],
        ['LAB5'],
        ['LAB6'],
        ['LAB7'],
        ['A1'],
        ['A2'],
        ['B7'],
        ['B8'],
        ['B10'],
        ['B11'],
        ['B12'],
        ['C1'],
        ['C2'],
        ['C3'],
        ['E7'],
        ['E9'],
        ['E10'],
        ['E11'],
        ['E12'],
        ['G1'],
        ['G2'],
        ['G7'],
        ['G8'],
        ['G9'],
        ['H1'],
        ['H2'],
        ['H3'],
        ['H4'],
        ['H5'],
        ['H6'],
        ['R1'],
        ['R2'],
        ['R3'],
        ['R4'],
        ['R5'],
        ['R6'],
        ];
    }

    /** [nama, sks, jenis_ruangan, agama_khusus, catatan] - ejaan salah ketik sudah digabung. */
    private function dataMataKuliah(): array
    {
        return [
        ['Administrasi Website', 3, 'lab', null, null],
        ['Agama', 3, 'kelas', null, 'Pada PDF Genap 2025/2026 pengampu tertulis \'Pindah Ke GAB ...\'; agama yang dimaksud perlu dipastikan'],
        ['Agama Hindu', 3, 'kelas', 'hindu', 'Ejaan di PDF bervariasi: Agama (Hindu) (digabung)'],
        ['Agama Islam', 3, 'kelas', 'islam', null],
        ['Agama Katolik', 3, 'kelas', 'katolik', 'Ejaan di PDF bervariasi: Agama (Katolik) (digabung)'],
        ['Agama Protestan', 3, 'kelas', 'protestan', 'Ejaan di PDF bervariasi: Agama (Kristen Protestan) (digabung)'],
        ['Algoritma & Pemrograman Terstruktur', 3, 'kelas', null, null],
        ['Aljabar Linear', 3, 'kelas', null, null],
        ['Analisa Informasi Geospasial', 3, 'kelas', null, null],
        ['Analisis Citra Satelit', 3, 'lab', null, null],
        ['Analisis dan Desain Sistem Jaringan', 2, 'lab', null, null],
        ['Analisis dan Perancangan Sistem', 3, 'kelas', null, null],
        ['Aplikasi Animasi', 3, 'lab', null, null],
        ['Aplikasi Client Server', 3, 'lab', null, null],
        ['Aplikasi Mobile I', 3, 'lab', null, null],
        ['Aplikasi Mobile II', 3, 'lab', null, null],
        ['Aplikasi Pengolah Audio & Video', 3, 'lab', null, null],
        ['Bahasa Indonesia', 3, 'kelas', null, 'Muncul pada jadwal semester 7; perlu dipastikan apakah benar'],
        ['Bahasa Inggris', 2, 'kelas', null, null],
        ['Broadcasting', 2, 'lab', null, null],
        ['Budaya Etika dan Karakter Tana Luwu', 3, 'kelas', null, null],
        ['Cloud Computing', 3, 'kelas', null, null],
        ['Content Management System', 2, 'lab', null, null],
        ['Dasar-Dasar Statistika', 2, 'kelas', null, null],
        ['Data Mining', 3, 'kelas', null, null],
        ['Desain Grafis', 3, 'lab', null, null],
        ['Desain UI/UX', 2, 'lab', null, null],
        ['Disain Komunikasi Visual', 2, 'lab', null, null],
        ['E-Commerce', 2, 'kelas', null, null],
        ['E-Government', 2, 'kelas', null, null],
        ['Elektronika Digital', 2, 'kelas', null, null],
        ['Enterprise Resource Planning', 2, 'kelas', null, null],
        ['Etika Profesi', 2, 'kelas', null, null],
        ['Etika Profesi Informatika', 3, 'kelas', null, null],
        ['Exploitasi Jaringan', 2, 'kelas', null, null],
        ['Game Disain', 2, 'lab', null, null],
        ['Geografi Informasi', 2, 'kelas', null, null],
        ['Grafik 3D', 2, 'lab', null, null],
        ['Grafika Komputer', 2, 'kelas', null, null],
        ['IT Audit & Budgeting', 2, 'kelas', null, null],
        ['Interaksi Manusia & Komputer', 3, 'kelas', null, null],
        ['Internet of Things', 3, 'kelas', null, null],
        ['Jaringan Komputer', 3, 'lab', null, null],
        ['Jaringan Komputer Lanjut', 2, 'lab', null, null],
        ['Jaringan Nirkabel', 3, 'lab', null, null],
        ['Kartografi Digital', 3, 'lab', null, null],
        ['Keamanan Jaringan', 2, 'kelas', null, null],
        ['Keamanan Komputer', 2, 'kelas', null, null],
        ['Keamanan Web', 2, 'kelas', null, null],
        ['Kecerdasan Buatan', 3, 'kelas', null, 'Ejaan di PDF bervariasi: kecerdasan Buatan (digabung)'],
        ['Kewarganegaraan', 2, 'kelas', null, 'Mungkin sama dengan \'Pendidikan Kewarganegaraan\' (semester 1); perlu dipastikan'],
        ['Konsep Sistem Informasi', 2, 'kelas', null, null],
        ['Literasi Digital', 3, 'kelas', null, 'Muncul pada jadwal semester 7; perlu dipastikan apakah benar'],
        ['Manajemen Proyek Perangkat Lunak', 2, 'kelas', null, null],
        ['Manajemen Survei dan Pemetaan', 2, 'kelas', null, null],
        ['Meteorologi dan Klimatologi', 2, 'kelas', null, null],
        ['Multimedia Interaktif', 3, 'lab', null, null],
        ['Multimedia dan Konversi', 3, 'lab', null, null],
        ['Pancasila', 2, 'kelas', null, 'Mungkin sama dengan \'Pendidikan Pancasila\' (semester 1); perlu dipastikan; Muncul pada jadwal semester 7; perlu dipastikan apakah benar'],
        ['Pemrograman Mikrokontroller', 3, 'lab', null, null],
        ['Pemrograman Visual', 3, 'lab', null, null],
        ['Pendidikan Kewarganegaraan', 2, 'kelas', null, null],
        ['Pendidikan Pancasila', 2, 'kelas', null, null],
        ['Pengembangan Kreatifitas Mahasiswa', 3, 'kelas', null, null],
        ['Penginderaan Jauh', 2, 'kelas', null, null],
        ['Pengolahan Citra Digital', 3, 'lab', null, null],
        ['Perencanaan & Model Pengembangan Sistem Geografi', 2, 'lab', null, null],
        ['Rekayasa Perangkat Lunak', 2, 'kelas', null, 'Ejaan di PDF bervariasi: Rekayasa Perangkat lunak, Rekayasa Perangkat lunask, Rekayasa perangkat Lunak (digabung)'],
        ['Rekayasa Ulang Perangkat Lunak', 2, 'kelas', null, null],
        ['Rekayasa Website', 3, 'kelas', null, null],
        ['Riset Teknologi Informasi', 3, 'kelas', null, null],
        ['Security Multimedia', 3, 'kelas', null, null],
        ['Sistem Basis Data', 3, 'kelas', null, null],
        ['Sistem Informasi Geografis', 3, 'lab', null, null],
        ['Sistem Operasi Berbasis Jaringan', 3, 'lab', null, null],
        ['Sistem Pakar', 3, 'kelas', null, null],
        ['Sistem Paralel dan Distribusi', 2, 'kelas', null, null],
        ['Sistem Pendukung Keputusan', 3, 'kelas', null, null],
        ['Sistem Testing & Implementasi', 2, 'kelas', null, null],
        ['Struktur Data', 3, 'kelas', null, 'Ejaan di PDF bervariasi: Struktur Dats (digabung)'],
        ['SysAdmin', 3, 'lab', null, null],
        ['Technopreneur', 2, 'kelas', null, null],
        ['Teknik Optimasi', 2, 'kelas', null, null],
        ['Teori Bahasa & Automata', 2, 'kelas', null, 'Ejaan di PDF bervariasi: Teori Bahsa dan Automata (digabung)'],
        ['Testing Jaringan', 2, 'lab', null, null],
        ['Verifikasi dan Validasi Jaringan', 3, 'lab', null, null],
        ['Web Design', 3, 'lab', null, null],
        ['Web Mobile', 2, 'lab', null, null],
        ['Web Programming', 3, 'lab', null, null],
        ['WebGis', 2, 'lab', null, 'Ejaan di PDF bervariasi: Webgis (digabung)'],
        ['Webserver', 3, 'lab', null, null],
        ['Website Berbasis Framework', 3, 'lab', null, null],
        ];
    }

    /** [nama seperti tertulis di PDF, jumlah kemunculan]. Baris "Tim Dosen" dan "Pindah Ke GAB ..." bukan nama orang dan tidak disertakan. */
    private function dataDosen(): array
    {
        return [
        ['Ehkar Genox, S.Pd., M.Pd.', 15],
        ['Ehkarren Yfaqax, S.Pd., M.Pd', 2],
        ['Ehkarren Yfaqax, S.Pd., M.Pd.', 15],
        ['Ensek Yfaqax Kesotm, S.Pd., M.Pd.', 1],
        ['Ahmad, S.H., M.H.', 1],
        ['Eqxesattoye, S.Pd., M.Pd.', 13],
        ['Erlnoet Seqsax, S.Kom., M.Pd.', 13],
        ['Eros Yaxfe Yexaset, S.Kom., M.Pd.', 12],
        ['Etko Pasexko, S.Pd., M.Pd', 7],
        ['Etko Pasexko, S.Pd., M.Pd.', 10],
        ['Exofeko Taxlerew, S.Si., M.T', 2],
        ['Exfeko Taxlerew, S.Si., M.T.', 4],
        ['Eycex Etey, S.Pd., M.Pd,', 6],
        ['Eycex Etey, S.Pd., M.Pd.', 7],
        ['Heyu Ero, S.Pd., M.Pd.', 14],
        ['Hiyyi Nixkoete,S.S.,M.Hum.', 1],
        ['Kexsecezo, S.Pd., M.Pd.', 10],
        ['Kiyo Tuboetzo, S.Si., M.Si', 2],
        ['Kiyo Tuboetzo, S.Si., M.Si.', 2],
        ['Koetxekoqe Vxeyzo, S.Kom., M.Kom.', 17],
        ['Dr. Extnf Oxneto, S.Pd., M.Pd.', 8],
        ['Dr. Izoq, M.Pd.', 2],
        ['Dr. H. Yini, S.Pd., M.Pd.', 1],
        ['Dr. Ojncet Saoy, S.ST, MPS.Sp.', 8],
        ['Dr. Ojncet Saoy, S.ST., MPS.Sp.', 7],
        ['Dr. Qexzoto, M.Pd.', 1],
        ['Dr. Saxtoezo, S.Pd., M.Pd.', 7],
        ['Dr. Sayroeko, S.Pd., M.Pd.', 3],
        ['Dr. Toyxeito, M.Pd.', 1],
        ['Dr. Toyxeito, S.Pd., M.Pd.', 11],
        ['Dr. Vezsetoex, S.Pd., M.Pd.', 2],
        ['Dr. Yxo Xenefa, S.Pd., M.Pd.', 1],
        ['Dr. Yatexto Feyye, M.Pd.', 2],
        ['Dr. Yatexto Feyye, S.Pd., M.Pd.', 1],
        ['Dr. Yfesya Eres, S.Pd., M.Pd.', 4],
        ['Dr. Zealow, S.Pd., M.Pd.', 1],
        ['Dr. Farbote Seiyexo, S.Si., M.Pd.', 2],
        ['Dr. Farboteseiyexo, S,Pd,. M.Pd.', 1],
        ['Ixcot Yaqse, S.Kom., M.Kom.', 14],
        ['Ibe Yunxoezo, S.Pd., M.Pd.', 1],
        ['Lenxar Heyox, S,Pd., M.Pd.', 1],
        ['Lenxar Heyox, S.Pd., M.Pd', 1],
        ['Lepex Tubxoetyfen Feyox, S.Kom., M.Kom.', 8],
        ['Lepex Tubxoetyfen Feyox. S.Kom., M.Kom.', 8],
        ['Lexok Ecerakkot, S.T., M.Kom.', 6],
        ['Lozxe Er Etynuxo, S.Pd., M.Pd.', 2],
        ['Lozxen Iqe Yayorecezo, S.Kom., M.Kom.', 9],
        ['Lozxo Payso, S.Si., M.Sc.', 6],
        ['Lozxo Payso, S.Si., M.Si.', 1],
        ['Lozxoeto E, S.Pd., M.Pd.', 2],
        ['Lozxoeto, S.Pd., M.Pd.', 4],
        ['Nexkoete, S.Kom., M.M.', 14],
        ['Nexkoetzu, S.Pd., M.Pd.', 2],
        ['Niko Riuto Eyhako, S.Kom., M.Kom.', 7],
        ['Nikf Riuto Eyhako, S.Kom., M.Kom', 5],
        ['Norke Xensecezo, S.Si., M.Si.', 3],
        ['O Tfuset Extese, S.P., M.P.', 1],
        ['O Tfuset Extese, S.P., M.Si.', 1],
        ['Orsoezo Orrotm, S.Si., M.Pd.', 3],
        ['Oxoetye, S.Si., M.Sc.', 15],
        ['Oxsecezo Geiter, S.Kom., M.Kom.', 4],
        ['Pasextoezo, S.Pd., M.Pd.', 16],
        ['Qneixezo, S.Pd., M.Pd.', 1],
        ['Roy Yamoetzu, S.Pd., M.Pd.', 10],
        ['S. Emay Qnurorax Xenset, S.Kom., M.Kom.', 17],
        ['S. Ornes Exoil, S.Kom., M.Kom.', 14],
        ['Seyrakkot, S.Pd., M.Pd.', 3],
        ['San. Eqxes Nesgen, S.Kom., M.Kom', 7],
        ['San. Eqxes Nesgen, S.Kom., M.Kom.', 7],
        ['San. Lexok Ecerakkot, S.T., M.Kom.', 7],
        ['San. Fayxor Setzubeto, S.E., M.E', 2],
        ['Sanessek Oknes Xayko, S.T., M.Kom.', 15],
        ['Toxyer, S.Kom., M.Pd.', 9],
        ['Toxcete, S.Pd., M.Pd.', 11],
        ['Tax Ettoye, S.Kom., M.Kom', 7],
        ['Tax Ettoye, S.Kom., M.Kom.', 7],
        ['Tax Sanepoxen Fatay, S.Pd., M.Kes.', 1],
        ['Taxeyoe, S.Pd., M.Pd.', 1],
        ['Taxjneixeto Qekox, S.Kom., M.Kom.', 14],
        ['Taxsereyexo Oyseor, S.Si., M.Si.', 1],
        ['Taax Otyet Zetmqiretmo, S.Pd., M.Pd.', 5],
        ['Taax Otyet Zetmqiretmo, S.Pd., M.Pd., M.Tesol', 4],
        ['Vezuhat, S.Pd., M.Pd.', 5],
        ['Vixseko Qayase, S.Kom., M.Kom.', 16],
        ['Vizxay Revitm, S.Pd., M.Pd.', 2],
        ['Prof. Se\'Xalo, SPd., M.Pd.', 1],
        ['Xensecezo Ave, S.Pd., M.Pd.', 1],
        ['Xokcet, S.Sos., M.M.', 1],
        ['Xou Lehxoqe Veyetkexet, S.Pd., M.Pd.', 1],
        ['Xoyte Yexo, S.Kom., M.Kom.', 15],
        ['Xuysoezo, S.Pd., M.T.', 16],
        ['Xanesen, S.Kom., M.Kom.', 17],
        ['Xaysere, S.Kom., M.Kom.', 15],
        ['Yelcet Qeyse, S.Kom., M.Pd.', 15],
        ['Yeolar Hejnxo, S.Pd., M.Pd.', 9],
        ['Ynotkf Iqecezo, S.Pd., M.Pd.', 17],
        ['Yoearneq, S.Kom., M.Pd.', 14],
        ['Yxo Vecitetm, S.Pd., M.Pd.', 1],
        ['Yanexko, S.Pd., M.Pd.', 13],
        ['Yaqsecezo Yfes, S.Si., M.Pd.', 1],
        ['Yaqsecezo, S.Pd., M.Pd.', 14],
        ['Yaqsecezo, S.Pd., M.Pd. (PMAT)', 2],
        ['Yatexzo Jeshehe, S.Si., M.Sc.', 3],
        ['Yavexset, S.S., M.Hum', 6],
        ['Yavexset, S.S., M.Hum.', 5],
        ['Yavxoeko, S.Ag., M.Pd.', 12],
        ['Yfelxoeko, S.Kom, M.Kom.', 12],
        ['Zxo Hutket Qxoycotexyu, S.Pd., M.Pd.', 9],
        ['Zyesxezar\'Eito, S.S., M.Hum', 7],
        ['Zyesxezar\'eito, S.S., M.Hum', 9],
        ['Arben, S.Kom., M.M.', 14],
        ['Bojqf Hot Kpaysot, S.Kom., M.Kom.', 7],
        ['Bojqf Hot Kpaysot. S.Kom., M.Kom.', 8],
        ['Cenfa Nokefez, S.IP., M.H', 1],
        ['Coyta Qaxtoeko, S.Kom., M.Kom.', 13],
        ];
    }
}
