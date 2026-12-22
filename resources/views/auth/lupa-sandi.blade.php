<x-auth.kartu judul="Lupa Password" subjudul="Masukkan NIM, NIDN, atau username Anda. Tautan untuk mengatur ulang kata sandi akan dikirim ke email yang terdaftar pada akun.">
    @if (session('status'))
        <div class="mt-4 rounded-lg border border-emerald-300 bg-emerald-50 p-3 text-sm text-emerald-900">{{ session('status') }}</div>
    @endif

    <form method="POST" action="{{ route('password.email') }}" class="mt-6 space-y-5">
        @csrf
        <div>
            <label for="username" class="block text-sm font-medium text-slate-700">NIM / NIDN / Username</label>
            <input id="username" name="username" type="text" value="{{ old('username') }}" required autofocus autocomplete="username"
                   class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 focus:border-[color:var(--tema-utama)] focus:outline-none focus:ring-2 focus:ring-[color:color-mix(in_srgb,var(--tema-utama)_30%,transparent)]">
            @error('username')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
        </div>
        <button type="submit" class="w-full rounded-lg bg-[color:var(--tema-utama)] px-4 py-2.5 font-semibold text-white transition focus:outline-none focus:ring-2 focus:ring-[color:var(--tema-aksen)] focus:ring-offset-2">Kirim Tautan Reset</button>
    </form>

    <p class="mt-6 text-center text-sm"><a href="{{ route('login') }}" class="text-[color:var(--tema-utama)] hover:underline">Kembali ke halaman masuk</a></p>
    <p class="mt-2 text-center text-xs text-slate-400">Akun tanpa email terdaftar: hubungi administrator program studi.</p>
</x-auth.kartu>
