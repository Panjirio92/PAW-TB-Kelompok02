<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Smalot\PdfParser\Parser;
use Throwable;
use ZipArchive;

/**
 * Membaca jumlah halaman file unggahan.
 *   PDF      → dihitung akurat (smalot/pdfparser, offline)
 *   JPG/PNG  → 1 halaman
 *   DOCX     → perkiraan dari docProps/app.xml (bisa kosong/basi) → null jika tidak terbaca
 *   DOC      → tidak bisa dibaca → null (pelanggan isi manual)
 */
class PageCounter
{
    public static function count(UploadedFile $file): ?int
    {
        $extension = strtolower($file->getClientOriginalExtension());

        return match ($extension) {
            'pdf'         => self::countPdf($file->getRealPath()),
            'jpg', 'png'  => 1,
            'docx'        => self::countDocx($file->getRealPath()),
            default       => null,
        };
    }

    /** Apakah jumlah halaman dari file ini akurat (tidak perlu diisi pelanggan)? */
    public static function isExact(UploadedFile $file): bool
    {
        return in_array(strtolower($file->getClientOriginalExtension()), ['pdf', 'jpg', 'png'], true);
    }

    public static function countPdf(string $path): ?int
    {
        try {
            $pages = count((new Parser())->parseFile($path)->getPages());
            if ($pages > 0) {
                return $pages;
            }
        } catch (Throwable) {
            // lanjut ke cara cadangan
        }

        // Cadangan: hitung objek "/Type /Page" (bukan "/Pages")
        $content = @file_get_contents($path) ?: '';
        $pages = preg_match_all('/\/Type\s*\/Page(?![a-zA-Z])/', $content);

        return $pages > 0 ? $pages : null;
    }

    public static function countDocx(string $path): ?int
    {
        if (! class_exists(ZipArchive::class)) {
            return null;
        }

        $zip = new ZipArchive();
        // RDONLY: buka tanpa mengubah file (close() pada arsip kosong bisa menghapus file)
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return null;
        }

        $xml = $zip->getFromName('docProps/app.xml') ?: '';
        $zip->close();

        return preg_match('/<Pages>(\d+)<\/Pages>/', $xml, $m) && (int) $m[1] > 0 ? (int) $m[1] : null;
    }
}
