<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Laporan harian (shift) untuk staf & pemilik.
 * Fokus operasional: apa yang terjadi hari itu dan berapa uang yang harus disetor.
 * Laporan keuangan per periode + export tetap khusus pemilik (ReportController).
 */
class DailyReportController extends Controller
{
    public function index(Request $request)
    {
        $request->validate([
            'date' => 'nullable|date|before_or_equal:today',
        ], [
            'date.date'            => 'Tanggal tidak valid.',
            'date.before_or_equal' => 'Laporan harian tidak bisa dibuat untuk tanggal yang belum terjadi.',
        ]);

        $date = Carbon::parse($request->input('date', today()->toDateString()));

        // Pesanan yang selesai & dibayar hari itu → dasar setoran kas
        $completed = Order::with('customer', 'staff')
            ->where('status', 'selesai')
            ->whereDate('completed_at', $date)
            ->orderBy('completed_at')
            ->get();

        $cancelled = Order::with('customer', 'staff')
            ->where('status', 'dibatalkan')
            ->whereDate('cancelled_at', $date)
            ->orderBy('cancelled_at')
            ->get();

        $incomingCount = Order::whereDate('created_at', $date)->count();

        // Masih berjalan (dari hari mana pun) → pekerjaan yang dibawa ke shift berikutnya
        $open = Order::with('customer')
            ->whereIn('status', Order::OPEN_STATUSES)
            ->oldest()
            ->get();

        // Uang yang benar-benar diterima hari itu, per metode (pengembalian dana bernilai negatif)
        $payments = Payment::with('order', 'verifier')
            ->where('status', 'diterima')
            ->whereDate('verified_at', $date)
            ->orderBy('verified_at')
            ->get();

        // Pembayaran yang dibatalkan hari itu (salah catat/salah terima) → jejak untuk pemilik
        $voided = Payment::with('order', 'verifier', 'voider')
            ->where('status', 'dibatalkan')
            ->whereDate('voided_at', $date)
            ->orderBy('voided_at')
            ->get();

        $cash = [];
        foreach (array_keys(Payment::METHODS) as $method) {
            $cash[$method] = (float) $payments->where('method', $method)->sum('amount');
        }
        $cash['total'] = array_sum($cash);
        $pendingProofs = Payment::where('status', 'menunggu')->count();

        // Rekap per staf yang menerima uang
        $perStaff = $payments->groupBy(fn ($p) => $p->verifier->name ?? 'Tanpa staf')
            ->map(fn ($rows) => ['count' => $rows->count(), 'total' => (float) $rows->sum('amount')])
            ->sortByDesc('total');

        return view('admin.daily-report', compact('date', 'completed', 'cancelled', 'incomingCount', 'open', 'cash', 'perStaff', 'payments', 'pendingProofs', 'voided'));
    }
}
