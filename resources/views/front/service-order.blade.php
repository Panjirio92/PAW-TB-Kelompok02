@extends('layouts.app')
@section('title', $service->service_name)

@section('content')
@php($type = $service->service_type)
<a href="{{ route('services') }}" class="small d-inline-block mb-3">Kembali ke semua layanan</a>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-body p-4">
                <div class="d-flex gap-2 mb-2"><span class="chip">{{ ucfirst($type) }}</span><span class="chip">{{ $service->paper_size }}</span></div>
                <h1 class="page-title">{{ $service->service_name }}</h1>
                <p class="text-muted">
                    @switch($type)
                        @case('print') Unggah file, sistem membaca jumlah halaman otomatis. Anda bisa mencetak semua atau sebagian halaman. @break
                        @case('fotokopi') Bawa dokumen asli ke toko. Isi jumlah halamannya untuk menghitung harga. @break
                        @case('scan') Bawa dokumen ke toko. Hasil scan (PDF) bisa diunduh dari halaman Cek Pesanan. @break
                        @default Harga dihitung per unit.
                    @endswitch
                </p>

                @if ($errors->any())
                    <div class="alert alert-danger small"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                @endif

                <form method="POST" action="{{ route('cart.add-service', $service) }}" enctype="multipart/form-data" id="orderForm" novalidate>
                    @csrf

                    @if ($type === 'print')
                        {{-- 1. File --}}
                        <div class="mb-3">
                            <label class="form-label" for="document">File dokumen</label>
                            <input type="file" name="document" id="document" accept=".pdf,.doc,.docx,.jpg,.png" class="form-control @error('document') is-invalid @enderror">
                            <div class="form-text">PDF, DOC, DOCX, JPG, atau PNG, maksimal {{ config('yucopy.upload_max_kb') / 1024 }} MB. PDF paling akurat untuk menghitung halaman.</div>
                            @error('document') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div id="fileInfo" class="alert alert-info small d-none"></div>
                        <canvas id="pdfPreview" class="border rounded mb-3 d-none" style="max-width:140px"></canvas>

                        {{-- DOC/DOCX: jumlah halaman diisi pelanggan --}}
                        <div class="mb-3 d-none" id="manualPagesBox">
                            <label class="form-label" for="manual_pages">Jumlah halaman file</label>
                            <input type="number" name="manual_pages" id="manual_pages" min="1" value="{{ old('manual_pages') }}" class="form-control @error('manual_pages') is-invalid @enderror">
                            <div class="form-text">File Word tidak bisa dihitung pasti oleh sistem. Isi sesuai jumlah halaman di Word, staf akan mengecek ulang.</div>
                            @error('manual_pages') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        {{-- 2. Halaman yang dicetak --}}
                        <div class="mb-3">
                            <label class="form-label">Halaman yang dicetak</label>
                            <div class="d-flex flex-wrap gap-3 mb-2">
                                <label class="form-check"><input type="radio" class="form-check-input" name="page_mode" value="all" @checked(old('page_mode', 'all') === 'all')> Semua halaman</label>
                                <label class="form-check"><input type="radio" class="form-check-input" name="page_mode" value="range" @checked(old('page_mode') === 'range')> Pilih halaman</label>
                            </div>
                            <input type="text" name="page_range" id="page_range" value="{{ old('page_range') }}" placeholder="Contoh: 1-5, 8, 10-12" class="form-control @error('page_range') is-invalid @enderror">
                            <div class="invalid-feedback d-block" id="rangeError">@error('page_range') {{ $message }} @enderror</div>
                        </div>
                    @elseif (in_array($type, ['fotokopi', 'scan']))
                        <div class="mb-3">
                            <label class="form-label" for="pages">{{ $type === 'scan' ? 'Jumlah lembar yang di-scan' : 'Jumlah halaman dokumen asli' }}</label>
                            <input type="number" name="pages" id="pages" min="1" value="{{ old('pages', 1) }}" class="form-control @error('pages') is-invalid @enderror">
                            @error('pages') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                    @endif

                    @if ($type !== 'scan')
                        <div class="row g-3 mb-3">
                            <div class="col-sm-6">
                                <label class="form-label" for="copies">{{ $service->isPerSheet() ? 'Rangkap' : 'Jumlah' }}</label>
                                <input type="number" name="copies" id="copies" min="1" max="500" step="1" required value="{{ old('copies', 1) }}" class="form-control @error('copies') is-invalid @enderror">
                                <div class="invalid-feedback" id="copiesError">@error('copies'){{ $message }}@enderror</div>
                                <div class="d-flex flex-wrap gap-1 mt-2">
                                    @foreach ([1, 2, 3, 5, 10, 20] as $n)
                                        <button type="button" class="btn btn-light btn-sm quick-copies" data-value="{{ $n }}">{{ $n }}</button>
                                    @endforeach
                                </div>
                            </div>
                            @if ($service->supportsDuplex())
                                <div class="col-sm-6">
                                    <label class="form-label d-block">Sisi cetak</label>
                                    <label class="form-check mt-2">
                                        <input type="checkbox" class="form-check-input" name="duplex" id="duplex" value="1" @checked(old('duplex'))>
                                        Bolak-balik <span class="text-muted small">(1 lembar = 2 halaman)</span>
                                    </label>
                                </div>
                            @endif
                        </div>
                    @else
                        <input type="hidden" name="copies" value="1">
                    @endif

                    @if (! auth()->check() || auth()->user()->role === 'pelanggan')
                        <button class="btn btn-primary btn-lg w-100" id="submitBtn">Masukkan ke keranjang</button>
                    @else
                        <div class="alert alert-light small mb-0">Akun staf tidak bisa memesan. Kalkulator tetap bisa dicoba.</div>
                    @endif
                </form>
            </div>
        </div>
    </div>

    {{-- Ringkasan harga (pratinjau di browser; harga final dihitung server) --}}
    <div class="col-lg-5">
        <div class="sticky-lg-top" style="top:90px">
            <div class="nota" aria-live="polite">
                <div class="nota-head"><span class="shop">Hitungan harga</span><small>{{ $service->service_name }}</small></div>
                @if ($service->isPerSheet())
                    <div class="nota-line"><span class="desc">Halaman dipilih</span><span class="amt" id="sumPages">-</span></div>
                    @if ($type !== 'scan')<div class="nota-line"><span class="desc">Rangkap</span><span class="amt" id="sumCopies">1</span></div>@endif
                    <div class="nota-line"><span class="desc">Lembar kertas</span><span class="amt" id="sumSheets">-</span></div>
                @else
                    <div class="nota-line"><span class="desc">Jumlah</span><span class="amt" id="sumSheets">1 unit</span></div>
                @endif
                <div class="nota-line"><span class="desc">Harga per {{ $service->unit_label }}</span><span class="amt" id="sumPrice">-</span></div>
                <hr class="nota-rule">
                <div class="nota-total"><span>Total</span><span class="amt" id="sumTotal">-</span></div>
                <div class="small mt-2" id="tierHint"></div>
                <div class="nota-foot">@if ($service->supportsDuplex())Bolak-balik dihitung per lembar ({{ rupiah($service->duplex_price_per_unit) }}).<br>@endif Harga final dihitung ulang oleh sistem.</div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script type="module">
    // Data layanan untuk kalkulator (sama dengan perhitungan di server: App\Support\PrintCalculator)
    const service = @json($calculator);

    const $ = id => document.getElementById(id);
    const rupiah = n => 'Rp ' + Math.round(n).toLocaleString('id-ID');
    let pageCount = null; // jumlah halaman file (print)

    function priceFor(qty, duplex) {
        const tier = service.tiers.filter(t => t.min <= qty).sort((a, b) => b.min - a.min)[0];
        if (duplex) return tier?.duplex ?? service.duplex ?? service.price;
        return tier?.price ?? service.price;
    }

    // Parse "1-5, 8" → jumlah halaman unik. Lempar Error jika salah.
    function parseRange(text, max) {
        const pages = new Set();
        for (let part of text.split(',')) {
            part = part.trim();
            const m = part.match(/^(\d+)(?:\s*-\s*(\d+))?$/);
            if (!m) throw new Error(`Format "${part}" tidak valid. Contoh: 1-5, 8, 10-12`);
            const start = +m[1], end = m[2] ? +m[2] : start;
            if (start < 1 || end < start) throw new Error(`Rentang "${part}" tidak valid.`);
            if (max && end > max) throw new Error(`Halaman ${end} tidak ada, dokumen hanya ${max} halaman.`);
            for (let i = start; i <= end; i++) pages.add(i);
        }
        return pages.size;
    }

    function selectedPages() {
        if (service.type === 'print') {
            const total = pageCount ?? (+$('manual_pages')?.value || null);
            const mode = document.querySelector('input[name=page_mode]:checked')?.value;
            $('page_range').disabled = mode !== 'range';
            $('rangeError').textContent = '';
            if (mode === 'range' && $('page_range').value.trim()) {
                try { return parseRange($('page_range').value, total); }
                catch (e) { $('rangeError').textContent = e.message; return null; }
            }
            return total;
        }
        if (service.type === 'fotokopi' || service.type === 'scan') return +$('pages').value || null;
        return 1;
    }

    function refresh() {
        const copiesInput = $('copies');
        const raw = copiesInput && copiesInput.type !== 'hidden' ? copiesInput.value.trim() : '1';
        const copies = Number(raw);
        const copiesOk = raw !== '' && Number.isInteger(copies) && copies >= 1 && copies <= 500;
        if (copiesInput && copiesInput.type !== 'hidden') {
            copiesInput.classList.toggle('is-invalid', !copiesOk);
            $('copiesError').textContent = copiesOk ? '' : (raw === '' ? 'Isi jumlah, minimal 1.' : (copies > 500 ? 'Jumlah maksimal 500.' : 'Jumlah minimal 1, tanpa koma.'));
        }
        const duplex = $('duplex')?.checked ?? false;
        const pages = selectedPages();

        let qty;
        if (!copiesOk) qty = null;
        else if (!service.perSheet) qty = copies;
        else if (pages) qty = (duplex ? Math.ceil(pages / 2) : pages) * copies;

        if ($('sumPages')) $('sumPages').textContent = pages ? `${pages} halaman` : '-';
        if ($('sumCopies')) $('sumCopies').textContent = copiesOk ? copies : '-';
        if (!qty) { ['sumSheets', 'sumPrice', 'sumTotal'].forEach(id => $(id).textContent = '-'); $('tierHint').textContent = ''; return; }

        const unitPrice = priceFor(qty, duplex);
        $('sumSheets').textContent = `${qty} ${service.unit}`;
        $('sumPrice').textContent = rupiah(unitPrice) + (unitPrice < (duplex ? service.duplex : service.price) ? ' (grosir)' : '');
        $('sumTotal').textContent = rupiah(qty * unitPrice);

        // Petunjuk harga grosir berikutnya (seperti di kasir)
        const next = service.tiers.filter(t => t.min > qty).sort((a, b) => a.min - b.min)[0];
        $('tierHint').innerHTML = next
            ? `Tambah ${next.min - qty} ${service.unit} lagi, harga per ${service.unit} turun jadi ${rupiah(duplex ? (next.duplex ?? next.price) : next.price)}.`
            : '';
    }

    // Baca jumlah halaman PDF di browser dengan PDF.js (offline, file lokal di public/vendor)
    async function readFile(file) {
        const ext = file.name.split('.').pop().toLowerCase();
        const info = $('fileInfo');
        pageCount = null;
        $('pdfPreview').classList.add('d-none');
        $('manualPagesBox').classList.toggle('d-none', !['doc', 'docx'].includes(ext));
        info.classList.remove('d-none', 'alert-danger');

        if (ext === 'pdf') {
            info.textContent = 'Membaca PDF...';
            try {
                const pdfjsLib = await import(@json(asset('vendor/pdfjs/pdf.min.js')));
                pdfjsLib.GlobalWorkerOptions.workerSrc = @json(asset('vendor/pdfjs/pdf.worker.min.js'));
                const doc = await pdfjsLib.getDocument({ data: await file.arrayBuffer() }).promise;
                pageCount = doc.numPages;
                info.innerHTML = `<strong>${pageCount} halaman</strong> terbaca dari ${file.name}`;

                // Pratinjau halaman pertama
                const page = await doc.getPage(1);
                const viewport = page.getViewport({ scale: 0.35 });
                const canvas = $('pdfPreview');
                canvas.width = viewport.width; canvas.height = viewport.height;
                await page.render({ canvasContext: canvas.getContext('2d'), viewport }).promise;
                canvas.classList.remove('d-none');
            } catch (e) {
                info.classList.add('alert-danger');
                info.textContent = 'Browser tidak bisa membaca PDF ini. Jumlah halaman tetap dihitung saat file dikirim.';
            }
        } else if (['jpg', 'png'].includes(ext)) {
            pageCount = 1;
            info.innerHTML = `<strong>1 halaman</strong> (gambar ${file.name})`;
        } else {
            info.innerHTML = `${file.name} adalah file Word. Isi jumlah halamannya di bawah.`;
        }
        refresh();
    }

    $('document')?.addEventListener('change', e => e.target.files[0] && readFile(e.target.files[0]));
    document.querySelectorAll('.quick-copies').forEach(btn => btn.addEventListener('click', () => { $('copies').value = btn.dataset.value; refresh(); }));
    $('orderForm').addEventListener('input', refresh);
    $('orderForm').addEventListener('change', refresh);
    refresh();
</script>
@endpush
