@extends('layouts.admin')
@section('title', 'Statistik penjualan')

@section('content')
<form method="GET" class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <span class="text-muted">Periode</span>
    @foreach (\App\Http\Controllers\StatisticsController::PERIODS as $value => $label)
        <button name="days" value="{{ $value }}" class="btn btn-sm {{ $days === $value ? 'btn-primary' : 'btn-light' }}" @if($days === $value) aria-current="true" @endif>{{ $label }} terakhir</button>
    @endforeach
</form>

<div class="sheet stat-strip mb-4">
    <div>
        <div class="stat-value">{{ rupiah($summary['revenue']) }}</div>
        <div class="stat-label">
            Pendapatan
            @if ($summary['change_percent'] !== null)
                <span class="{{ $summary['change_percent'] >= 0 ? 'text-success' : 'text-danger' }}">
                    {{ $summary['change_percent'] >= 0 ? 'naik' : 'turun' }} {{ number_format(abs($summary['change_percent']), 0, ',', '.') }}%
                </span> dari {{ $days }} hari sebelumnya
            @endif
        </div>
    </div>
    <div>
        <div class="stat-value">{{ $summary['orders'] }}</div>
        <div class="stat-label">Pesanan</div>
    </div>
    <div>
        <div class="stat-value">{{ rupiah($summary['average']) }}</div>
        <div class="stat-label">Rata-rata per pesanan</div>
    </div>
    <div>
        <div class="stat-value">{{ number_format($summary['sheets'], 0, ',', '.') }}</div>
        <div class="stat-label">Lembar dicetak, difotokopi, dan di-scan</div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header">Pendapatan harian</div>
    <div class="card-body">
        <div style="height: 280px"><canvas id="dailyChart" aria-label="Grafik pendapatan harian, alat tulis dan jasa cetak" role="img"></canvas></div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">Jasa paling laku</div>
            <div class="card-body pt-2">
                @php($maxService = max(1, $topServices->max('revenue')))
                @forelse ($topServices as $row)
                    <div class="bar-row">
                        <span>{{ $row['name'] }} <small class="text-muted">{{ number_format($row['qty'], 0, ',', '.') }} {{ $row['unit'] }}</small></span>
                        <span class="num fw-semibold">{{ rupiah($row['revenue']) }}</span>
                        <div class="bar-track"><div class="bar-fill" style="width: {{ $row['revenue'] / $maxService * 100 }}%"></div></div>
                    </div>
                @empty
                    <p class="text-muted mb-0">Belum ada pesanan jasa pada periode ini.</p>
                @endforelse
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">Alat tulis paling laku</div>
            <div class="card-body pt-2">
                @php($maxProduct = max(1, $topProducts->max('revenue')))
                @forelse ($topProducts as $row)
                    <div class="bar-row">
                        <span>{{ $row['name'] }} <small class="text-muted">{{ $row['qty'] }} {{ $row['unit'] }}</small></span>
                        <span class="num fw-semibold">{{ rupiah($row['revenue']) }}</span>
                        <div class="bar-track"><div class="bar-fill" style="width: {{ $row['revenue'] / $maxProduct * 100 }}%; background: var(--toner-2)"></div></div>
                    </div>
                @empty
                    <p class="text-muted mb-0">Belum ada penjualan alat tulis pada periode ini.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-xl-8">
        <div class="card h-100">
            <div class="card-header d-flex flex-wrap justify-content-between gap-2">
                <span>Jam ramai</span>
                <span class="small fw-normal text-muted">Sedikit
                    <span class="heat-legend" aria-hidden="true">
                        @foreach ([0.08, 0.3, 0.55, 0.8, 1] as $a)<span style="background: rgba(10,126,168,{{ $a }})"></span>@endforeach
                    </span> Banyak pesanan</span>
            </div>
            <div class="card-body table-responsive">
                <table class="heatmap">
                    <caption class="visually-hidden">Jumlah pesanan per hari dan jam</caption>
                    <thead><tr><th></th>@foreach ($hours as $h)<th scope="col">{{ $h }}</th>@endforeach</tr></thead>
                    <tbody>
                    @foreach (['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'] as $i => $dayName)
                        <tr>
                            <th scope="row">{{ $dayName }}</th>
                            @foreach ($hours as $h)
                                @php($count = $heatmap[$i + 1][$h])
                                @php($alpha = $count ? 0.08 + 0.92 * $count / $heatmapMax : 0)
                                <td style="background: {{ $count ? "rgba(10,126,168,{$alpha})" : 'var(--desk)' }}; {{ $alpha > .55 ? 'color:#fff' : '' }}" title="{{ $dayName }} jam {{ $h }}.00: {{ $count }} pesanan">{{ $count ?: '' }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                <p class="small text-muted mt-2 mb-0">Angka = jumlah pesanan yang masuk pada jam itu. Pakai untuk menentukan kapan perlu staf tambahan.</p>
            </div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="card h-100">
            <div class="card-header">Cara pelanggan memesan</div>
            <div class="card-body">
                @php($totalOrders = max(1, $summary['orders']))
                @foreach ([
                    ['Ambil di toko', $split['pickup']],
                    ['Diantar kurir', $split['delivery']],
                    ['Punya akun', $split['member']],
                    ['Tamu tanpa akun', $split['guest']],
                ] as $k => [$label, $value])
                    @if ($k === 2)<hr>@endif
                    <div class="bar-row">
                        <span>{{ $label }}</span>
                        <span class="num">{{ $value }} <small class="text-muted">({{ round($value / $totalOrders * 100) }}%)</small></span>
                        <div class="bar-track"><div class="bar-fill" style="width: {{ $value / $totalOrders * 100 }}%"></div></div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('vendor/chartjs/chart.umd.min.js') }}"></script>
<script>
    // Grafik batang bertumpuk: alat tulis vs jasa cetak per hari
    const daily = @json($daily);
    Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
    Chart.defaults.color = '#50565C';
    new Chart(document.getElementById('dailyChart'), {
        type: 'bar',
        data: {
            labels: daily.labels,
            datasets: [
                { label: 'Jasa cetak, fotokopi, scan', data: daily.services, backgroundColor: '#0A7EA8', stack: 'a', borderRadius: 2 },
                { label: 'Alat tulis', data: daily.products, backgroundColor: '#9AA3A8', stack: 'a', borderRadius: 2 },
            ],
        },
        options: {
            maintainAspectRatio: false,
            plugins: {
                legend: { position: 'bottom', labels: { boxWidth: 12, boxHeight: 12 } },
                tooltip: { callbacks: { label: c => `${c.dataset.label}: Rp ${c.parsed.y.toLocaleString('id-ID')}` } },
            },
            scales: {
                x: { stacked: true, grid: { display: false }, ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: 10 } },
                y: { stacked: true, grid: { color: '#E4E7E5' }, ticks: { callback: v => v >= 1e6 ? (v / 1e6).toLocaleString('id-ID') + ' jt' : v >= 1000 ? (v / 1000) + ' rb' : v } },
            },
        },
    });
</script>
@endpush
