            <div class="grid gap-3 sm:grid-cols-2">
                @foreach ($definisi['institusi'] as $kunci => [$label, , , $bantuan])
                    <x-ui.field :name="$kunci" :label="$label" :value="$nilai[$kunci]" :required="! str_starts_with($kunci, 'pejabat_') && ! in_array($kunci, ['alamat_institusi', 'kontak_institusi'], true)" :hint="$bantuan" />
                @endforeach
            </div>
