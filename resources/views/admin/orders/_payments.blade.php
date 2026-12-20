{{-- Panel pembayaran untuk staf/pemilik --}}
<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Pembayaran</span>
        <span class="badge-status pay-{{ $order->payment_status }}">{{ $order->payment_label }}</span>
    </div>
    <div class="card-body small">
        <div class="d-flex justify-content-between"><span>Total pesanan</span><span class="num">{{ rupiah($order->total_amount) }}</span></div>
        <div class="d-flex justify-content-between"><span>Sudah dibayar</span><span class="num">{{ rupiah($order->paid_amount) }}</span></div>
        @if ($order->status !== 'dibatalkan')
            <div class="d-flex justify-content-between fw-semibold mt-1">
                <span>{{ $order->balance < 0 ? 'Kelebihan bayar (kembalikan)' : 'Sisa tagihan' }}</span>
                <span class="num {{ $order->balance != 0 ? 'stabilo' : '' }}">{{ rupiah(abs($order->balance)) }}</span>
            </div>
        @endif
        @if ($order->requires_prepayment)
            <p class="text-muted mt-2 mb-0">Wajib bayar di muka (jasa cetak mulai {{ rupiah(config('yucopy.payment.prepay_min_service')) }}).</p>
        @endif
    </div>

    @if ($order->payments->isNotEmpty())
        <ul class="list-unstyled mb-0 small log-list border-top">
            @foreach ($order->payments as $payment)
                <li>
                    <div class="d-flex justify-content-between gap-2">
                        <span>{{ $payment->method_label }}@if($payment->isRefund()) <span class="chip">pengembalian</span>@endif @if($payment->status === 'dibatalkan') <span class="chip">dibatalkan</span>@endif</span>
                        <span class="num {{ $payment->isRefund() ? 'text-danger' : '' }} {{ in_array($payment->status, ['dibatalkan', 'ditolak']) ? 'text-muted text-decoration-line-through' : '' }}">{{ rupiah($payment->amount) }}</span>
                    </div>
                    <div class="text-muted">
                        @if ($payment->status === 'menunggu') Menunggu dicek, dikirim {{ $payment->created_at->translatedFormat('j M, H.i') }}
                        @elseif ($payment->status === 'diterima') {{ $payment->isRefund() ? 'Dikembalikan' : 'Diterima' }} {{ $payment->verified_at?->translatedFormat('j M, H.i') }}{{ $payment->verifier ? ' oleh ' . $payment->verifier->name : '' }}
                        @elseif ($payment->status === 'dibatalkan')
                            Diterima {{ $payment->verified_at?->translatedFormat('j M, H.i') }}{{ $payment->verifier ? ' oleh ' . $payment->verifier->name : '' }},
                            dibatalkan {{ $payment->voided_at?->translatedFormat('j M, H.i') }}{{ $payment->voider ? ' oleh ' . $payment->voider->name : '' }}: {{ $payment->void_reason }}
                        @else Ditolak: {{ $payment->note }}
                        @endif
                    </div>
                    @if ($payment->reference)
                        <div class="pay-ref mt-1">
                            <span class="text-muted">No. ref</span>
                            <code class="pay-ref-code">{{ $payment->reference }}</code>
                            <button type="button" class="btn btn-link btn-sm p-0" data-copy="{{ $payment->reference }}">Salin</button>
                        </div>
                    @endif
                    @if ($payment->proof_file)
                        <a href="{{ route('admin.payments.proof', $payment) }}" target="_blank" rel="noopener">Lihat bukti bayar</a>
                    @endif

                    @if ($payment->status === 'diterima' && ! $payment->isRefund() && $order->isOpen())
                        @php($voidBlocked = $payment->voidBlockedReason(auth()->user()))
                        @if (! $voidBlocked)
                            <details class="mt-2" @if($errors->has('void_reason') && old('void_payment') == $payment->id) open @endif>
                                <summary class="btn btn-light btn-sm">Batalkan pembayaran</summary>
                                <form method="POST" action="{{ route('admin.payments.void', $payment) }}" class="mt-2" novalidate>
                                    @csrf @method('PATCH')
                                    <input type="hidden" name="void_payment" value="{{ $payment->id }}">
                                    <p class="mb-1">Uang {{ rupiah($payment->amount) }} tidak lagi dihitung sebagai pembayaran. Pakai jika salah menekan Terima, salah nominal/metode, atau uang ternyata tidak masuk.</p>
                                    <input type="text" name="void_reason" value="{{ old('void_payment') == $payment->id ? old('void_reason') : '' }}" class="form-control form-control-sm mb-1 @if($errors->has('void_reason') && old('void_payment') == $payment->id) is-invalid @endif" placeholder="Mis. salah catat, seharusnya QRIS" aria-label="Alasan membatalkan pembayaran">
                                    @if (old('void_payment') == $payment->id) @error('void_reason') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                                    <button class="btn btn-outline-danger btn-sm">Batalkan pembayaran {{ rupiah($payment->amount) }}</button>
                                </form>
                            </details>
                        @else
                            <div class="text-muted fst-italic mt-1">{{ $voidBlocked }}</div>
                        @endif
                    @endif

                    @if ($payment->status === 'menunggu')
                        <div class="verify-box mt-2">
                            <div class="fw-semibold mb-1">Sebelum menerima, cek uangnya benar-benar masuk</div>
                            <ol class="mb-2 ps-3">
                                <li>Buka aplikasi merchant QRIS atau mutasi rekening toko.</li>
                                @if ($payment->reference)
                                    <li>Cari no. ref <code>{{ $payment->reference }}</code>@if($payment->method === 'transfer') atau berita <code>{{ $order->invoice_number }}</code>@endif.</li>
                                @else
                                    <li>Pemesan tidak mengisi no. ref. Cocokkan @if($payment->method === 'transfer') berita <code>{{ $order->invoice_number }}</code>, @endif nominal dan waktu sekitar {{ $payment->created_at->translatedFormat('j M, H.i') }}.</li>
                                @endif
                                <li>Pastikan nominalnya <strong>{{ rupiah($payment->amount) }}</strong>.</li>
                            </ol>
                            <form method="POST" action="{{ route('admin.payments.accept', $payment) }}" data-require-check>
                                @csrf @method('PATCH')
                                <div class="form-check mb-2">
                                    <input class="form-check-input" type="checkbox" name="confirm_received" value="1" id="confirm-{{ $payment->id }}">
                                    <label class="form-check-label" for="confirm-{{ $payment->id }}">Uang {{ rupiah($payment->amount) }} sudah saya lihat masuk</label>
                                </div>
                                <div class="d-flex flex-wrap gap-2">
                                    <button class="btn btn-success btn-sm" disabled>Terima {{ rupiah($payment->amount) }}</button>
                                </div>
                            </form>
                        </div>
                        <div class="d-flex flex-wrap gap-2 mt-2">
                            <details>
                                <summary class="btn btn-light btn-sm">Tolak</summary>
                                <form method="POST" action="{{ route('admin.payments.reject', $payment) }}" class="mt-2">
                                    @csrf @method('PATCH')
                                    <input type="text" name="note" class="form-control form-control-sm mb-1 @error('note') is-invalid @enderror" placeholder="Mis. nominal kurang, bukti buram" aria-label="Alasan menolak">
                                    @error('note') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    <button class="btn btn-outline-danger btn-sm">Tolak bukti bayar</button>
                                </form>
                            </details>
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    {{-- Catat uang yang diterima langsung di toko / oleh kurir --}}
    @if ($order->isOpen() && $order->balance > 0 && $order->payments->where('status', 'menunggu')->isEmpty())
        <div class="card-body border-top">
            <form method="POST" action="{{ route('admin.payments.store', $order) }}" novalidate>
                @csrf
                <div class="fw-semibold small mb-2">Catat pembayaran di toko / ke kurir</div>
                <div class="d-flex gap-2">
                    <select name="method" class="form-select form-select-sm" aria-label="Cara bayar" style="max-width:130px" data-noncash-toggle>
                        <option value="tunai" @selected(old('method', 'tunai') === 'tunai')>Tunai</option>
                        <option value="qris" @selected(old('method') === 'qris')>QRIS</option>
                        <option value="transfer" @selected(old('method') === 'transfer')>Transfer</option>
                    </select>
                    <input type="number" name="amount" value="{{ old('amount', (int) $order->balance) }}" min="1" max="{{ (int) $order->balance }}" class="form-control form-control-sm @error('amount') is-invalid @enderror" aria-label="Jumlah uang">
                    <button class="btn btn-primary btn-sm text-nowrap">Catat</button>
                </div>
                @error('amount') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                <div class="noncash-fields mt-2" @if(old('method', 'tunai') === 'tunai') hidden @endif>
                    <input type="text" name="reference" value="{{ old('reference') }}" maxlength="64" autocomplete="off" class="form-control form-control-sm font-monospace mb-1 @error('reference') is-invalid @enderror" placeholder="No. referensi (dianjurkan)" aria-label="Nomor referensi transaksi">
                    @error('reference') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    <div class="form-check">
                        <input class="form-check-input @error('confirm_received') is-invalid @enderror" type="checkbox" name="confirm_received" value="1" id="confirm-record">
                        <label class="form-check-label small" for="confirm-record">Uangnya sudah saya lihat masuk di aplikasi merchant / mutasi rekening</label>
                        @error('confirm_received') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </div>
            </form>
        </div>
    @endif
</div>

<script>
    // Tombol Terima aktif hanya setelah staf mencentang "uang sudah masuk".
    document.querySelectorAll('form[data-require-check]').forEach(function (form) {
        var box = form.querySelector('input[type=checkbox]'), btn = form.querySelector('button');
        box.addEventListener('change', function () { btn.disabled = !box.checked; });
    });
    // Isian no. referensi & konfirmasi hanya untuk QRIS/transfer.
    document.querySelectorAll('select[data-noncash-toggle]').forEach(function (sel) {
        var fields = sel.form.querySelector('.noncash-fields');
        sel.addEventListener('change', function () { fields.hidden = sel.value === 'tunai'; });
    });
    // Salin nomor referensi untuk ditempel di aplikasi merchant.
    document.querySelectorAll('[data-copy]').forEach(function (b) {
        b.addEventListener('click', function () {
            navigator.clipboard && navigator.clipboard.writeText(b.dataset.copy).then(function () {
                b.textContent = 'Tersalin'; setTimeout(function () { b.textContent = 'Salin'; }, 1500);
            });
        });
    });
</script>
