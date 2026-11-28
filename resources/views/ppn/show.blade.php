@extends('layouts.app')

@section('title', 'PPN ' . $masa->label())

@section('content')
    <div class="page-head animate-rise">
        <div>
            <h2 class="page-head-title">PPN {{ $masa->label() }}</h2>
            <p class="page-head-subtitle">
                Tarif {{ $masa->tarif_ppn }}% · DPP nilai lain {{ $masa->faktor_num }}/{{ $masa->faktor_den }} · NPWP {{ $masa->npwp }}
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('ppn.index') }}" class="btn btn-secondary btn-sm">← Daftar Masa</a>
            <a href="{{ route('ppn.pdf', $masa) }}" class="btn btn-secondary btn-sm">
                <span class="material-symbols-outlined text-[16px]" aria-hidden="true">picture_as_pdf</span> Rekap PDF
            </a>
            <form method="POST" action="{{ route('ppn.export', $masa) }}">
                @csrf
                <button class="btn btn-success btn-sm" data-confirm="Tarik Excel Induk + XML retail masa {{ $masa->label() }}?">
                    <span class="material-symbols-outlined text-[16px]" aria-hidden="true">download</span> Tarik Excel + XML
                </button>
            </form>
        </div>
    </div>

    {{-- Ringkasan SPT --}}
    @php($kb = (int) $masa->kurang_lebih)
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="card-pad">
            <p class="text-label-caps text-secondary">Bruto Penjualan</p>
            <p class="mono text-headline-sm">{{ number_format($masa->bruto, 0, ',', '.') }}</p>
            <p class="hint">{{ $masa->bruto_override !== null ? 'override manual' : 'dari penjualan aplikasi' }}</p>
        </div>
        <div class="card-pad">
            <p class="text-label-caps text-secondary">PPN Keluaran</p>
            <p class="mono text-headline-sm">{{ number_format($masa->ppn_keluaran, 0, ',', '.') }}</p>
            <p class="hint">DPP {{ number_format($masa->dpp_keluaran, 0, ',', '.') }} · DNL {{ number_format($masa->dpp_nilai_lain_keluaran, 0, ',', '.') }}</p>
        </div>
        <div class="card-pad">
            <p class="text-label-caps text-secondary">PPN Masukan</p>
            <p class="mono text-headline-sm">{{ number_format($masa->ppn_masukan, 0, ',', '.') }}</p>
            <p class="hint">Kompensasi awal {{ number_format($masa->kompensasi_awal, 0, ',', '.') }}</p>
        </div>
        <div class="card-pad">
            <p class="text-label-caps text-secondary">PPh {{ $kb >= 0 ? 'Kurang Bayar' : 'Lebih Bayar' }}</p>
            <p class="mono text-headline-sm {{ $kb >= 0 ? 'text-danger-red' : 'text-lunas-green' }}">{{ number_format(abs($kb), 0, ',', '.') }}</p>
            <p class="hint">{{ $kb >= 0 ? 'disetor ke kas negara' : 'dikompensasi ke masa berikutnya' }}</p>
        </div>
    </div>

    @if (($tidakKredit ?? 0) > 0)
        <div class="card mt-4 border border-amber-300 bg-amber-50 p-4 text-body-sm text-amber-900">
            {{ $tidakKredit }} faktur berstatus selain APPROVED (mis. CANCELED). Faktur tersebut
            <strong>tidak</strong> dihitung sebagai PPN masukan yang dapat dikreditkan.
        </div>
    @endif

    <div class="mt-4 grid grid-cols-1 gap-4 lg:grid-cols-2">
        {{-- Pengaturan masa --}}
        <div class="card-pad">
            <h3 class="mb-3 flex items-center gap-2 text-headline-sm text-on-surface">
                <span class="material-symbols-outlined" aria-hidden="true">tune</span>
                Pengaturan & Status
            </h3>
            <form method="POST" action="{{ route('ppn.update', $masa) }}" class="grid grid-cols-1 gap-3 md:grid-cols-2">
                @csrf
                @method('PUT')
                <div>
                    <label class="label">Bruto override (kosong = dari aplikasi)</label>
                    <input type="number" name="bruto_override" min="0" value="{{ old('bruto_override', $masa->bruto_override) }}" class="input mono" placeholder="{{ $masa->bruto }}">
                </div>
                <div>
                    <label class="label">Kompensasi LB awal</label>
                    <input type="number" name="kompensasi_awal" min="0" value="{{ old('kompensasi_awal', $masa->kompensasi_awal) }}" class="input mono">
                </div>
                <div>
                    <label class="label">Tanggal penjualan (default akhir bulan)</label>
                    <input type="date" name="tanggal_penjualan" value="{{ old('tanggal_penjualan', $masa->tanggal_penjualan?->format('Y-m-d')) }}" class="input">
                </div>
                <div>
                    <label class="label">Serial No (default INV-{{ $masa->masa }}-{{ $masa->tahun }})</label>
                    <input type="text" name="serial_no" maxlength="40" value="{{ old('serial_no', $masa->serial_no) }}" class="input mono">
                </div>
                <div>
                    <label class="label">Info XML</label>
                    <input type="text" name="info" maxlength="50" value="{{ old('info', $masa->info ?? 'ok') }}" class="input mono">
                </div>
                <div>
                    <label class="label">NTPN</label>
                    <input type="text" name="ntpn" maxlength="30" value="{{ old('ntpn', $masa->ntpn) }}" class="input mono">
                </div>
                <div>
                    <label class="label">Tanggal bayar</label>
                    <input type="date" name="tanggal_bayar" value="{{ old('tanggal_bayar', $masa->tanggal_bayar?->format('Y-m-d')) }}" class="input">
                </div>
                <div>
                    <label class="label">Tanggal lapor</label>
                    <input type="date" name="tanggal_lapor" value="{{ old('tanggal_lapor', $masa->tanggal_lapor?->format('Y-m-d')) }}" class="input">
                </div>
                <div>
                    <label class="label">Status</label>
                    <select name="status" class="input">
                        <option value="draft" @selected(old('status', $masa->status) === 'draft')>draft</option>
                        <option value="final" @selected(old('status', $masa->status) === 'final')>final</option>
                    </select>
                </div>
                <div class="md:col-span-2">
                    <label class="label">Bukti Tanda Terima Coretax (link)</label>
                    <div class="flex items-center gap-2">
                        <input type="url" name="bukti_terima_url" maxlength="1000" value="{{ old('bukti_terima_url', $masa->bukti_terima_url) }}" placeholder="https://drive.google.com/..." class="input">
                        @if ($masa->bukti_terima_url)
                            <a href="{{ $masa->bukti_terima_url }}" target="_blank" rel="noopener" class="btn btn-secondary btn-sm shrink-0">Buka</a>
                        @endif
                    </div>
                </div>
                <div class="md:col-span-2">
                    <label class="label">Bukti Bayar (link)</label>
                    <div class="flex items-center gap-2">
                        <input type="url" name="bukti_bayar_url" maxlength="1000" value="{{ old('bukti_bayar_url', $masa->bukti_bayar_url) }}" placeholder="https://drive.google.com/..." class="input">
                        @if ($masa->bukti_bayar_url)
                            <a href="{{ $masa->bukti_bayar_url }}" target="_blank" rel="noopener" class="btn btn-secondary btn-sm shrink-0">Buka</a>
                        @endif
                    </div>
                </div>
                <div class="md:col-span-2">
                    <label class="label">Catatan</label>
                    <textarea name="catatan" rows="2" class="input">{{ old('catatan', $masa->catatan) }}</textarea>
                </div>
                <div class="md:col-span-2">
                    <button class="btn btn-primary shadow-sm">
                        <span class="material-symbols-outlined text-[18px]" aria-hidden="true">save</span> Simpan & Hitung Ulang
                    </button>
                </div>
            </form>
        </div>

        {{-- Impor masukan --}}
        <div class="card-pad">
            <h3 class="mb-3 flex items-center gap-2 text-headline-sm text-on-surface">
                <span class="material-symbols-outlined" aria-hidden="true">upload_file</span>
                Impor PPN Masukan (Coretax)
            </h3>
            <p class="mb-3 text-body-sm text-secondary">
                Unggah <span class="mono">data_export_*.xlsx</span> hasil unduh Coretax (sheet <span class="mono">data</span>).
                Baris rekap otomatis diabaikan; faktur yang sama akan diperbarui, bukan digandakan.
            </p>
            <form method="POST" action="{{ route('ppn.masukan.import', $masa) }}" enctype="multipart/form-data" class="flex flex-col gap-2">
                @csrf
                <div class="flex items-center gap-2 min-w-0">
                    <label class="btn btn-secondary btn-sm shrink-0 cursor-pointer">
                        <span class="material-symbols-outlined text-[16px]" aria-hidden="true">folder_open</span> Pilih File
                        <input type="file" name="file" accept=".xlsx" class="sr-only" required>
                    </label>
                    <span data-filename class="min-w-0 flex-1 truncate text-body-sm text-secondary">Belum ada file dipilih</span>
                </div>
                <button class="btn btn-amber btn-sm self-start">
                    <span class="material-symbols-outlined text-[16px]" aria-hidden="true">upload</span> Impor Faktur Masukan
                </button>
            </form>

            @if ($riwayat->isNotEmpty())
                <div class="mt-4 border-t border-outline-variant pt-3">
                    <p class="mb-2 text-label-caps text-secondary">Riwayat file masa ini</p>
                    @foreach ($riwayat as $b)
                        <div class="mb-2 flex flex-wrap items-center gap-2">
                            @foreach ($b->file_names ?? [] as $i => $f)
                                <a href="{{ route('export.unduh', [$b, $i]) }}" class="btn btn-secondary btn-sm">
                                    <span class="material-symbols-outlined text-[16px]" aria-hidden="true">download</span> {{ $f }}
                                </a>
                            @endforeach
                            <form method="POST" action="{{ route('export.destroy', $b) }}" class="ml-auto"
                                data-confirm="Hapus file export ini? Data SPT tetap ada.">
                                @csrf
                                @method('DELETE')
                                <button class="btn-icon text-danger-red hover:bg-red-50" title="Hapus riwayat">
                                    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">delete</span>
                                </button>
                            </form>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    {{-- Daftar masukan --}}
    <div class="card animate-rise overflow-hidden min-w-0 mt-4">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-outline-variant bg-slate-50 px-3 py-2">
            <h3 class="text-[13px] font-semibold text-on-surface md:text-headline-sm">Faktur Pajak Masukan</h3>
            <span class="mono text-body-sm text-secondary">
                {{ $masukan->total() }} faktur · PPN {{ number_format($masa->ppn_masukan, 0, ',', '.') }}
            </span>
        </div>
        <div class="overflow-x-auto min-w-0 max-w-full">
            <table class="tbl tbl-cards">
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Nomor Faktur</th>
                        <th>Penjual</th>
                        <th>NPWP</th>
                        <th class="text-right">DPP</th>
                        <th class="text-right">DPP Nilai Lain</th>
                        <th class="text-right">PPN</th>
                        <th>Status</th>
                        <th class="text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($masukan as $f)
                        <tr>
                            <td class="mono">{{ $f->tanggal_faktur->format('Y-m-d') }}</td>
                            <td class="mono">{{ $f->nomor_faktur }}</td>
                            <td>{{ $f->nama_penjual }}</td>
                            <td class="mono">{{ $f->npwp_penjual ?? '-' }}</td>
                            <td class="mono text-right">{{ number_format($f->dpp, 0, ',', '.') }}</td>
                            <td class="mono text-right">{{ number_format($f->dpp_nilai_lain, 0, ',', '.') }}</td>
                            <td class="mono text-right">{{ number_format($f->ppn, 0, ',', '.') }}</td>
                            <td>
                                <span class="badge {{ $f->status_faktur === 'APPROVED' ? 'badge-green' : 'badge-amber' }}">{{ $f->status_faktur }}</span>
                            </td>
                            <td class="text-right">
                                <form method="POST" action="{{ route('ppn.masukan.destroy', [$masa, $f]) }}" class="inline" data-confirm="Hapus faktur {{ $f->nomor_faktur }} dari masa ini?">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn-icon text-danger-red hover:bg-red-50" title="Hapus">
                                        <span class="material-symbols-outlined text-[18px]" aria-hidden="true">delete</span>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center text-secondary">Belum ada faktur masukan — impor file Coretax di atas.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($masukan->hasPages())
            <div class="px-3 py-2">{{ $masukan->links() }}</div>
        @endif
    </div>
@endsection
