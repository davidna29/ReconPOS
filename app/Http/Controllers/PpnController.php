<?php

namespace App\Http\Controllers;

use App\Exceptions\ImportFileException;
use App\Models\ExportBatch;
use App\Models\PpnMasa;
use App\Models\PpnMasukan;
use App\Models\TokoSetting;
use App\Services\PpnExportService;
use App\Services\PpnMasukanImportService;
use App\Services\PpnMasaService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PpnController extends Controller
{
    public function __construct(
        private PpnMasaService $hitungan,
        private PpnMasukanImportService $impor,
        private PpnExportService $ekspor,
    ) {}

    public function index()
    {
        $masas = PpnMasa::withCount('masukan')
            ->orderByDesc('tahun')->orderByDesc('masa')
            ->paginate(12);

        $riwayat = ExportBatch::where('format', 'PPN')->latest()->limit(10)->get();
        $settings = TokoSetting::utama();

        return view('ppn.index', compact('masas', 'riwayat', 'settings'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'masa' => ['required', 'integer', 'min:1', 'max:12'],
            'tahun' => ['required', 'integer', 'min:2000', 'max:2100'],
        ]);

        $settings = TokoSetting::utama();
        $npwp = preg_replace('/\D/', '', (string) ($settings->npwp ?? ''));
        if (strlen($npwp) !== 16) {
            return back()->with('error', 'NPWP CV di Pengaturan belum 16 digit — isi dulu sebelum membuat masa PPN.');
        }

        $masa = PpnMasa::firstOrCreate(
            ['masa' => $data['masa'], 'tahun' => $data['tahun']],
            [
                'npwp' => $npwp,
                'tarif_ppn' => (int) ($settings->ppn_tarif ?? 12),
                'faktor_num' => (int) ($settings->ppn_faktor_num ?? 11),
                'faktor_den' => (int) ($settings->ppn_faktor_den ?? 12),
                'kompensasi_awal' => $this->hitungan->saranKompensasi((int) $data['masa'], (int) $data['tahun']),
            ]
        );

        $this->hitungan->hitungUlang($masa);

        return redirect()->route('ppn.show', $masa)->with('success', 'Masa PPN '.$masa->label().' siap.');
    }

    public function show(PpnMasa $ppnMasa)
    {
        $this->hitungan->hitungUlang($ppnMasa);

        $masukan = $ppnMasa->masukan()->orderByDesc('tanggal_faktur')->orderByDesc('id')->paginate(25);
        $tidakKredit = $ppnMasa->masukan()->where('status_faktur', '!=', 'APPROVED')->count();
        $riwayat = ExportBatch::where('format', 'PPN')
            ->where('filter_bulan', sprintf('%04d-%02d', $ppnMasa->tahun, $ppnMasa->masa))
            ->latest()->limit(10)->get();

        return view('ppn.show', ['masa' => $ppnMasa, 'masukan' => $masukan, 'riwayat' => $riwayat, 'tidakKredit' => $tidakKredit]);
    }

    public function update(Request $request, PpnMasa $ppnMasa)
    {
        $data = $request->validate([
            'bruto_override' => ['nullable', 'integer', 'min:0'],
            'kompensasi_awal' => ['nullable', 'integer', 'min:0'],
            'tanggal_penjualan' => ['nullable', 'date'],
            'serial_no' => ['nullable', 'string', 'max:40'],
            'info' => ['nullable', 'string', 'max:50'],
            'ntpn' => ['nullable', 'string', 'max:30'],
            'tanggal_bayar' => ['nullable', 'date'],
            'tanggal_lapor' => ['nullable', 'date'],
            'status' => ['nullable', 'in:draft,final'],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'bukti_terima_url' => ['nullable', 'url', 'max:1000'],
            'bukti_bayar_url' => ['nullable', 'url', 'max:1000'],
        ]);

        $ppnMasa->update([
            'bruto_override' => $request->filled('bruto_override') ? (int) $data['bruto_override'] : null,
            'kompensasi_awal' => (int) ($data['kompensasi_awal'] ?? 0),
            'tanggal_penjualan' => $data['tanggal_penjualan'] ?? null,
            'serial_no' => $data['serial_no'] ?? null,
            'info' => $data['info'] ?? 'ok',
            'ntpn' => $data['ntpn'] ?? null,
            'tanggal_bayar' => $data['tanggal_bayar'] ?? null,
            'tanggal_lapor' => $data['tanggal_lapor'] ?? null,
            'status' => $data['status'] ?? 'draft',
            'catatan' => $data['catatan'] ?? null,
            'bukti_terima_url' => $data['bukti_terima_url'] ?? null,
            'bukti_bayar_url' => $data['bukti_bayar_url'] ?? null,
        ]);

        $this->hitungan->hitungUlang($ppnMasa);

        return back()->with('success', 'Masa PPN '.$ppnMasa->label().' diperbarui.');
    }

    public function destroy(PpnMasa $ppnMasa)
    {
        $label = $ppnMasa->label();
        $ppnMasa->delete();

        return redirect()->route('ppn.index')->with('success', 'Masa PPN '.$label.' dihapus.');
    }

    public function importMasukan(Request $request, PpnMasa $ppnMasa)
    {
        $request->validate(['file' => ['required', 'file', 'max:10240', new \App\Rules\XlsxFile]]);

        try {
            $hasil = $this->impor->import($ppnMasa, $request->file('file')->getRealPath());
            $this->hitungan->hitungUlang($ppnMasa);

            return redirect()->route('ppn.show', $ppnMasa)
                ->with('success', 'Impor PPN masukan: '.$hasil['dibuat'].' baru, '.$hasil['diupdate'].' diperbarui, '.$hasil['dilewati'].' baris rekap dilewati.');
        } catch (ImportFileException $e) {
            return back()->with('import_errors', [
                'judul' => 'Impor PPN masukan gagal divalidasi',
                'ringkasan' => $e->getMessage(),
                'errors' => $e->getErrors(),
            ]);
        } catch (\Throwable $e) {
            Log::error('Impor PPN masukan gagal', ['error' => $e->getMessage()]);

            return back()->with('import_errors', [
                'judul' => 'Gagal membaca file Excel',
                'ringkasan' => 'Terjadi kesalahan membaca file — detail ada di storage/logs/laravel.log.',
                'errors' => [],
            ]);
        }
    }

    public function destroyMasukan(PpnMasa $ppnMasa, PpnMasukan $masukan)
    {
        abort_unless($masukan->ppn_masa_id === $ppnMasa->id, 404);
        $masukan->delete();
        $this->hitungan->hitungUlang($ppnMasa);

        return back()->with('success', 'Faktur masukan dihapus. Total SPT dihitung ulang.');
    }

    public function export(PpnMasa $ppnMasa)
    {
        $this->hitungan->hitungUlang($ppnMasa);
        $hasil = $this->ekspor->export($ppnMasa);

        if (! $hasil['ok']) {
            return back()->with('import_errors', [
                'judul' => 'Export PPN gagal',
                'ringkasan' => 'Pre-validasi gagal, file tidak dihasilkan.',
                'errors' => $hasil['errors'],
            ]);
        }

        return redirect()->route('ppn.show', $ppnMasa)
            ->with('success', 'Excel Induk + XML retail masa '.$ppnMasa->label().' berhasil dibuat. Unduh di Riwayat Export.');
    }

    public function pdf(PpnMasa $ppnMasa)
    {
        $this->hitungan->hitungUlang($ppnMasa);
        $masukan = $ppnMasa->masukan()->orderBy('tanggal_faktur')->get();
        $pdf = Pdf::loadView('ppn.pdf', ['masa' => $ppnMasa, 'masukan' => $masukan])
            ->setPaper('a4', 'portrait');

        $nama = sprintf('rekap-ppn-%04d-%02d.pdf', $ppnMasa->tahun, $ppnMasa->masa);

        return $pdf->download($nama);
    }
}
