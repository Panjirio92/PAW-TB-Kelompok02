<div class="mb-3">
    <label class="form-label" for="service_name">Nama layanan</label>
    <input type="text" name="service_name" id="service_name" value="{{ old('service_name', $service->service_name ?? '') }}" class="form-control @error('service_name') is-invalid @enderror" placeholder="Print Hitam Putih">
    @error('service_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
</div>
<div class="row g-3 mb-3">
    <div class="col-md-6">
        <label class="form-label" for="service_type">Jenis layanan</label>
        <select name="service_type" id="service_type" class="form-select @error('service_type') is-invalid @enderror">
            @foreach (\App\Models\PrintService::TYPES as $value => $label)
                <option value="{{ $value }}" @selected(old('service_type', $service->service_type ?? 'print') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        @error('service_type') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6">
        <label class="form-label" for="paper_size">Ukuran kertas</label>
        <input type="text" name="paper_size" id="paper_size" list="sizeList" value="{{ old('paper_size', $service->paper_size ?? 'A4') }}" class="form-control @error('paper_size') is-invalid @enderror">
        <datalist id="sizeList"><option value="A4"><option value="F4"><option value="A4/F4"><option value="A3"><option value="4R"></datalist>
        @error('paper_size') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6">
        <label class="form-label" for="price_per_unit">Harga per lembar/unit (Rp)</label>
        <input type="number" name="price_per_unit" id="price_per_unit" min="0" step="50" value="{{ old('price_per_unit', isset($service) ? (int) $service->price_per_unit : '') }}" class="form-control @error('price_per_unit') is-invalid @enderror">
        @error('price_per_unit') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6" id="duplexBox">
        <label class="form-label" for="duplex_price_per_unit">Harga per lembar bolak-balik (Rp)</label>
        <input type="number" name="duplex_price_per_unit" id="duplex_price_per_unit" min="0" step="50" value="{{ old('duplex_price_per_unit', isset($service) && $service->duplex_price_per_unit !== null ? (int) $service->duplex_price_per_unit : '') }}" class="form-control @error('duplex_price_per_unit') is-invalid @enderror" placeholder="Kosongkan jika tidak ada bolak-balik">
        @error('duplex_price_per_unit') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
</div>

{{-- Harga grosir: maksimal 3 tingkat --}}
<div class="mb-3">
    <label class="form-label mb-1">Harga grosir <span class="text-muted fw-normal small">(opsional — berlaku jika jumlah lembar/unit ≥ minimal)</span></label>
    @error('tiers') <div class="text-danger small">{{ $message }}</div> @enderror
    @php($tiers = old('tiers', isset($service) ? $service->priceTiers->map(fn ($t) => ['min_qty' => $t->min_qty, 'price_per_unit' => (int) $t->price_per_unit, 'duplex_price_per_unit' => $t->duplex_price_per_unit !== null ? (int) $t->duplex_price_per_unit : ''])->all() : []))
    <div class="row g-2 mb-1 small text-muted">
        <div class="col-4">Minimal jumlah</div>
        <div class="col-4">Harga/lembar</div>
        <div class="col-4 tier-duplex">Bolak-balik</div>
    </div>
    @for ($i = 0; $i < 3; $i++)
        <div class="row g-2 mb-2">
            <div class="col-4">
                <input type="number" name="tiers[{{ $i }}][min_qty]" min="2" value="{{ $tiers[$i]['min_qty'] ?? '' }}" class="form-control form-control-sm @error("tiers.$i.min_qty") is-invalid @enderror" placeholder="100">
                @error("tiers.$i.min_qty") <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-4">
                <input type="number" name="tiers[{{ $i }}][price_per_unit]" min="0" step="50" value="{{ $tiers[$i]['price_per_unit'] ?? '' }}" class="form-control form-control-sm @error("tiers.$i.price_per_unit") is-invalid @enderror" placeholder="Rp">
                @error("tiers.$i.price_per_unit") <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-4 tier-duplex">
                <input type="number" name="tiers[{{ $i }}][duplex_price_per_unit]" min="0" step="50" value="{{ $tiers[$i]['duplex_price_per_unit'] ?? '' }}" class="form-control form-control-sm" placeholder="Rp">
            </div>
        </div>
    @endfor
</div>

<div class="d-flex gap-2">
    <button class="btn btn-primary"><i class="bi bi-save"></i> Simpan</button>
    <a href="{{ route('admin.services.index') }}" class="btn btn-light">Batal</a>
</div>

@push('scripts')
<script>
    // Kolom bolak-balik hanya untuk print & fotokopi
    const typeSelect = document.getElementById('service_type');
    function toggleDuplex() {
        const show = ['print', 'fotokopi'].includes(typeSelect.value);
        document.getElementById('duplexBox').classList.toggle('d-none', !show);
        document.querySelectorAll('.tier-duplex').forEach(el => el.classList.toggle('invisible', !show));
    }
    typeSelect.addEventListener('change', toggleDuplex);
    toggleDuplex();
</script>
@endpush
