{{-- Panel pembayaran di halaman Cek pesanan (hanya untuk pemesan yang terverifikasi) --}}
@php($payCfg = config('yucopy.payment'))
@once
    @push('styles')
        <style>
            /* Cara bayar: isi tiap pilihan baru tampil setelah dipilih (tanpa JS). Kartu pilihan memakai .method-option yang sama dengan checkout. */
            .pay-choice { border: 0; padding: 0; margin: 0; min-width: 0; }
            .pay-choice .pay-now-form, .pay-choice .pay-later-info { display: none; }
            .pay-choice:has(#pay-now:checked) .pay-now-form,
            .pay-choice:has(#pay-later:checked) .pay-later-info { display: block; }
            .pay-choice .later-note { padding: .85rem 1rem; background: var(--cyan-tint); border-radius: var(--radius-control); }
            @supports not selector(:has(a)) { .pay-choice .pay-now-form, .pay-choice .pay-later-info { display: block; } }
        </style>
    @endpush
@endonce
<div class="card mb-4" id="pembayaran">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Pembayaran</span>
        <span class="badge-status pay-{{ $order->payment_status }}">{{ $order->payment_label }}</span>
    </div>
    <div class="card-body">
        @if ($order->status === 'dibatalkan')
            @php($refund = $order->payments->where('status', 'diterima')->where('amount', '<', 0)->sortByDesc('id')->first())
            <p class="mb-0">Pesanan dibatalkan.@if($refund) Uang {{ rupiah(abs($refund->amount)) }} dikembalikan toko {{ $refund->method === 'tunai' ? 'secara tunai (ambil di toko atau lewat kurir)' : 'lewat transfer ke rekening/e-wallet Anda' }}. Hubungi toko jika belum diterima.@endif</p>
        @elseif ($order->payment_status === 'lunas')
            <p class="mb-0">Sudah lunas {{ rupiah($order->paid_amount) }}. Terima kasih.</p>
        @else
            <div class="d-flex justify-content-between mb-2"><span>Sisa yang harus dibayar</span><strong class="num stabilo">{{ rupiah($order->balance) }}</strong></div>

            @php($isDelivery = $order->delivery_method === 'delivery')
            @if ($order->requires_prepayment)
                <p class="small mb-3">Pesanan ini <strong>wajib dibayar dulu</strong> sebelum dikerjakan, karena nilai jasa cetaknya mulai {{ rupiah($payCfg['prepay_min_service']) }}.</p>
            @endif

            @if ($order->hasPendingPayment())
                <div class="alert alert-info small mb-0">Bukti bayar sudah terkirim dan sedang dicek toko.</div>
            @elseif ($order->canUploadPayment())
                {{-- Dua cara bayar ditampilkan setara; isi tiap cara baru terbuka setelah dipilih --}}
                @php($openNow = $errors->hasAny(['method', 'reference', 'proof']) || old('method'))
                @php($laterTitle = $order->requires_prepayment ? 'Bayar di kasir toko' : ($isDelivery ? 'Bayar saat pesanan tiba' : 'Bayar saat ambil di toko'))
                <fieldset class="pay-choice">
                    <legend class="form-label small fw-semibold mt-2">Mau bayar dengan cara apa?</legend>
                    <div class="row g-2 mb-3">
                        <div class="col-sm-6">
                            <label class="method-option">
                                <input type="radio" name="pay_way" value="now" class="form-check-input me-1" id="pay-now" @checked($openNow)>
                                <strong>Bayar sekarang</strong>
                                <div class="small text-muted mt-1">QRIS atau transfer, lalu kirim bukti bayar di sini.</div>
                            </label>
                        </div>
                        <div class="col-sm-6">
                            <label class="method-option">
                                <input type="radio" name="pay_way" value="later" class="form-check-input me-1" id="pay-later">
                                <strong>{{ $laterTitle }}</strong>
                                <div class="small text-muted mt-1">{{ $isDelivery && ! $order->requires_prepayment ? 'Tunai atau QRIS ke kurir.' : 'Tunai atau QRIS langsung di kasir.' }} Tidak perlu unggah apa pun.</div>
                            </label>
                        </div>
                    </div>

                    <div class="pay-later-info">
                        <div class="later-note small">
                            @if ($order->requires_prepayment)
                                Datang ke <strong>{{ config('yucopy.store.name') }}</strong> ({{ config('yucopy.store.address') }}) dan sebut nomor <strong class="font-monospace">{{ $order->invoice_number }}</strong> di kasir.
                                Pesanan mulai dikerjakan setelah dibayar.
                            @elseif ($isDelivery)
                                Siapkan <strong>{{ rupiah($order->balance) }}</strong> saat kurir datang, tunai atau scan QRIS toko yang dibawa kurir.
                            @else
                                Saat mengambil, sebut nomor <strong class="font-monospace">{{ $order->invoice_number }}</strong> di kasir dan bayar <strong>{{ rupiah($order->balance) }}</strong>.
                                Kami kabari lewat WhatsApp saat pesanan siap diambil.
                            @endif
                        </div>
                    </div>

                    <div class="pay-now-form">
                        <div class="row g-3 align-items-start">
                            <div class="col-sm-5 text-center">
                                <img src="{{ asset($payCfg['qris_image']) }}" alt="Kode QRIS {{ config('yucopy.store.name') }}" class="img-fluid border rounded" style="max-width:180px">
                                <div class="small text-muted mt-1">Pindai dengan e-wallet atau m-banking</div>
                            </div>
                            <div class="col-sm-7">
                                <p class="small mb-2">Atau transfer ke<br><strong>{{ $payCfg['bank_name'] }} {{ $payCfg['bank_account'] }}</strong><br>a.n. {{ $payCfg['bank_holder'] }}<br>Berita transfer: <strong class="font-monospace">{{ $order->invoice_number }}</strong></p>
                                <form method="POST" action="{{ route('payment.upload', $order->invoice_number) }}" enctype="multipart/form-data" novalidate>
                                    @csrf
                                    <label class="form-label small" for="pay-method">Saya membayar lewat</label>
                                    <select name="method" id="pay-method" class="form-select form-select-sm mb-2 @error('method') is-invalid @enderror">
                                        <option value="qris" @selected(old('method') === 'qris')>QRIS</option>
                                        <option value="transfer" @selected(old('method') === 'transfer')>Transfer bank</option>
                                    </select>
                                    <label class="form-label small mb-1" for="reference">Nomor referensi <span class="fw-normal text-muted">(dianjurkan)</span></label>
                                    <input type="text" name="reference" id="reference" value="{{ old('reference') }}" maxlength="64" autocomplete="off" class="form-control form-control-sm font-monospace @error('reference') is-invalid @enderror" placeholder="Contoh: 123456789012" aria-describedby="reference-help">
                                    @error('reference') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    <div class="form-text mb-2" id="reference-help">Salin dari bukti bayar. Biasanya tertulis <em>No. Referensi</em>, <em>Ref ID</em>, <em>RRN</em>, atau <em>ID Transaksi</em>. Mempercepat pengecekan toko.</div>
                                    <label class="form-label small" for="proof">Bukti bayar (foto/screenshot)</label>
                                    <input type="file" name="proof" id="proof" accept=".jpg,.png,.pdf" class="form-control form-control-sm @error('proof') is-invalid @enderror">
                                    @error('proof') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    <button class="btn btn-primary btn-sm w-100 mt-2">Kirim bukti bayar {{ rupiah($order->balance) }}</button>
                                </form>
                            </div>
                        </div>
                    </div>
                </fieldset>
            @endif
        @endif

        @php($lastProblem = $order->payments->whereIn('status', ['ditolak', 'dibatalkan'])->sortByDesc('updated_at')->first())
        @if ($lastProblem && $order->isOpen() && $order->payment_status !== 'lunas' && ! $order->hasPendingPayment())
            <div class="alert alert-danger small mt-3 mb-0">
                @if ($lastProblem->status === 'ditolak')
                    Bukti bayar sebelumnya ditolak: {{ $lastProblem->note }}. Silakan kirim ulang.
                @else
                    Pembayaran {{ $lastProblem->method_label }} {{ rupiah($lastProblem->amount) }} dibatalkan toko: {{ $lastProblem->void_reason }}. Silakan bayar ulang, atau hubungi toko jika uang Anda sudah terpotong.
                @endif
            </div>
        @endif
    </div>
</div>
