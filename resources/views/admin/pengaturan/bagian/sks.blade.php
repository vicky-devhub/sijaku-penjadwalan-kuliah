<div class="grid gap-3 sm:grid-cols-2">
    @foreach ($definisi['sks'] as $kunci => [$label, , , $bantuan])
        <x-ui.field :name="$kunci" :label="$label" type="number" min="0" max="24" :value="$nilai[$kunci]" required :hint="$bantuan" />
    @endforeach
</div>
