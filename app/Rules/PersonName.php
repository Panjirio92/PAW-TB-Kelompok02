<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Nama orang: hanya huruf (termasuk huruf beraksen), spasi, titik, tanda petik, dan tanda hubung.
 * Contoh lolos: "Rina", "M. Rizky", "Siti Nur'aini", "Anne-Marie".
 * Contoh ditolak: "Budi123", "08123456789", "@@@", "-".
 */
class PersonName implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $value = trim((string) $value);

        if (preg_match('/\d/u', $value)) {
            $fail('Nama tidak boleh berisi angka.');
            return;
        }

        if (! preg_match("/^\p{L}[\p{L}\p{M} .'’-]*$/u", $value)) {
            $fail("Nama hanya boleh berisi huruf, spasi, titik (.), tanda petik ('), dan tanda hubung (-), diawali huruf.");
            return;
        }

        if (preg_match_all('/\p{L}/u', $value) < 2) {
            $fail('Nama minimal 2 huruf.');
        }
    }
}
