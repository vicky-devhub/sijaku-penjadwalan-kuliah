<x-app-layout>
    <x-slot name="title">Profil</x-slot>
    <x-slot name="header">
        <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Profil dan Password</h1>
    </x-slot>

    @if ($user->wajib_ganti_sandi)
        <div class="mb-6 max-w-5xl rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
            <strong>Ganti password awal Anda.</strong> Password saat ini diberikan oleh administrator. Menu lain baru dapat dibuka setelah Anda menggantinya.
            Gunakan minimal 8 karakter yang memuat huruf dan angka.
        </div>
    @endif

    <div class="grid max-w-5xl gap-6 lg:grid-cols-2">

        <section class="rounded-xl bg-white p-6 shadow-sm">
            <h2 class="font-semibold text-[color:var(--tema-utama)]">Data Akun</h2>
            <dl class="mt-4 space-y-3 text-sm">
                <div class="flex justify-between border-b border-slate-100 pb-2">
                    <dt class="text-slate-500">Nama</dt><dd class="font-medium">{{ $user->name }}</dd>
                </div>
                <div class="flex justify-between border-b border-slate-100 pb-2">
                    <dt class="text-slate-500">Username (NIM / NIDN)</dt><dd class="font-medium">{{ $user->username }}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-slate-500">Peran</dt><dd class="font-medium">{{ $user->role->label ?? '-' }}</dd>
                </div>
            </dl>
            <p class="mt-4 text-xs text-slate-400">Perubahan nama atau username dilakukan oleh administrator.</p>
        </section>

        <section class="rounded-xl bg-white p-6 shadow-sm">
            <h2 class="font-semibold text-[color:var(--tema-utama)]">Ganti Password</h2>
            <form method="POST" action="{{ route('password.update') }}" class="mt-4 space-y-4">
                @csrf
                @method('PUT')

                @php $bag = $errors->updatePassword; @endphp

                <div>
                    <label for="current_password" class="block text-sm font-medium text-slate-700">Password saat ini</label>
                    <input id="current_password" name="current_password" type="password" autocomplete="current-password"
                           class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 focus:border-[color:var(--tema-utama)] focus:outline-none focus:ring-2 focus:ring-[color:color-mix(in_srgb,var(--tema-utama)_30%,transparent)]">
                    @if ($bag->has('current_password'))
                        <p class="mt-1 text-sm text-red-600">{{ $bag->first('current_password') }}</p>
                    @endif
                </div>

                <div>
                    <label for="password" class="block text-sm font-medium text-slate-700">Password baru <span class="text-xs font-normal text-slate-400">(minimal 8 karakter, huruf dan angka)</span></label>
                    <input id="password" name="password" type="password" autocomplete="new-password"
                           class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 focus:border-[color:var(--tema-utama)] focus:outline-none focus:ring-2 focus:ring-[color:color-mix(in_srgb,var(--tema-utama)_30%,transparent)]">
                    @if ($bag->has('password'))
                        <p class="mt-1 text-sm text-red-600">{{ $bag->first('password') }}</p>
                    @endif
                </div>

                <div>
                    <label for="password_confirmation" class="block text-sm font-medium text-slate-700">Ulangi password baru</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password"
                           class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 focus:border-[color:var(--tema-utama)] focus:outline-none focus:ring-2 focus:ring-[color:color-mix(in_srgb,var(--tema-utama)_30%,transparent)]">
                </div>

                <button type="submit" class="rounded-lg bg-[color:var(--tema-utama)] px-4 py-2 text-sm font-semibold text-white hover:bg-[#0d336f]">
                    Simpan Password
                </button>
            </form>
        </section>
    </div>
</x-app-layout>
