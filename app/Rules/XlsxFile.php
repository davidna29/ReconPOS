<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use ZipArchive;

/**
 * Validasi file Excel .xlsx berbasis STRUKTUR, bukan MIME.
 *
 * Alasan: sebagian ekspor Coretax menghasilkan arsip ZIP dengan urutan entry
 * berbeda sehingga finfo mendeteksi "application/zip" (bukan MIME xlsx) dan
 * aturan `mimes:xlsx` menolaknya walau file sah. Rule ini memeriksa
 * ekstensi + keberadaan [Content_Types].xml dan xl/workbook.xml.
 */
class XlsxFile implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid()) {
            $fail('File gagal diunggah — silakan pilih ulang.');

            return;
        }

        if (strtolower((string) $value->getClientOriginalExtension()) !== 'xlsx') {
            $fail('File harus berekstensi .xlsx.');

            return;
        }

        $zip = new ZipArchive;
        if ($zip->open($value->getRealPath()) !== true) {
            $fail('File bukan Excel .xlsx yang valid (arsip rusak).');

            return;
        }

        $adaWorkbook = $zip->locateName('xl/workbook.xml') !== false;
        $adaContentTypes = $zip->locateName('[Content_Types].xml') !== false;
        $zip->close();

        if (! $adaWorkbook || ! $adaContentTypes) {
            $fail('File bukan Excel .xlsx yang valid.');
        }
    }
}
