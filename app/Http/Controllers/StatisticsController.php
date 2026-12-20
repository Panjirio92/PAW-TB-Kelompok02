<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;

/**
 * Statistik penjualan (khusus pemilik).
 * Agregasi dilakukan di PHP (Collection) agar sama di MySQL & SQLite,
 * tanpa fungsi tanggal khusus database.
 */
class StatisticsController extends Controller
{
    public const PERIODS = [7 => '7 hari', 30 => '30 hari', 90 => '90 hari'];

    public function index(Request $request)
    {
        $request->validate([
            'days' => 'nullable|in:' . implode(',', array_keys(self::PERIODS)),
        ], [
            'days.in' => 'Periode tidak valid.',
        ]);

        $days = (int) $request->input('days', 30);
        $end = now()->endOfDay();
        $start = now()->subDays($days - 1)->startOfDay();

        // Pesanan yang dibatalkan tidak dihitung sebagai penjualan
        $orders = Order::counted()->with('items.product', 'items.printService')
            ->whereBetween('created_at', [$start, $end])
            ->get();

        // Periode sebelumnya (untuk perbandingan naik/turun)
        $previousRevenue = (float) Order::counted()->whereBetween('created_at', [
            $start->copy()->subDays($days), $start->copy()->subSecond(),
        ])->sum('total_amount');

        $revenue = (float) $orders->sum('total_amount');
        $items = $orders->flatMap->items;

        $summary = [
            'revenue'        => $revenue,
            'orders'         => $orders->count(),
            'average'        => $orders->count() ? $revenue / $orders->count() : 0,
            'sheets'         => (int) $items->filter(fn ($i) => $i->printService?->isPerSheet())->sum('quantity'),
            'change_percent' => $previousRevenue > 0 ? ($revenue - $previousRevenue) / $previousRevenue * 100 : null,
        ];

        // 1. Omzet harian: ATK vs jasa cetak
        $byDate = $orders->groupBy(fn ($o) => $o->created_at->toDateString());
        $daily = ['labels' => [], 'products' => [], 'services' => []];
        foreach (CarbonPeriod::create($start, $end) as $date) {
            $dayOrders = $byDate->get($date->toDateString(), collect());
            $daily['labels'][] = $date->translatedFormat('j M');
            $daily['products'][] = (float) $dayOrders->sum(fn ($o) => $o->product_total);
            $daily['services'][] = (float) $dayOrders->sum(fn ($o) => $o->service_total);
        }

        // 2. Produk & layanan terlaris
        $topProducts = $items->whereNotNull('product_id')
            ->groupBy('product_id')
            ->map(fn ($rows) => [
                'name'    => $rows->first()->product->name ?? '-',
                'qty'     => $rows->sum('quantity'),
                'unit'    => $rows->first()->product->unit ?? '',
                'revenue' => (float) $rows->sum('subtotal'),
            ])
            ->sortByDesc('revenue')->take(5)->values();

        $topServices = $items->whereNotNull('print_service_id')
            ->groupBy('print_service_id')
            ->map(fn ($rows) => [
                'name'    => $rows->first()->printService->service_name ?? '-',
                'qty'     => $rows->sum('quantity'),
                'unit'    => $rows->first()->printService->unit_label ?? '',
                'revenue' => (float) $rows->sum('subtotal'),
            ])
            ->sortByDesc('revenue')->take(5)->values();

        // 3. Jam ramai: hari (Senin..Minggu) × jam buka (07.00–21.00)
        $hours = range(7, 21);
        $heatmap = [];
        foreach (range(1, 7) as $dow) { // 1 = Senin (ISO)
            $heatmap[$dow] = array_fill_keys($hours, 0);
        }
        foreach ($orders as $order) {
            $hour = (int) $order->created_at->format('G');
            if (isset($heatmap[$order->created_at->dayOfWeekIso][$hour])) {
                $heatmap[$order->created_at->dayOfWeekIso][$hour]++;
            }
        }
        $heatmapMax = max(1, max(array_map('max', $heatmap)));

        // 4. Cara pesan & ambil
        $split = [
            'pickup'   => $orders->where('delivery_method', 'pickup')->count(),
            'delivery' => $orders->where('delivery_method', 'delivery')->count(),
            'member'   => $orders->whereNotNull('customer_id')->count(),
            'guest'    => $orders->whereNull('customer_id')->count(),
        ];

        return view('admin.statistics.index', compact(
            'days', 'summary', 'daily', 'topProducts', 'topServices', 'hours', 'heatmap', 'heatmapMax', 'split'
        ));
    }
}
