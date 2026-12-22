<?php

return [
    // Masa berlaku tautan reset (menit). Setelah itu tautan ditolak dan dibersihkan.
    'berlaku_menit' => 60,

    // Batas permintaan reset per akun per jam (mencegah akun orang lain dibanjiri email). Kelebihannya diabaikan diam-diam.
    'maks_per_jam' => 3,
];
