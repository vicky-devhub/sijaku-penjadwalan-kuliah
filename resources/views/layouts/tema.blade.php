{{-- Variabel warna tema dari Pengaturan > Identitas. Nilainya berasal dari PengaturanService yang hanya mengeluarkan #RRGGBB valid. --}}
<style>{!! \App\Services\PengaturanService::temaCss() !!}</style>
