            {{-- Tema warna seluruh halaman --}}
            <div class="mb-5 rounded-lg border border-slate-200 p-3"
                 x-data="{ utama: '{{ old('warna_utama', $warnaUtama) }}', aksen: '{{ old('warna_aksen', $warnaAksen) }}' }">
                <p class="mb-1 text-sm font-medium text-slate-700">Tema warna</p>
                <p class="mb-3 text-xs text-slate-500">Berlaku untuk sidebar, tombol, judul, dan penanda menu di seluruh halaman. Pilih tema siap pakai, atau atur warna sendiri.</p>

                <div class="mb-3 flex flex-wrap gap-2">
                    @foreach ($tema as $slug => [$namaTema, $u, $a])
                        <button type="button" @click="utama = '{{ $u }}'; aksen = '{{ $a }}'" data-tema="{{ $slug }}"
                                class="flex items-center gap-2 rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs text-slate-700 hover:bg-slate-50">
                            <span class="flex h-5 w-8 overflow-hidden rounded border border-slate-200"><span class="w-1/2" style="background: {{ $u }}"></span><span class="w-1/2" style="background: {{ $a }}"></span></span>
                            {{ $namaTema }}
                        </button>
                    @endforeach
                </div>

                <div class="flex flex-wrap items-start gap-4">
                    <div class="grid flex-1 gap-3 sm:grid-cols-2">
                        @foreach (['warna_utama', 'warna_aksen'] as $kunci)
                            @php [$label, , , $bantuan] = $definisi['tampilan'][$kunci]; @endphp
                            <x-ui.field :name="$kunci" :label="$label" type="color" :value="$kunci === 'warna_utama' ? $warnaUtama : $warnaAksen" required :hint="$bantuan"
                                        style="height:2.5rem;padding:0.2rem" x-model="{{ $kunci === 'warna_utama' ? 'utama' : 'aksen' }}" />
                        @endforeach
                    </div>
                    {{-- Pratinjau langsung: sidebar mini dan tombol --}}
                    <div class="w-44 shrink-0 overflow-hidden rounded-lg border border-slate-200 text-[11px]">
                        <div class="px-3 py-2 font-semibold text-white" :style="'background:' + utama">Sidebar</div>
                        <div class="border-l-4 px-3 py-1 text-white/90" :style="'background:' + utama + '; border-color:' + aksen">Menu aktif</div>
                        <div class="flex items-center gap-2 bg-white p-2">
                            <span class="rounded px-2 py-1 font-medium text-white" :style="'background:' + utama">Simpan</span>
                            <span class="rounded px-2 py-1 font-medium" :style="'background:' + aksen + '; color:' + utama">Emas</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="mb-5 flex flex-wrap items-center gap-4 rounded-lg border border-slate-200 p-3">
                @if ($logoUrl)
                    <img src="{{ $logoUrl }}" alt="Logo saat ini" class="h-16 w-16 rounded-full border border-slate-200 bg-white object-contain p-1">
                @else
                    <span class="flex h-16 w-16 items-center justify-center rounded-full border-2 border-[color:var(--tema-aksen)] bg-[color:var(--tema-utama)] text-xs font-bold text-[color:var(--tema-aksen)]">{{ $nilai['singkatan_institusi'] }}</span>
                @endif
                <div class="min-w-0 flex-1">
                    <label for="logo" class="mb-1 block text-sm font-medium text-slate-700">Logo institusi</label>
                    <input id="logo" name="logo" type="file" accept="image/png,image/jpeg,image/webp"
                           class="block w-full text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-[color:var(--tema-utama)] file:px-3 file:py-2 file:text-sm file:font-medium file:text-white hover:file:bg-[color:var(--tema-utama-hover)]">
                    <p class="mt-1 text-xs text-slate-500">PNG, JPG, atau WebP; maksimal 1 MB; 64 sampai 3000 piksel. Disarankan persegi dengan latar transparan. SVG tidak diterima. {{ $logoUrl ? 'Mengunggah logo baru menggantikan yang lama.' : 'Belum ada logo: sistem menampilkan singkatan institusi.' }}</p>
                    @error('logo')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                    @if ($logoUrl)
                        <label class="mt-2 inline-flex items-center gap-2 text-sm text-slate-700">
                            <input type="hidden" name="hapus_logo" value="0">
                            <input type="checkbox" name="hapus_logo" value="1" @checked(old('hapus_logo')) class="rounded border-slate-300 text-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]">
                            Hapus logo saat ini
                        </label>
                    @endif
                </div>
            </div>

            {{-- Latar halaman masuk --}}
            <div class="mb-5 rounded-lg border border-slate-200 p-3">
                <p class="mb-2 text-sm font-medium text-slate-700">Panel halaman masuk</p>
                <div class="flex flex-wrap items-start gap-4">
                    <div class="relative h-24 w-40 shrink-0 overflow-hidden rounded-lg border border-slate-200"
                         style="background-color: {{ $warnaLogin }}; @if ($latarUrl) background-image: url('{{ $latarUrl }}'); background-size: cover; background-position: center; @endif">
                        @if ($latarUrl)
                            <div class="absolute inset-0" style="background-color: {{ $warnaLogin }}; opacity: {{ \App\Services\PengaturanService::overlayLogin() }}"></div>
                        @endif
                        <span class="relative flex h-full items-end p-2 text-xs font-semibold {{ \App\Services\PengaturanService::warnaTerang($warnaLogin) && ! $latarUrl ? 'text-slate-900' : 'text-white' }}">Pratinjau</span>
                    </div>
                    <div class="min-w-0 flex-1 space-y-3">
                        <div x-data="{ ikut: {{ old('login_ikut_utama', $nilai['warna_login'] === '' ? 1 : 0) ? 'true' : 'false' }} }" class="space-y-3">
                            <label class="inline-flex items-center gap-2 text-sm text-slate-700">
                                <input type="hidden" name="login_ikut_utama" value="0">
                                <input type="checkbox" name="login_ikut_utama" value="1" x-model="ikut" class="rounded border-slate-300 text-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]">
                                Ikuti warna utama
                            </label>
                            <div class="grid gap-3 sm:grid-cols-2">
                                @php [$labelW, , , $bantuanW] = $definisi['tampilan']['warna_login']; [$labelO, , , $bantuanO] = $definisi['tampilan']['overlay_login']; @endphp
                                <x-ui.field name="warna_login" :label="$labelW" type="color" :value="$nilai['warna_login'] !== '' ? $nilai['warna_login'] : $warnaUtama" :hint="$bantuanW"
                                            style="height:2.5rem;padding:0.2rem" x-bind:disabled="ikut" />
                                <x-ui.field name="overlay_login" :label="$labelO" type="number" :value="$nilai['overlay_login']" required :hint="$bantuanO" />
                            </div>
                        </div>
                        <div>
                            <label for="latar_login" class="mb-1 block text-sm font-medium text-slate-700">Gambar latar (opsional)</label>
                            <input id="latar_login" name="latar_login" type="file" accept="image/png,image/jpeg,image/webp"
                                   class="block w-full text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-[color:var(--tema-utama)] file:px-3 file:py-2 file:text-sm file:font-medium file:text-white hover:file:bg-[color:var(--tema-utama-hover)]">
                            <p class="mt-1 text-xs text-slate-500">PNG, JPG, atau WebP; maksimal 2 MB; 800x500 sampai 6000x6000 piksel (disarankan 1920x1080). Warna di atas tetap menjadi lapisan penutup agar tulisan terbaca. SVG tidak diterima.</p>
                            @error('latar_login')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                            @if ($latarUrl)
                                <label class="mt-2 inline-flex items-center gap-2 text-sm text-slate-700">
                                    <input type="hidden" name="hapus_latar_login" value="0">
                                    <input type="checkbox" name="hapus_latar_login" value="1" @checked(old('hapus_latar_login')) class="rounded border-slate-300 text-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]">
                                    Hapus gambar latar saat ini (kembali ke warna polos)
                                </label>
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                @foreach ($definisi['tampilan'] as $kunci => [$label, , , $bantuan])
                    @continue (in_array($kunci, ['warna_utama', 'warna_aksen', 'warna_login', 'overlay_login'], true))
                    <x-ui.field :name="$kunci" :label="$label" :value="$nilai[$kunci]" required :hint="$bantuan"
                                :class="$kunci === 'nama_aplikasi' ? 'sm:col-span-2' : ''" />
                @endforeach
            </div>
