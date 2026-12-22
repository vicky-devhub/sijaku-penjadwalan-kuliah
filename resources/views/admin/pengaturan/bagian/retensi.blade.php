            <div class="grid gap-3 sm:grid-cols-3">
                @foreach ($definisi['retensi'] as $kunci => [$label, , , $bantuan])
                    <x-ui.field :name="$kunci" :label="$label" type="number" :value="$nilai[$kunci]" required :hint="$bantuan" />
                @endforeach
            </div>
