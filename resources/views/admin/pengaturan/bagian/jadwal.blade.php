            <div class="mb-4">
                <p class="mb-1 text-sm font-medium text-slate-700">Hari kuliah aktif <span class="text-red-500">*</span></p>
                <div class="flex flex-wrap gap-x-5 gap-y-2">
                    @foreach ($hari as $angka => $nama)
                        <label class="inline-flex items-center gap-2 text-sm text-slate-700">
                            <input type="checkbox" name="hari_aktif[]" value="{{ $angka }}" @checked(in_array($angka, array_map('intval', (array) old('hari_aktif', $nilai['hari_aktif'])), true))
                                   class="rounded border-slate-300 text-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]">
                            {{ $nama }}
                        </label>
                    @endforeach
                </div>
                @error('hari_aktif')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>

            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($definisi['jadwal'] as $kunci => [$label, $tipe, , $bantuan])
                    <x-ui.field :name="$kunci" :label="$label" :type="$tipe === 'jam' ? 'time' : 'number'" :value="$nilai[$kunci]" required :hint="$bantuan" />
                @endforeach
            </div>
