<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Jam buka toko (config/yucopy.php → hours) & perkiraan waktu jadi.
 */
class StoreHours
{
    public static function isOpenAt(Carbon $time): bool
    {
        [$open, $close] = self::boundsFor($time);

        return ! self::isClosedDay($time) && $time->between($open, $close);
    }

    /** Waktu buka berikutnya (atau sekarang jika sedang buka). */
    public static function nextOpening(Carbon $from): Carbon
    {
        $time = $from->copy();
        for ($i = 0; $i < 8; $i++) {
            [$open, $close] = self::boundsFor($time);
            if (! self::isClosedDay($time)) {
                if ($time->lt($open)) {
                    return $open;
                }
                if ($time->lte($close)) {
                    return $time;
                }
            }
            $time = $time->copy()->addDay()->startOfDay();
        }

        return $from->copy();
    }

    /**
     * Usulan perkiraan jadi: mulai dikerjakan saat toko buka, ditambah lama pengerjaan,
     * dibulatkan ke 15 menit. Jika melewati jam tutup, pindah ke hari buka berikutnya.
     */
    public static function suggestReady(Carbon $from, int $minutes = 120): Carbon
    {
        $start = self::nextOpening($from);
        $ready = $start->copy()->addMinutes($minutes);
        [, $close] = self::boundsFor($start);

        if ($ready->gt($close)) {
            $ready = self::nextOpening($close->copy()->addMinute())->addMinutes($minutes);
        }

        $minute = (int) (ceil($ready->minute / 15) * 15);

        return $ready->setTime($ready->hour, 0)->addMinutes($minute);
    }

    public static function label(): string
    {
        $cfg = config('yucopy.hours');
        $days = ['', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
        $closed = collect($cfg['closed_days'])->map(fn ($d) => $days[$d] ?? '')->filter()->implode(' dan ');

        return 'Buka ' . str_replace(':', '.', $cfg['open']) . '–' . str_replace(':', '.', $cfg['close'])
            . ($closed ? ", tutup hari {$closed}" : ' setiap hari');
    }

    private static function boundsFor(Carbon $day): array
    {
        $cfg = config('yucopy.hours');

        return [
            $day->copy()->setTimeFromTimeString($cfg['open']),
            $day->copy()->setTimeFromTimeString($cfg['close']),
        ];
    }

    private static function isClosedDay(Carbon $day): bool
    {
        return in_array($day->dayOfWeekIso, config('yucopy.hours.closed_days'), true);
    }
}
