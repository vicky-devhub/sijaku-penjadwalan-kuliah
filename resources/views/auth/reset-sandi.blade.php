<x-auth.kartu judul="Atur Ulang Kata Sandi">
    @if (! $user)
        <div class="mt-4 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">Tautan reset tidak valid atau sudah kedaluwarsa.</div>
        <p class="mt-6 text-center text-sm"><a href="{{ route('password.request') }}" class="text-[color:var(--tema-utama)] hover:underline">Minta tautan baru</a></p>
    @else
        <p class="mt-1 text-sm text-slate-500">Akun: <strong>{{ $user->username }}</strong>. Minimal 8 karakter, memuat huruf dan angka.</p>

        <form method="POST" action="{{ route('password.store') }}" class="mt-6 space-y-5">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <div>
                <label for="password" class="block text-sm font-medium text-slate-700">Password baru</label>
                <input id="password" name="password" type="password" required autofocus autocomplete="new-password"
                       class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 focus:border-[color:var(--tema-utama)] focus:outline-none focus:ring-2 focus:ring-[color:color-mix(in_srgb,var(--tema-utama)_30%,transparent)]">
                @error('password')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="password_confirmation" class="block text-sm font-medium text-slate-700">Ulangi password baru</label>
                <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password"
                       class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 focus:border-[color:var(--tema-utama)] focus:outline-none focus:ring-2 focus:ring-[color:color-mix(in_srgb,var(--tema-utama)_30%,transparent)]">
            </div>
            <button type="submit" class="w-full rounded-lg bg-[color:var(--tema-utama)] px-4 py-2.5 font-semibold text-white transition focus:outline-none focus:ring-2 focus:ring-[color:var(--tema-aksen)] focus:ring-offset-2">Simpan Password Baru</button>
        </form>
    @endif
</x-auth.kartu>
