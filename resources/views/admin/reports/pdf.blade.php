<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Laporan Transaksi yuCopy</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #202326; }
        h1 { font-size: 16px; margin: 0; }
        .muted { color: #50565C; }
        .header { border-bottom: 3px solid #0A7EA8; padding-bottom: 6px; margin-bottom: 12px; }
        .summary td { padding: 6px 10px; border: 1px solid #E4E7E5; }
        .summary .val { font-weight: bold; font-size: 12px; }
        table.data { width: 100%; border-collapse: collapse; margin-top: 12px; }
        table.data th { background: #202326; color: #fff; padding: 5px; text-align: left; }
        table.data td { padding: 4px 5px; border-bottom: 1px solid #E4E7E5; }
        .r { text-align: right; }
        tfoot td { font-weight: bold; background: #FFF4B8; }
    </style>
</head>
<body>
    <div class="header">
        <h1>Laporan transaksi {{ config('yucopy.store.name') }}</h1>
        <div class="muted">
            Periode {{ \Carbon\Carbon::parse($filters['start_date'])->format('d/m/Y') }} s/d {{ \Carbon\Carbon::parse($filters['end_date'])->format('d/m/Y') }}
            <br>Status: {{ $filters['status'] ? \App\Models\Order::STATUSES[$filters['status']] : 'Semua' }}
            <br>Dicetak {{ now()->format('d/m/Y H:i') }}
        </div>
    </div>

    <table class="summary">
        <tr>
            <td>Jumlah transaksi<br><span class="val">{{ $summary['count'] }}</span></td>
            <td>Omzet produk ATK<br><span class="val">{{ rupiah($summary['products']) }}</span></td>
            <td>Omzet jasa cetak<br><span class="val">{{ rupiah($summary['services']) }}</span></td>
            <td>Total ongkir<br><span class="val">{{ rupiah($summary['shipping']) }}</span></td>
            <td>Total pendapatan<br><span class="val">{{ rupiah($summary['total']) }}</span></td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr><th>No</th><th>Invoice</th><th>Tanggal</th><th>Pelanggan</th><th>Metode</th><th>Status</th><th class="r">ATK</th><th class="r">Jasa Cetak</th><th class="r">Ongkir</th><th class="r">Total</th></tr>
        </thead>
        <tbody>
        @forelse ($orders as $order)
            <tr>
                <td>{{ $loop->iteration }}</td>
                <td>{{ $order->invoice_number }}</td>
                <td>{{ $order->created_at->format('d/m/Y H:i') }}</td>
                <td>{{ $order->contact_name }}{{ $order->isGuest() ? ' (tamu)' : '' }}</td>
                <td>{{ $order->delivery_label }}</td>
                <td>{{ $order->status_label }}</td>
                <td class="r">{{ rupiah($order->product_total) }}</td>
                <td class="r">{{ rupiah($order->service_total) }}</td>
                <td class="r">{{ rupiah($order->shipping_cost) }}</td>
                <td class="r">{{ rupiah($order->total_amount) }}</td>
            </tr>
        @empty
            <tr><td colspan="10" style="text-align:center">Tidak ada transaksi pada periode ini.</td></tr>
        @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="6" class="r">TOTAL</td>
                <td class="r">{{ rupiah($summary['products']) }}</td>
                <td class="r">{{ rupiah($summary['services']) }}</td>
                <td class="r">{{ rupiah($summary['shipping']) }}</td>
                <td class="r">{{ rupiah($summary['total']) }}</td>
            </tr>
        </tfoot>
    </table>
</body>
</html>
