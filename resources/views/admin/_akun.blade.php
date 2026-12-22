{{-- Bagian akun login pada formulir dosen / mahasiswa. Variabel: $akun (User|null), $usernameDefault (teks bantuan) --}}
<div class="rounded-lg border border-slate-200 bg-slate-50 p-4">
    <h3 class="text-sm font-semibold text-[color:var(--tema-utama)]">Akun Login</h3>

    @if ($akun && $akun->hasRole('pimpinan'))
        <p class="mt-1 text-xs text-slate-500">Data ini ditautkan ke akun pimpinan <strong>{{ $akun->username }}</strong> ({{ $akun->jabatan ?: 'pimpinan' }}). Kelola akun, kata sandi, dan tautannya di menu Akun Pimpinan.</p>
    @elseif ($akun)
        <p class="mt-1 text-xs text-slate-500">Akun sudah ada. Kosongkan password jika tidak ingin menggantinya.</p>
        <div class="mt-3 grid gap-4 sm:grid-cols-2">
            <x-ui.field name="username" label="Username" :value="$akun->username" />
            <x-ui.field name="password" label="Password baru" type="password" autocomplete="new-password" hint="Minimal 8 karakter." />
        </div>
        <x-ui.centang name="akun_aktif" label="Akun aktif (dapat login)" :checked="$akun->is_aktif" class="mt-3" />
    @else
        <div x-data="{ buat: {{ old('buat_akun') ? 'true' : 'false' }} }">
            <input type="hidden" name="buat_akun" value="0">
            <label class="mt-2 inline-flex items-center gap-2 text-sm text-slate-700">
                <input type="checkbox" name="buat_akun" value="1" x-model="buat" @checked(old('buat_akun'))
                       class="rounded border-slate-300 text-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]">
                Buatkan akun login
            </label>
            <div x-show="buat" x-cloak class="mt-3 grid gap-4 sm:grid-cols-2">
                <x-ui.field name="username" label="Username" :hint="$usernameDefault" />
                <x-ui.field name="password" label="Password awal" type="password" autocomplete="new-password" hint="Minimal 8 karakter. Sampaikan ke pemilik akun dan minta diganti setelah login." />
            </div>
        </div>
    @endif
</div>
