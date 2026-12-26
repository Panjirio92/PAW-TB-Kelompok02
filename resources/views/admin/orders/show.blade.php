@extends('layouts.admin')
@section('title', 'Detail pesanan')

@push('styles')
<link rel="stylesheet" href="{{ asset('vendor/leaflet/leaflet.css') }}">
@endpush

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <a href="{{ route('admin.orders.index') }}" class="small">Kembali ke daftar pesanan</a>
    <div class="d-flex flex-wrap gap-2 order-actions">
        <a href="{{ route('admin.orders.receipt', ['order' => $order, 'print' => 1]) }}" target="_blank" rel="noopener" class="btn btn-light btn-sm">Cetak struk 80 mm</a>
        <a href="{{ route('admin.orders.receipt', ['order' => $order, 'w' => 58, 'print' => 1]) }}" target="_blank" rel="noopener" class="btn btn-light btn-sm">58 mm</a>
        @if ($waLink)
            <a href="{{ $waLink }}" target="_blank" rel="noopener" class="btn btn-outline-success btn-sm"><i class="bi bi-whatsapp" aria-hidden="true"></i> Kirim nota ke WA</a>
        @else
            <span class="btn btn-light btn-sm disabled" title="Pemesan tidak punya nomor WA">Kirim nota ke WA</span>
        @endif
    </div>
</div>

@if ($order->isEditable())
    <p class="small text-muted">Barang habis atau jumlah dari pelanggan tidak sesuai? Ubah lewat tombol <strong>Ubah</strong> di setiap baris. Total dihitung ulang dan tercatat di riwayat.</p>
@endif

<div class="row g-4">
    <div class="col-lg-8">
        <div class="card mb-4">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
                    <div>
                        <div class="h4 mb-0 font-monospace">{{ $order->invoice_number }}</div>
                        <small class="text-muted">Masuk {{ $order->created_at->translatedFormat('l, j F Y, H.i') }}</small>
                    </div>
                    <div class="text-end">
                        @include('partials.status-badge', ['status' => $order->status])
                        <div class="small text-muted mt-1">{{ $order->delivery_method === 'delivery' ? 'Diantar kurir' : 'Diambil di toko' }}</div>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table">
                        <thead><tr><th>Item</th><th>Jenis</th><th class="text-center">Lembar/Jml</th><th class="text-end">Harga</th><th class="text-end">Subtotal</th><th>Dokumen</th></tr></thead>
                        <tbody>
                        @foreach ($order->items as $item)
                            <tr>
                                <td>
                                    <div class="fw-semibold">{{ $item->item_name }}</div>
                                    @if ($item->print_summary)
                                        <div class="print-instruction">{{ $item->print_summary }}</div>
                                    @endif

                                    {{-- Ubah isi pesanan: hanya saat Menunggu / Diproses --}}
                                    @if ($order->isEditable())
                                        <details class="item-edit mt-2" @if($errors->any() && old('item_id') == $item->id) open @endif>
                                            <summary>Ubah</summary>
                                            @if ($item->product_id)
                                                <form method="POST" action="{{ route('admin.orders.items.update', $item) }}" class="d-flex flex-wrap align-items-end gap-2 mt-2">
                                                    @csrf @method('PATCH')
                                                    <input type="hidden" name="item_id" value="{{ $item->id }}">
                                                    <div>
                                                        <label class="form-label small mb-1" for="qty-{{ $item->id }}">Jumlah tersedia</label>
                                                        <input type="number" name="quantity" id="qty-{{ $item->id }}" min="1" value="{{ old('item_id') == $item->id ? old('quantity') : $item->quantity }}" class="form-control form-control-sm" style="width:90px">
                                                    </div>
                                                    <button class="btn btn-sm btn-light">Simpan jumlah</button>
                                                </form>
                                            @elseif ($item->isCorrectable())
                                                @php($isFinishing = $item->printService->service_type === 'finishing')
                                                <form method="POST" action="{{ route('admin.orders.items.update', $item) }}" class="d-flex flex-wrap align-items-end gap-2 mt-2">
                                                    @csrf @method('PATCH')
                                                    <input type="hidden" name="item_id" value="{{ $item->id }}">
                                                    @unless ($isFinishing)
                                                        <div>
                                                            <label class="form-label small mb-1" for="pages-{{ $item->id }}">{{ $item->printService->service_type === 'scan' ? 'Lembar sebenarnya' : 'Halaman sebenarnya' }}</label>
                                                            <input type="number" name="pages" id="pages-{{ $item->id }}" min="1" value="{{ $item->page_count }}" class="form-control form-control-sm" style="width:90px">
                                                        </div>
                                                    @endunless
                                                    <div>
                                                        <label class="form-label small mb-1" for="copies-{{ $item->id }}">{{ $isFinishing ? 'Jumlah unit' : 'Rangkap' }}</label>
                                                        <input type="number" name="copies" id="copies-{{ $item->id }}" min="1" value="{{ $item->copies }}" class="form-control form-control-sm" style="width:80px" @if($item->printService->service_type === 'scan') readonly @endif>
                                                    </div>
                                                    <button class="btn btn-sm btn-light">Koreksi jumlah</button>
                                                </form>
                                            @else
                                                <p class="small text-muted mt-2 mb-1">Jumlah halaman file ini sudah dihitung sistem, tidak perlu dikoreksi.</p>
                                            @endif
                                            @error('quantity') @if(old('item_id') == $item->id)<div class="text-danger small mt-1">{{ $message }}</div>@endif @enderror
                                            @error('pages') @if(old('item_id') == $item->id)<div class="text-danger small mt-1">{{ $message }}</div>@endif @enderror
                                            @if ($order->items->count() > 1)
                                                <form method="POST" action="{{ route('admin.orders.items.remove', $item) }}" class="mt-2" onsubmit="return confirm('Hapus item ini dari pesanan? Stok barang dikembalikan.')">
                                                    @csrf @method('DELETE')
                                                    <button class="btn btn-link btn-sm p-0 text-danger text-start">Hapus dari pesanan (tidak tersedia)</button>
                                                </form>
                                            @else
                                                <p class="small text-muted mt-2 mb-0">Ini satu-satunya item. Jika tidak tersedia, gunakan <strong>Batalkan pesanan</strong>.</p>
                                            @endif
                                        </details>
                                    @endif
                                </td>
                                <td><span class="chip">{{ $item->print_service_id ? 'Jasa' : 'ATK' }}</span></td>
                                <td class="text-center">{{ $item->quantity }}</td>
                                <td class="text-end text-nowrap">{{ rupiah($item->unit_price) }}</td>
                                <td class="text-end text-nowrap">{{ rupiah($item->subtotal) }}</td>
                                <td>
                                    @if ($item->document_file)
                                        <a href="{{ route('admin.orders.document', $item) }}" class="btn btn-sm btn-outline-primary text-nowrap">Unduh file</a>
                                    @elseif ($item->printService?->service_type === 'scan')
                                        {{-- Unggah hasil scan untuk pelanggan --}}
                                        <form method="POST" action="{{ route('admin.orders.result', $item) }}" enctype="multipart/form-data" style="min-width:190px">
                                            @csrf
                                            @if ($item->result_file)
                                                <a href="{{ route('scan.download', $item) }}" class="small text-success d-block mb-1">Hasil sudah diunggah, cek file</a>
                                            @endif
                                            <div class="input-group input-group-sm">
                                                <input type="file" name="result_file" accept=".pdf,.jpg,.png,.zip" class="form-control" aria-label="File hasil scan">
                                                <button class="btn btn-success">Unggah</button>
                                            </div>
                                            @if (session('scan_mismatch.item') === $item->id)
                                                <label class="form-check small mt-2">
                                                    <input type="checkbox" name="adjust_quantity" value="1" class="form-check-input">
                                                    Sesuaikan tagihan menjadi {{ session('scan_mismatch.pages') }} lembar
                                                </label>
                                            @endif
                                        </form>
                                    @else
                                        <span class="text-muted small">-</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                        <tfoot>
                            <tr><td colspan="4" class="text-end text-muted">Ongkir</td><td class="text-end">{{ rupiah($order->shipping_cost) }}</td><td></td></tr>
                            <tr><td colspan="4" class="text-end fw-bold">Total</td><td class="text-end fw-bold price text-nowrap">{{ rupiah($order->total_amount) }}</td><td></td></tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        {{-- Ubah status: hanya tombol ke langkah berikutnya --}}
        <div class="card mb-4">
            <div class="card-header">Status pesanan</div>
            <div class="card-body">
                @php($steps = $order->statusSteps())
                @php($currentIndex = array_search($order->status, $steps))
                <ol class="list-unstyled mb-3">
                    @foreach ($steps as $i => $step)
                        <li class="mb-1 {{ $i <= $currentIndex ? 'fw-semibold' : 'text-muted' }}">
                            {{ $i < $currentIndex || $order->status === 'selesai' ? '✓' : ($i === $currentIndex ? '●' : '○') }}
                            {{ \App\Models\Order::STATUSES[$step] }}
                        </li>
                    @endforeach
                </ol>

                @if ($order->status === 'dibatalkan')
                    <div class="alert alert-danger small mb-0">
                        Dibatalkan {{ $order->cancelled_at?->translatedFormat('j M Y, H.i') }}.<br>Alasan: {{ $order->cancel_reason }}
                    </div>
                @elseif ($next = $order->nextStatus())
                    @php($blockedReason = match (true) {
                        $next === 'diproses' && $order->isWaitingForPrepayment() => 'Tunggu pembayaran lunas dulu (wajib bayar di muka). Cek panel Pembayaran.',
                        $next === 'selesai' && $order->balance > 0 => 'Masih kurang ' . rupiah($order->balance) . '. Catat pembayarannya di panel Pembayaran.',
                        default => null,
                    })
                    <form method="POST" action="{{ route('admin.orders.status', $order) }}">
                        @csrf @method('PATCH')
                        <input type="hidden" name="status" value="{{ $next }}">
                        @if ($next === 'diproses' && ! $blockedReason)
                            <label class="form-label small" for="estimated_ready_at">Perkiraan jadi (dilihat pelanggan)</label>
                            <input type="datetime-local" name="estimated_ready_at" id="estimated_ready_at"
                                   value="{{ old('estimated_ready_at', \App\Support\StoreHours::suggestReady(now())->format('Y-m-d\TH:i')) }}"
                                   class="form-control form-control-sm mb-2 @error('estimated_ready_at') is-invalid @enderror">
                            @error('estimated_ready_at') <div class="invalid-feedback mb-2">{{ $message }}</div> @enderror
                        @endif
                        @if ($next === 'sedang_diantar')
                            <label class="form-label small" for="courier_info">Info kurir <span class="text-muted fw-normal">(opsional)</span></label>
                            <input type="text" name="courier_info" id="courier_info" value="{{ old('courier_info', $order->courier_info) }}" class="form-control form-control-sm mb-2" placeholder="Kurir toko: Andi / GoSend: link pelacakan">
                        @endif
                        @php($storeClosed = ! \App\Support\StoreHours::isOpenAt(now()))
                        @if ($storeClosed && ! $blockedReason)
                            <div class="form-check small mb-2">
                                <input class="form-check-input" type="checkbox" name="after_hours" value="1" id="after_hours" data-unlocks="status-submit">
                                <label class="form-check-label" for="after_hours">Toko sedang tutup. Saya sedang bekerja di luar jam buka.</label>
                            </div>
                        @endif
                        {{-- Tombol menyebut hasilnya (Norman: signifier), hanya langkah berikutnya yang tersedia (constraint) --}}
                        <button class="btn btn-primary w-100" id="status-submit" @disabled($blockedReason || $storeClosed)>Tandai "{{ \App\Models\Order::STATUSES[$next] }}"</button>
                        @if ($blockedReason)<div class="small text-danger mt-2">{{ $blockedReason }}</div>@endif
                    </form>
                @else
                    <div class="alert alert-success mb-0 small">Pesanan selesai dan lunas {{ $order->completed_at?->translatedFormat('j M Y, H.i') }}.</div>
                @endif
                @error('status') <div class="text-danger small mt-2">{{ $message }}</div> @enderror

                @if ($order->isOpen())
                    <details class="mt-3" @if($errors->hasAny(['cancel_reason', 'refund_method'])) open @endif>
                        <summary class="text-danger small">Batalkan pesanan</summary>
                        <form method="POST" action="{{ route('admin.orders.cancel', $order) }}" class="mt-2" novalidate>
                            @csrf @method('PATCH')
                            @if ($order->paid_amount > 0)
                                <div class="alert alert-warning small py-2 mb-2">
                                    Pemesan <strong>sudah membayar {{ rupiah($order->paid_amount) }}</strong>. Setelah dibatalkan, uang ini dicatat sebagai pengembalian dan harus dikembalikan ke pemesan.
                                </div>
                                <label class="form-label small" for="refund_method">Cara mengembalikan uang</label>
                                @php($lastMethod = $order->payments->where('status', 'diterima')->where('amount', '>', 0)->sortByDesc('id')->first()?->method)
                                <select name="refund_method" id="refund_method" class="form-select form-select-sm mb-2 @error('refund_method') is-invalid @enderror">
                                    <option value="tunai" @selected(old('refund_method', $lastMethod === 'tunai' ? 'tunai' : 'transfer') === 'tunai')>Tunai (diambil di toko / dibawa kurir)</option>
                                    <option value="transfer" @selected(old('refund_method', $lastMethod === 'tunai' ? 'tunai' : 'transfer') === 'transfer')>Transfer balik ke rekening/e-wallet pemesan</option>
                                </select>
                                @error('refund_method') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            @elseif ($order->hasPendingPayment())
                                <div class="alert alert-info small py-2 mb-2">Ada bukti bayar yang belum dicek. Bukti itu akan ditolak otomatis; jika uangnya ternyata sudah masuk, terima dulu buktinya lalu batalkan agar tercatat dikembalikan.</div>
                            @endif
                            <label class="form-label small" for="cancel_reason">Alasan (dilihat pelanggan)</label>
                            <textarea name="cancel_reason" id="cancel_reason" rows="2" class="form-control form-control-sm @error('cancel_reason') is-invalid @enderror" placeholder="Mis. file tidak bisa dibuka, pelanggan minta batal">{{ old('cancel_reason') }}</textarea>
                            @error('cancel_reason') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            <button class="btn btn-outline-danger btn-sm w-100 mt-2">{{ $order->paid_amount > 0 ? 'Batalkan & kembalikan ' . rupiah($order->paid_amount) : 'Batalkan dan kembalikan stok' }}</button>
                        </form>
                    </details>
                @endif

                @if ($waLink)
                    <a href="{{ $waLink }}" target="_blank" rel="noopener" class="btn btn-outline-success w-100 mt-2">Kirim nota &amp; status ke WhatsApp</a>
                    <div class="small text-muted mt-1 text-center">ke {{ $order->contact_phone }}</div>
                @endif
            </div>
        </div>

        @include('admin.orders._payments', ['order' => $order])

        <div class="card">
            <div class="card-header">Pemesan &amp; pengiriman</div>
            <div class="card-body small">
                <p class="mb-1"><strong>{{ $order->contact_name }}</strong>@if($order->isGuest()) <span class="chip">tamu, tanpa akun</span>@endif</p>
                @if ($order->customer)<p class="mb-1">{{ $order->customer->email }}</p>@endif
                @if ($order->contact_phone)<p class="mb-3">WA {{ $order->contact_phone }}</p>@else<div class="mb-3"></div>@endif
                @if ($order->delivery_method === 'delivery')
                    <p class="mb-1 fw-semibold">Lokasi antar @if($order->delivery_distance_km)<span class="fw-normal text-muted">({{ $order->delivery_distance_km }} km dari toko)</span>@endif</p>
                    @if ($order->delivery_lat)
                        <div id="orderMap" class="rounded border mb-2" style="height:180px"></div>
                        <a href="{{ $order->maps_url }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary mb-2">Rute di Google Maps</a>
                    @endif
                    @if ($order->delivery_address)<p class="mb-1">{{ $order->delivery_address }}</p>@endif
                    @if ($order->delivery_landmark)<p class="mb-1"><strong>Patokan:</strong> {{ $order->delivery_landmark }}</p>@endif
                    @if ($order->courier_info)<p class="mb-3"><strong>Kurir:</strong> {{ $order->courier_info }}</p>@else<div class="mb-3"></div>@endif
                @endif
                <p class="mb-1 fw-semibold">Catatan</p>
                <p class="mb-3">{{ $order->notes ?: '-' }}</p>
                @if ($order->estimated_ready_at)<p class="mb-1"><strong>Perkiraan jadi:</strong> {{ $order->estimated_ready_at->translatedFormat('l j M, H.i') }}</p>@endif
                <p class="mb-0 text-muted">Ditangani oleh: {{ $order->staff->name ?? 'belum ada' }}</p>
            </div>
        </div>

        @if ($order->logs->isNotEmpty())
            <div class="card mt-4">
                <div class="card-header">Riwayat perubahan</div>
                <ul class="list-unstyled mb-0 small log-list">
                    @foreach ($order->logs as $log)
                        <li>
                            <span class="text-muted">{{ $log->created_at->translatedFormat('j M, H.i') }}{{ $log->user ? ', ' . $log->user->name : '' }}</span>
                            <div>{{ $log->message }}</div>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
</div>
@endsection

@if ($order->delivery_lat)
    @push('scripts')
    <script src="{{ asset('vendor/leaflet/leaflet.js') }}"></script>
    <script>
        if (typeof L !== 'undefined') {
            const point = [{{ $order->delivery_lat }}, {{ $order->delivery_lng }}];
            const map = L.map('orderMap', { scrollWheelZoom: false }).setView(point, 16);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap' }).addTo(map);
            L.marker(point).addTo(map);
        }
    </script>
    @endpush
@endif
