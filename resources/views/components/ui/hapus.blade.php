@props(['action', 'pesan' => 'Hapus data ini? Tindakan ini tidak dapat dibatalkan.'])
<form method="POST" action="{{ $action }}" data-konfirmasi="{{ $pesan }}" class="inline">
    @csrf
    @method('DELETE')
    <button type="submit" class="text-sm font-medium text-red-600 hover:underline">Hapus</button>
</form>
