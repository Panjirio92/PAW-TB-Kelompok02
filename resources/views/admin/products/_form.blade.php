<div class="row g-3">
    <div class="col-md-4">
        <label class="form-label" for="code">Kode produk</label>
        <input type="text" name="code" id="code" value="{{ old('code', $product->code ?? '') }}" class="form-control @error('code') is-invalid @enderror" placeholder="ATK-006">
        @error('code') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-8">
        <label class="form-label" for="name">Nama produk</label>
        <input type="text" name="name" id="name" value="{{ old('name', $product->name ?? '') }}" class="form-control @error('name') is-invalid @enderror">
        @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6">
        <label class="form-label" for="category_id">Kategori</label>
        <select name="category_id" id="category_id" class="form-select @error('category_id') is-invalid @enderror">
            <option value="">— Pilih kategori —</option>
            @foreach ($categories as $category)
                <option value="{{ $category->id }}" @selected(old('category_id', $product->category_id ?? '') == $category->id)>{{ $category->name }}</option>
            @endforeach
        </select>
        @error('category_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6">
        <label class="form-label" for="price">Harga (Rp)</label>
        <input type="number" name="price" id="price" min="0" step="100" value="{{ old('price', isset($product) ? (int) $product->price : '') }}" class="form-control @error('price') is-invalid @enderror">
        @error('price') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6">
        <label class="form-label" for="stock">Stok</label>
        <input type="number" name="stock" id="stock" min="0" value="{{ old('stock', $product->stock ?? 0) }}" class="form-control @error('stock') is-invalid @enderror">
        @error('stock') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6">
        <label class="form-label" for="unit">Satuan</label>
        <input type="text" name="unit" id="unit" list="unitList" value="{{ old('unit', $product->unit ?? 'pcs') }}" class="form-control @error('unit') is-invalid @enderror">
        <datalist id="unitList"><option value="pcs"><option value="rim"><option value="box"><option value="pak"><option value="lusin"></datalist>
        @error('unit') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-12">
        <label class="form-label" for="image">Gambar produk <span class="text-muted fw-normal small">(opsional, JPG, PNG, atau WEBP, maksimal 2 MB)</span></label>
        <div class="d-flex align-items-center gap-3">
            <img id="imagePreview" src="{{ isset($product) && $product->image_url ? $product->image_url : '' }}" alt="" class="admin-thumb {{ isset($product) && $product->image_url ? '' : 'd-none' }}" style="width:72px;height:72px">
            <input type="file" name="image" id="image" accept=".jpg,.jpeg,.png,.webp" class="form-control @error('image') is-invalid @enderror">
        </div>
        @error('image') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
        @if (isset($product) && $product->image)
            <label class="form-check mt-2 small"><input type="checkbox" name="remove_image" value="1" class="form-check-input"> Hapus gambar saat ini</label>
        @endif
    </div>
</div>
<div class="d-flex gap-2 mt-4">
    <button class="btn btn-primary"><i class="bi bi-save"></i> Simpan</button>
    <a href="{{ route('admin.products.index') }}" class="btn btn-light">Batal</a>
</div>

@push('scripts')
<script>
    // Pratinjau gambar sebelum diunggah
    document.getElementById('image').addEventListener('change', e => {
        const file = e.target.files[0], img = document.getElementById('imagePreview');
        if (!file) return;
        img.src = URL.createObjectURL(file);
        img.classList.remove('d-none');
    });
</script>
@endpush
