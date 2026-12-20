<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    /**
     * Halaman laporan transaksi (khusus pemilik).
     */
    public function index(Request $request)
    {
        [$filters, $orders, $summary] = $this->buildReport($request);

        return view('admin.reports.index', compact('filters', 'orders', 'summary'));
    }

    /**
     * Export CSV dengan StreamedResponse (tanpa package).
     * Pemisah titik koma (;) agar langsung rapi di Excel berbahasa Indonesia.
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        [$filters, $orders, $summary] = $this->buildReport($request);
        $filename = "laporan-yucopy_{$filters['start_date']}_sd_{$filters['end_date']}.csv";

        return response()->streamDownload(function () use ($orders, $summary) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM agar Excel membaca UTF-8

            fputcsv($out, ['Invoice', 'Tanggal', 'Pelanggan', 'Metode', 'Status', 'Produk ATK', 'Jasa Cetak', 'Ongkir', 'Total'], ';');

            foreach ($orders as $order) {
                fputcsv($out, [
                    $order->invoice_number,
                    $order->created_at->format('d/m/Y H:i'),
                    $order->contact_name . ($order->isGuest() ? ' (tamu)' : ''),
                    $order->delivery_label,
                    $order->status_label,
                    $order->product_total,
                    $order->service_total,
                    (float) $order->shipping_cost,
                    (float) $order->total_amount,
                ], ';');
            }

            fputcsv($out, [], ';');
            fputcsv($out, ['TOTAL', '', '', '', '', $summary['products'], $summary['services'], $summary['shipping'], $summary['total']], ';');

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Export PDF dengan barryvdh/laravel-dompdf.
     */
    public function exportPdf(Request $request)
    {
        [$filters, $orders, $summary] = $this->buildReport($request);

        $pdf = Pdf::loadView('admin.reports.pdf', compact('filters', 'orders', 'summary'))
            ->setPaper('a4', 'landscape');

        return $pdf->download("laporan-yucopy_{$filters['start_date']}_sd_{$filters['end_date']}.pdf");
    }

    /**
     * Query laporan dipakai bersama oleh halaman, CSV, dan PDF.
     * Default: awal bulan ini s/d hari ini.
     */
    private function buildReport(Request $request): array
    {
        $request->validate([
            'start_date' => 'nullable|date',
            'end_date'   => 'nullable|date|after_or_equal:start_date',
            'status'     => 'nullable|in:' . implode(',', array_keys(Order::STATUSES)),
        ], [
            'start_date.date'           => 'Tanggal mulai tidak valid.',
            'end_date.date'             => 'Tanggal akhir tidak valid.',
            'end_date.after_or_equal'   => 'Tanggal akhir harus sama atau setelah tanggal mulai.',
            'status.in'                 => 'Status tidak valid.',
        ]);

        $filters = [
            'start_date' => $request->input('start_date', now()->startOfMonth()->toDateString()),
            'end_date'   => $request->input('end_date', now()->toDateString()),
            'status'     => $request->input('status'),
        ];

        $base = Order::with('customer', 'items')
            ->whereDate('created_at', '>=', $filters['start_date'])
            ->whereDate('created_at', '<=', $filters['end_date']);

        // Pesanan batal tidak masuk omzet; hanya tampil jika difilter "Dibatalkan"
        $orders = (clone $base)
            ->when($filters['status'],
                fn ($q, $status) => $q->where('status', $status),
                fn ($q) => $q->counted())
            ->orderBy('created_at')
            ->get();
        $cancelledCount = (clone $base)->where('status', 'dibatalkan')->count();

        $summary = [
            'count'    => $orders->count(),
            'products' => $orders->sum(fn ($o) => $o->product_total),
            'services' => $orders->sum(fn ($o) => $o->service_total),
            'shipping' => (float) $orders->sum('shipping_cost'),
            'total'    => (float) $orders->sum('total_amount'),
            'cancelled' => $cancelledCount,
        ];

        return [$filters, $orders, $summary];
    }
}
