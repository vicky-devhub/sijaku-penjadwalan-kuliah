import './bootstrap';

import Alpine from 'alpinejs';
import Swal from 'sweetalert2';

window.Alpine = Alpine;
window.Swal = Swal;

Alpine.start();

/**
 * Konfirmasi hapus: <form data-konfirmasi="Hapus data ini?"> ... </form>
 * Dipakai mulai Tahap 2 untuk semua tombol hapus.
 */
document.addEventListener('submit', (e) => {
    const form = e.target;
    const pesan = form.dataset?.konfirmasi;
    if (!pesan || form.dataset.terkonfirmasi) return;

    e.preventDefault();
    Swal.fire({
        icon: 'warning',
        title: 'Konfirmasi',
        text: pesan,
        showCancelButton: true,
        confirmButtonText: 'Ya, lanjutkan',
        cancelButtonText: 'Batal',
        confirmButtonColor: '#0B2A5B',
    }).then((hasil) => {
        if (hasil.isConfirmed) {
            form.dataset.terkonfirmasi = '1';
            form.submit();
        }
    });
});
