<?php

if (! function_exists('rupiah')) {
    /**
     * Format angka menjadi Rupiah. Contoh: rupiah(55000) → "Rp 55.000"
     */
    function rupiah($amount): string
    {
        return 'Rp ' . number_format((float) $amount, 0, ',', '.');
    }
}
