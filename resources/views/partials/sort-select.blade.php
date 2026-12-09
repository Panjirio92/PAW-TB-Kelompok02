{{-- Dropdown urutan. Pemakaian: @include('partials.sort-select', ['options' => ['' => 'Terbaru', 'price_asc' => 'Harga termurah']]) --}}
<select name="sort" id="sort" class="form-select" onchange="this.form.submit()">
    @foreach ($options as $value => $label)
        <option value="{{ $value }}" @selected(request('sort', '') === $value)>{{ $label }}</option>
    @endforeach
</select>
