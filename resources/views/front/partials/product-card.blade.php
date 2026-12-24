{{-- Kartu produk. $withForm = tampilkan form tambah keranjang --}}
@php($canBuy = ! auth()->check() || auth()->user()->role === 'pelanggan')
{{-- Jumlah yang sudah ada di keranjang sesi ini: batas tambah = stok dikurangi isi keranjang --}}
@php($inCart = (int) (session('cart', [])['p' . $product->id]['qty'] ?? 0))
@php($canAdd = max(0, $product->stock - $inCart))
<article class="card product-card">
    <div class="product-photo">
        @if ($product->image_url)
            <img src="{{ $product->image_url }}" alt="{{ $product->name }}" loading="lazy">
        @else
            <svg class="placeholder-mark" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="#202326" stroke-width="1.2"><circle cx="12" cy="12" r="6.5"/><path d="M12 1.5v21M1.5 12h21"/></svg>
        @endif
    </div>
    <div class="card-body">
        <span class="small text-muted">{{ $product->category->name }}</span>
        <h3 class="product-name">{{ $product->name }}</h3>
        <div class="mt-auto">
            <div class="price">{{ rupiah($product->price) }} <span class="price-unit">/{{ $product->unit }}</span></div>
            <div class="small {{ $product->stock < \App\Models\Product::LOW_STOCK ? 'stock-low' : 'text-muted' }}">
                {{ $product->stock > 0 ? "Sisa {$product->stock} {$product->unit}" : 'Stok habis' }}
            </div>
            @if ($inCart > 0 && $canBuy)
                <div class="small in-cart"><a href="{{ route('cart.index') }}">{{ $inCart }} {{ $product->unit }} di keranjang</a>@if($canAdd > 0) · bisa tambah {{ $canAdd }} lagi @endif</div>
            @endif

            @if ($withForm ?? true)
                @if ($product->stock <= 0)
                    <button class="btn btn-light btn-sm w-100 mt-2" disabled>Stok habis</button>
                @elseif ($canBuy && $canAdd <= 0)
                    <a href="{{ route('cart.index') }}" class="btn btn-light btn-sm w-100 mt-2">Semua stok sudah di keranjang</a>
                @elseif ($canBuy)
                    <form method="POST" action="{{ route('cart.add-product', $product) }}" class="d-flex gap-2 mt-2">
                        @csrf
                        <label class="visually-hidden" for="qty-{{ $product->id }}">Jumlah {{ $product->name }}</label>
                        <input type="number" id="qty-{{ $product->id }}" name="quantity" value="1" min="1" max="{{ $canAdd }}" class="form-control form-control-sm" style="max-width:64px">
                        <button class="btn btn-primary btn-sm flex-fill">Tambah</button>
                    </form>
                @endif
            @endif
        </div>
    </div>
</article>
