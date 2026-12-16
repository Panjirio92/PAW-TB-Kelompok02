<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Struk {{ $order->invoice_number }}</title>
    <style>
        /* Struk untuk printer thermal 58 mm / 80 mm (atur juga ukuran kertas di driver printer) */
        @font-face { font-family: "Courier Prime"; src: url("{{ asset('vendor/fonts/courier-prime-latin-400-normal.woff2') }}") format("woff2"); font-weight: 400; }
        @font-face { font-family: "Courier Prime"; src: url("{{ asset('vendor/fonts/courier-prime-latin-700-normal.woff2') }}") format("woff2"); font-weight: 700; }
        /* Lebar kertas tetap; tinggi diisi otomatis oleh script di bawah sesuai panjang struk */
        @page { size: {{ $width }}mm 200mm; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #E9ECEA; font-family: "Courier Prime", "Courier New", monospace; color: #000; }
        .paper { width: {{ $width }}mm; margin: 1.5rem auto; padding: 4mm {{ $width == 58 ? 2.5 : 4 }}mm 6mm; background: #fff; font-size: {{ $width == 58 ? 10.5 : 12 }}px; line-height: 1.35; }
        .center { text-align: center; }
        .shop { font-size: 1.3em; font-weight: 700; }
        .rule { border: 0; border-top: 1px dashed #000; margin: 2.5mm 0; }
        .row { display: flex; justify-content: space-between; gap: 2mm; }
        .row .r { text-align: right; white-space: nowrap; }
        .item { margin-bottom: 1.5mm; }
        .muted { font-size: .9em; }
        .total { font-weight: 700; font-size: 1.2em; }
        .stamp { border: 2px solid #000; text-align: center; font-weight: 700; font-size: 1.3em; padding: 1mm; margin: 2mm 0; }
        .toolbar { font-family: system-ui, sans-serif; text-align: center; margin: 1.5rem auto 0; }
        .toolbar a, .toolbar button { font: inherit; padding: .45rem .9rem; margin: 0 .2rem; border: 1px solid #CFD4D1; background: #fff; border-radius: 6px; color: #202326; text-decoration: none; cursor: pointer; }
        .toolbar button { background: #0A7EA8; border-color: #0A7EA8; color: #fff; font-weight: 600; }
        @media print {
            body { background: #fff; }
            .paper { margin: 0; }
            .toolbar { display: none; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button onclick="window.print()">Cetak struk</button>
        <a href="?w=58">58 mm</a><a href="?w=80">80 mm</a>
        <a href="{{ $backUrl }}">Kembali</a>
    </div>

    <div class="paper">
        <div class="center">
            <div class="shop">{{ config('yucopy.store.name') }}</div>
            <div class="muted">{{ config('yucopy.store.address') }}</div>
            <div class="muted">WA {{ config('yucopy.store.whatsapp') }}</div>
        </div>
        <hr class="rule">
        <div class="row"><span>No</span><span class="r">{{ $order->invoice_number }}</span></div>
        <div class="row"><span>Tanggal</span><span class="r">{{ $order->created_at->format('d/m/Y H:i') }}</span></div>
        <div class="row"><span>Pemesan</span><span class="r">{{ \Illuminate\Support\Str::limit($order->contact_name, 18) }}</span></div>
        @if ($order->staff)
            <div class="row"><span>Staf</span><span class="r">{{ \Illuminate\Support\Str::limit($order->staff->name, 18) }}</span></div>
        @endif
        <div class="row"><span>Ambil</span><span class="r">{{ $order->delivery_method === 'delivery' ? 'Diantar' : 'Di toko' }}</span></div>
        <hr class="rule">

        @if ($order->status === 'dibatalkan')
            <div class="stamp">DIBATALKAN</div>
        @endif

        @foreach ($order->items as $item)
            <div class="item">
                <div>{{ $item->item_name }}</div>
                @if ($item->print_summary)<div class="muted">{{ $item->print_summary }}</div>@endif
                <div class="row">
                    <span>{{ $item->quantity }} x {{ number_format($item->unit_price, 0, ',', '.') }}</span>
                    <span class="r">{{ number_format($item->subtotal, 0, ',', '.') }}</span>
                </div>
            </div>
        @endforeach

        <hr class="rule">
        <div class="row"><span>Subtotal</span><span class="r">{{ number_format($order->items->sum('subtotal'), 0, ',', '.') }}</span></div>
        <div class="row"><span>Ongkir</span><span class="r">{{ number_format($order->shipping_cost, 0, ',', '.') }}</span></div>
        <div class="row total"><span>TOTAL</span><span class="r">Rp {{ number_format($order->total_amount, 0, ',', '.') }}</span></div>
        <hr class="rule">

        <div class="row"><span>Status</span><span class="r">{{ $order->status_label }}</span></div>
        @if ($order->estimated_ready_at && $order->status === 'diproses')
            <div class="row"><span>Perkiraan jadi</span><span class="r">{{ $order->estimated_ready_at->format('d/m H:i') }}</span></div>
        @endif
        @if ($order->status === 'dibatalkan')
            <div class="muted">Alasan: {{ $order->cancel_reason }}</div>
        @endif
        @foreach ($order->payments->where('status', 'diterima') as $payment)
            <div class="row"><span>{{ $payment->isRefund() ? 'Dikembalikan' : 'Bayar ' . $payment->method_label }}</span><span class="r">{{ number_format($payment->amount, 0, ',', '.') }}</span></div>
        @endforeach
        @if ($order->status !== 'dibatalkan')
            @if ($order->payment_status === 'lunas')
                <div class="row total"><span>LUNAS</span><span class="r"></span></div>
            @else
                <div class="row"><span>Sisa bayar</span><span class="r">{{ number_format($order->balance, 0, ',', '.') }}</span></div>
            @endif
        @endif
        <hr class="rule">
        <div class="center muted">
            Cek status pesanan:<br>{{ route('tracking') }}<br>dengan nomor {{ $order->invoice_number }}<br><br>
            Terima kasih.
        </div>
    </div>

    <script>
        // Tinggi kertas = panjang struk (kertas thermal berupa gulungan, tidak perlu ukuran A4)
        function fitPageToReceipt() {
            const mm = Math.ceil(document.querySelector('.paper').offsetHeight * 25.4 / 96) + 4;
            let style = document.getElementById('pageSize');
            if (!style) { style = document.createElement('style'); style.id = 'pageSize'; document.head.appendChild(style); }
            style.textContent = `@page { size: {{ $width }}mm ${mm}mm; margin: 0; }`;
        }
        window.addEventListener('load', () => {
            fitPageToReceipt();
            @if (request()->boolean('print')) window.print(); @endif
        });
        window.addEventListener('beforeprint', fitPageToReceipt);
    </script>
</body>
</html>
