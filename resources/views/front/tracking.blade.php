@extends('layouts.app')
@section('title', 'Cek pesanan')

@section('content')
<div class="row justify-content-center">
    <div class="col-lg-8">
        <h1 class="page-title">Cek pesanan</h1>
        <p class="page-lead">Masukkan nomor invoice dari nota, misalnya <span class="font-monospace">YC-20261129-001</span>.</p>

        <form method="GET" action="{{ route('tracking') }}" class="sheet p-3 mb-4">
            <div class="row g-2 align-items-start">
                <div class="col-sm-5">
                    <label class="form-label" for="invoice">Nomor invoice</label>
                    <input type="text" name="invoice" id="invoice" value="{{ request('invoice') }}" class="form-control @if($notFound) is-invalid @endif" placeholder="YC-YYYYMMDD-XXX" autocapitalize="characters">
                    @if ($notFound) <div class="invalid-feedback">Invoice ini tidak ada. Periksa lagi huruf dan angkanya.</div> @endif
                </div>
                <div class="col-sm-4">
                    <label class="form-label text-nowrap" for="phone4">4 digit akhir WA <span class="fw-normal text-muted">(opsional)</span></label>
                    <input type="text" name="phone4" id="phone4" value="{{ request('phone4') }}" inputmode="numeric" maxlength="4" class="form-control @if($phoneMismatch) is-invalid @endif @error('phone4') is-invalid @enderror">
                    @if ($phoneMismatch) <div class="invalid-feedback">Tidak cocok dengan nomor pemesan.</div> @endif
                    @error('phone4') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-sm-3 d-grid">
                    {{-- Label kosong agar tombol sejajar dengan kotak isian, walau ada pesan error di bawah kotak --}}
                    <span class="form-label d-none d-sm-block" aria-hidden="true">&nbsp;</span>
                    <button class="btn btn-primary">Cek status</button>
                </div>
            </div>
            <p class="form-text mb-0 mt-2">Status bisa dilihat siapa saja. Isi 4 digit terakhir nomor WhatsApp pemesan untuk melihat alamat dan mengunduh hasil scan.</p>
        </form>

        @if ($order)
            <div class="nota mb-4">
                <div class="nota-head">
                    <span class="shop">{{ config('yucopy.store.name') }}</span>
                    <small>{{ $order->invoice_number }}</small>
                    <small>{{ $order->created_at->translatedFormat('d M Y, H.i') }}</small>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-3" style="font-family: var(--font-sans)">
                    <span>{{ $order->delivery_method === 'delivery' ? 'Diantar kurir' : 'Ambil di toko' }}</span>
                    @include('partials.status-badge', ['status' => $order->status])
                </div>

                @if ($order->status === 'dibatalkan')
                    <div class="alert alert-danger" style="font-family: var(--font-sans)">
                        Pesanan ini dibatalkan toko pada {{ $order->cancelled_at?->translatedFormat('j F Y, H.i') }}.<br>
                        Alasan: {{ $order->cancel_reason }}
                    </div>
                @else
                    {{-- Urutan status sama dengan urutan kerja di toko (Norman: mapping) --}}
                    @php($steps = $order->statusSteps())
                    @php($currentIndex = array_search($order->status, $steps))
                    <ol class="timeline mb-4" style="font-family: var(--font-sans)">
                        @foreach ($steps as $i => $step)
                            <li class="step {{ $i < $currentIndex || $order->status === 'selesai' ? 'done' : ($i === $currentIndex ? 'current' : '') }}">
                                {{ \App\Models\Order::STATUSES[$step] }}
                            </li>
                        @endforeach
                    </ol>
                @endif

                @if ($order->estimated_ready_at && in_array($order->status, ['diproses']))
                    <p class="mb-3" style="font-family: var(--font-sans)">Perkiraan jadi: <strong class="stabilo">{{ $order->estimated_ready_at->translatedFormat('l, j F, H.i') }}</strong></p>
                @endif

                @if ($order->courier_info && $order->status === 'sedang_diantar')
                    <p class="alert alert-info py-2" style="font-family: var(--font-sans)">{{ $order->courier_info }}</p>
                @endif

                @foreach ($order->items as $item)
                    <div class="nota-line">
                        <span class="desc">
                            {{ $item->item_name }}
                            @if ($item->print_summary)<small>{{ $item->print_summary }}</small>@endif
                            @if ($item->printService?->service_type === 'scan')
                                @if (! $item->result_file)
                                    <small>Hasil scan sedang disiapkan.</small>
                                @elseif ($canSeeDetail)
                                    <a href="{{ route('scan.download', $item) }}" class="btn btn-success btn-sm mt-1">Unduh hasil scan</a>
                                @else
                                    <small>Hasil scan sudah siap. Isi 4 digit akhir WA di atas untuk mengunduh.</small>
                                @endif
                            @endif
                        </span>
                        <span class="amt">{{ rupiah($item->subtotal) }}</span>
                    </div>
                @endforeach
                <hr class="nota-rule">
                <div class="nota-line"><span class="desc">Ongkir @if($order->delivery_distance_km)<small>{{ $order->delivery_distance_km }} km dari toko</small>@endif</span><span class="amt">{{ rupiah($order->shipping_cost) }}</span></div>
                @if ($order->status === 'dibatalkan')
                    <div class="nota-total"><span>Total</span><span class="text-decoration-line-through">{{ rupiah($order->total_amount) }}</span></div>
                    <div class="text-end small">Tidak ditagih karena pesanan dibatalkan.</div>
                @else
                    <div class="nota-total"><span>Total</span><span class="amt">{{ rupiah($order->total_amount) }}</span></div>
                @endif

                @if ($canSeeDetail && ($order->delivery_address || $order->delivery_landmark || $order->notes))
                    <hr class="nota-rule">
                    @if ($order->delivery_address)<p class="mb-1"><strong>Alamat:</strong> {{ $order->delivery_address }}</p>@endif
                    @if ($order->delivery_landmark)<p class="mb-1"><strong>Patokan:</strong> {{ $order->delivery_landmark }}</p>@endif
                    @if ($order->notes)<p class="mb-0"><strong>Catatan:</strong> {{ $order->notes }}</p>@endif
                @endif
                <div class="nota-foot">
                    @if ($order->status === 'dibatalkan') Pesanan dibatalkan.
                    @elseif ($order->payment_status === 'lunas') Sudah lunas. Terima kasih.
                    @elseif ($order->requires_prepayment) Wajib dibayar dulu sebelum dikerjakan.
                    @else Bayar di toko saat mengambil, atau ke kurir saat tiba.
                    @endif
                </div>
            </div>

            @if ($canSeeDetail)
                @include('front.partials.payment-panel', ['order' => $order])

                {{-- Batal sendiri: hanya sebelum dikerjakan & belum ada pembayaran. Struk dicetak oleh staf di toko. --}}
                @php($canCancelOwn = $order->status === 'menunggu' && $order->payments->whereNotIn('status', ['ditolak', 'dibatalkan'])->isEmpty())
                @if ($canCancelOwn)
                    <div class="d-flex mb-4">
                        <button type="button" class="btn btn-link text-danger ms-auto" data-bs-toggle="modal" data-bs-target="#cancelOwnModal">Batalkan pesanan</button>
                    </div>
                @endif

                @if ($canCancelOwn)
                    {{-- Dialog konfirmasi: muncul di atas halaman sehingga isi di bawahnya tidak bergeser --}}
                    <div class="modal fade" id="cancelOwnModal" tabindex="-1" aria-labelledby="cancelOwnTitle" aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered">
                            <form method="POST" action="{{ route('order.cancel-own', $order->invoice_number) }}" class="modal-content">
                                @csrf
                                <div class="modal-header">
                                    <h2 class="modal-title h5" id="cancelOwnTitle">Batalkan pesanan <span class="text-nowrap">{{ $order->invoice_number }}</span>?</h2>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                                </div>
                                <div class="modal-body">
                                    <p class="mb-2">Toko belum mulai mengerjakan pesanan ini, jadi bisa dibatalkan tanpa biaya.</p>
                                    <ul class="cancel-facts">
                                        <li>Tagihan <strong>{{ rupiah($order->total_amount) }}</strong> tidak perlu dibayar.</li>
                                        <li>Pesanan tidak bisa dilanjutkan lagi. Kalau masih perlu, buat pesanan baru.</li>
                                    </ul>
                                    <label class="form-label small mb-1" for="reason">Alasan <span class="fw-normal text-muted">(opsional, dibaca toko)</span></label>
                                    <input type="text" name="reason" id="reason" maxlength="200" class="form-control" placeholder="Mis. salah unggah file">
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-light" data-bs-dismiss="modal" data-autofocus>Jangan batalkan</button>
                                    <button type="submit" class="btn btn-danger">Batalkan pesanan</button>
                                </div>
                            </form>
                        </div>
                    </div>
                    <script>
                        // Fokus awal di pilihan yang aman, supaya Enter tidak langsung membatalkan.
                        document.getElementById('cancelOwnModal').addEventListener('shown.bs.modal', function () {
                            this.querySelector('[data-autofocus]').focus();
                        });
                    </script>
                @endif

                @if ($order->logs->isNotEmpty())
                    <div class="card mb-4">
                        <div class="card-header">Perubahan dari toko</div>
                        <ul class="list-unstyled mb-0 small log-list">
                            @foreach ($order->logs as $log)
                                <li><span class="text-muted">{{ $log->created_at->translatedFormat('j M, H.i') }}</span><div>{{ $log->message }}</div></li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            @else
                {{-- Belum terverifikasi: beri tahu bahwa ada info yang tersembunyi + cara membukanya di tempat --}}
                @php($lastPayment = $order->payments->sortByDesc('id')->first())
                @php($needsAttention = $lastPayment && $lastPayment->status === 'ditolak' && $order->isOpen())
                <div class="sheet p-3 mb-4 locked-panel {{ $needsAttention ? 'needs-attention' : '' }}">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                        <div>
                            <div class="fw-semibold">Pembayaran, alamat & riwayat pesanan</div>
                            <div class="small text-muted">Hanya untuk pemesan. Status pembayaran:
                                <span class="badge-status pay-{{ $order->payment_status }}">{{ $order->payment_label }}</span>
                            </div>
                        </div>
                    </div>
                    @if ($needsAttention)
                        <p class="mb-2"><strong>Bukti bayar ditolak toko.</strong> Isi 4 digit akhir WA untuk melihat alasannya dan mengirim ulang bukti.</p>
                    @elseif ($order->isOpen() && $order->balance > 0 && ! $order->hasPendingPayment())
                        <p class="mb-2">Isi 4 digit akhir WA untuk membayar lewat QRIS/transfer atau melihat detail pesanan.</p>
                    @else
                        <p class="mb-2">Isi 4 digit akhir WA untuk melihat detail pesanan.</p>
                    @endif
                    <form method="GET" action="{{ route('tracking') }}" class="d-flex gap-2 flex-wrap align-items-start">
                        <input type="hidden" name="invoice" value="{{ $order->invoice_number }}">
                        <label class="visually-hidden" for="phone4-unlock">4 digit akhir nomor WhatsApp pemesan</label>
                        <input type="text" name="phone4" id="phone4-unlock" inputmode="numeric" maxlength="4" pattern="[0-9]{4}" class="form-control phone4-input" placeholder="4 digit" autocomplete="off">
                        <button class="btn btn-primary">Buka detail</button>
                    </form>
                    <p class="form-text mb-0 mt-2">Browser ini akan mengingatnya. Kalau berganti browser, keluar dari akun, atau menghapus riwayat, isi lagi.</p>
                </div>
            @endif
        @endif

        @if ($myOrders->isNotEmpty())
            <div class="card">
                <div class="card-header">Pesanan saya</div>
                <div class="table-responsive">
                    <table class="table">
                        <thead><tr><th>Invoice</th><th>Tanggal</th><th>Status</th><th class="text-end">Total</th></tr></thead>
                        <tbody>
                        @foreach ($myOrders as $my)
                            <tr>
                                <td><a href="{{ route('tracking', ['invoice' => $my->invoice_number]) }}" class="font-monospace">{{ $my->invoice_number }}</a></td>
                                <td class="text-nowrap">{{ $my->created_at->translatedFormat('d M Y') }}</td>
                                <td>@include('partials.status-badge', ['status' => $my->status])</td>
                                <td class="text-end text-nowrap">{{ rupiah($my->total_amount) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
</div>
@endsection
