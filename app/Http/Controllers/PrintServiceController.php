<?php

namespace App\Http\Controllers;

use App\Models\PrintService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PrintServiceController extends Controller
{
    /**
     * Daftar layanan cetak (pemilik & staf) dengan pencarian, filter, dan urutan.
     */
    public function index(Request $request)
    {
        $query = PrintService::with('priceTiers')->withCount('orderItems');

        if ($request->filled('search')) {
            $query->where('service_name', 'like', '%' . $request->input('search') . '%');
        }

        if ($request->filled('type')) {
            $query->where('service_type', $request->input('type'));
        }

        if ($request->filled('paper_size')) {
            $query->where('paper_size', $request->input('paper_size'));
        }

        switch ($request->input('sort')) {
            case 'price_asc':
                $query->orderBy('price_per_unit');
                break;
            case 'price_desc':
                $query->orderByDesc('price_per_unit');
                break;
            case 'popular':
                $query->orderByDesc('order_items_count');
                break;
            default:
                $query->latest();
                break;
        }

        $services = $query->paginate(10)->withQueryString();
        $paperSizes = PrintService::select('paper_size')->distinct()->orderBy('paper_size')->pluck('paper_size');

        return view('admin.services.index', compact('services', 'paperSizes'));
    }

    public function create()
    {
        return view('admin.services.create');
    }

    public function store(Request $request)
    {
        $validated = $this->validateService($request);

        $service = PrintService::create($validated);
        $this->syncTiers($service, $validated['tiers'] ?? []);

        return redirect()->route('admin.services.index')
            ->with('success', 'Layanan cetak berhasil ditambahkan!');
    }

    public function edit(PrintService $printService)
    {
        return view('admin.services.edit', ['service' => $printService->load('priceTiers')]);
    }

    public function update(Request $request, PrintService $printService)
    {
        $validated = $this->validateService($request);

        $printService->update($validated);
        $this->syncTiers($printService, $validated['tiers'] ?? []);

        return redirect()->route('admin.services.index')
            ->with('success', 'Layanan cetak berhasil diperbarui!');
    }

    public function destroy(PrintService $printService)
    {
        if ($printService->orderItems()->exists()) {
            return back()->with('error', "Layanan \"{$printService->service_name}\" sudah ada di riwayat pesanan sehingga tidak bisa dihapus.");
        }

        $printService->delete(); // harga grosir ikut terhapus (cascade)

        return redirect()->route('admin.services.index')
            ->with('success', 'Layanan cetak berhasil dihapus!');
    }

    /**
     * Simpan ulang harga grosir: baris yang kosong diabaikan.
     */
    private function syncTiers(PrintService $service, array $tiers): void
    {
        $service->priceTiers()->delete();

        foreach ($tiers as $tier) {
            if (! empty($tier['min_qty']) && isset($tier['price_per_unit']) && $tier['price_per_unit'] !== '') {
                $service->priceTiers()->create([
                    'min_qty'               => $tier['min_qty'],
                    'price_per_unit'        => $tier['price_per_unit'],
                    'duplex_price_per_unit' => $tier['duplex_price_per_unit'] ?? null,
                ]);
            }
        }
    }

    private function validateService(Request $request): array
    {
        $validated = $request->validate([
            'service_name'                  => 'required|string|max:150',
            'service_type'                  => ['required', Rule::in(array_keys(PrintService::TYPES))],
            'paper_size'                    => 'required|string|max:20',
            'price_per_unit'                => 'required|numeric|min:0',
            'duplex_price_per_unit'         => 'nullable|numeric|min:0',
            'tiers'                         => 'nullable|array|max:3',
            'tiers.*.min_qty'               => 'nullable|integer|min:2|required_with:tiers.*.price_per_unit',
            'tiers.*.price_per_unit'        => 'nullable|numeric|min:0|required_with:tiers.*.min_qty',
            'tiers.*.duplex_price_per_unit' => 'nullable|numeric|min:0',
        ], [
            'service_name.required'               => 'Nama layanan wajib diisi.',
            'service_name.max'                    => 'Nama layanan maksimal 150 karakter.',
            'service_type.required'               => 'Jenis layanan wajib dipilih.',
            'service_type.in'                     => 'Jenis layanan tidak valid.',
            'paper_size.required'                 => 'Ukuran kertas wajib diisi.',
            'paper_size.max'                      => 'Ukuran kertas maksimal 20 karakter.',
            'price_per_unit.required'             => 'Harga per lembar/unit wajib diisi.',
            'price_per_unit.numeric'              => 'Harga harus berupa angka.',
            'price_per_unit.min'                  => 'Harga tidak boleh negatif.',
            'duplex_price_per_unit.numeric'       => 'Harga bolak-balik harus berupa angka.',
            'tiers.*.min_qty.min'                 => 'Minimal jumlah grosir paling sedikit 2.',
            'tiers.*.min_qty.required_with'       => 'Isi minimal jumlah untuk harga grosir.',
            'tiers.*.price_per_unit.required_with' => 'Isi harga grosir untuk minimal jumlah tersebut.',
        ]);

        // Bolak-balik hanya untuk print & fotokopi
        if (! in_array($validated['service_type'], ['print', 'fotokopi'])) {
            $validated['duplex_price_per_unit'] = null;
        }

        // Minimal jumlah grosir tidak boleh kembar
        $mins = collect($validated['tiers'] ?? [])->pluck('min_qty')->filter();
        if ($mins->count() !== $mins->unique()->count()) {
            throw ValidationException::withMessages(['tiers' => 'Minimal jumlah grosir tidak boleh sama.']);
        }

        return $validated;
    }
}
