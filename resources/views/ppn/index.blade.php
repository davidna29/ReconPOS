@extends('layouts.app')

@section('title', 'PPN')

@section('content')
    <div class="page-head animate-rise">
        <div>
            <h2 class="page-head-title">PPN — SPT Masa</h2>
            <p class="page-head-subtitle">
                PPN Keluaran retail (Lampiran I.A.5) + PPN Masukan Coretax · NPWP {{ $settings->npwp ?: 'belum diisi' }}
            </p>
        </div>
    </div>

    @if (strlen(preg_replace('/\D/', '', (string) $settings->npwp)) !== 16)
        <div class="card mb-4 border border-amber-300 bg-amber-50 p-4 text-body-sm text-amber-900">
            NPWP CV di <a href="{{ route('pengaturan.index') }}" class="font-semibold underline">Pengaturan</a> belum 16 digit —
            export akan ditolak sampai NPWP diisi benar.
        </div>
    @endif

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <div class="card-pad">
            <h3 class="mb-3 flex items-center gap-2 text-headline-sm text-on-surface">
                <span class="material-symbols-outlined" aria-hidden="true">calendar_add_on</span>
                Buat / Buka Masa PPN
            </h3>
            <form method="POST" action="{{ route('ppn.store') }}" class="flex flex-col gap-3">
                @csrf
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="label">Masa Pajak (bulan)</label>
                        <select name="masa" class="input" required>
                            @for ($m = 1; $m <= 12; $m++)
                                <option value="{{ $m }}" @selected((int) old('masa', now()->month) === $m)>{{ sprintf('%02d', $m) }}</option>
                            @endfor
                        </select>
                    </div>
                    <div>
                        <label class="label">Tahun Pajak</label>
                        <input type="number" name="tahun" value="{{ old('tahun', now()->year) }}" min="2000" max="2100" required class="input">
                    </div>
                </div>
                <p class="hint">Tarif {{ $settings->ppn_tarif ?? 12 }}% dengan DPP nilai lain {{ $settings->ppn_faktor_num ?? 11 }}/{{ $settings->ppn_faktor_den ?? 12 }} (dari Pengaturan).</p>
                <button class="btn btn-primary self-start shadow-sm">
                    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">folder_open</span> Buka Masa
                </button>
            </form>
        </div>

        <div class="card-pad">
            <h3 class="mb-3 flex items-center gap-2 text-headline-sm text-on-surface">
                <span class="material-symbols-outlined" aria-hidden="true">history</span>
                Riwayat Export PPN
            </h3>
            @forelse ($riwayat as $b)
                <div class="mb-2 flex flex-wrap items-center gap-2 rounded-lg border border-outline-variant p-2">
                    <span class="mono text-body-sm font-semibold">{{ $b->filter_bulan }}</span>
                    @foreach ($b->file_names ?? [] as $i => $f)
                        <a href="{{ route('export.unduh', [$b, $i]) }}" class="btn btn-secondary btn-sm">
                            <span class="material-symbols-outlined text-[16px]" aria-hidden="true">download</span> {{ $f }}
                        </a>
                    @endforeach
                    <form method="POST" action="{{ route('export.destroy', $b) }}" class="ml-auto"
                        data-confirm="Hapus riwayat export {{ $b->filter_bulan }}? Kedua file dihapus permanen (data SPT tetap bisa tarik ulang).">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn-icon text-danger-red hover:bg-red-50" title="Hapus riwayat">
                            <span class="material-symbols-outlined text-[18px]" aria-hidden="true">delete</span>
                        </button>
                    </form>
                </div>
            @empty
                <p class="text-body-sm text-secondary">Belum ada file PPN yang dihasilkan.</p>
            @endforelse
        </div>
    </div>

    <div class="card animate-rise overflow-hidden min-w-0 mt-4">
        <div class="overflow-x-auto min-w-0 max-w-full">
            <table class="tbl tbl-cards">
                <thead>
                    <tr>
                        <th>Masa</th>
                        <th>PPN Keluaran</th>
                        <th>PPN Masukan</th>
                        <th>Kurang/Lebih</th>
                        <th>Faktur</th>
                        <th>Bayar</th>
                        <th>Lapor</th>
                        <th>Bukti</th>
                        <th class="text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($masas as $m)
                        <tr>
                            <td class="mono font-semibold">{{ $m->label() }}</td>
                            <td class="mono text-right">{{ number_format($m->ppn_keluaran, 0, ',', '.') }}</td>
                            <td class="mono text-right">{{ number_format($m->ppn_masukan, 0, ',', '.') }}</td>
                            <td class="mono text-right">
                                {{ number_format(abs($m->kurang_lebih), 0, ',', '.') }}
                                <span class="badge {{ $m->kurang_lebih >= 0 ? 'badge-amber' : 'badge-green' }}">{{ $m->kurang_lebih >= 0 ? 'KB' : 'LB' }}</span>
                            </td>
                            <td>{{ $m->masukan_count }}</td>
                            <td><span class="badge {{ $m->statusBayar() === 'sudah' ? 'badge-green' : 'badge-slate' }}">{{ $m->statusBayar() }}</span></td>
                            <td><span class="badge {{ $m->statusLapor() === 'sudah' ? 'badge-green' : 'badge-slate' }}">{{ $m->statusLapor() }}</span></td>
                            <td>
                                <span class="flex flex-wrap gap-1">
                                    @if ($m->bukti_terima_url)
                                        <a href="{{ $m->bukti_terima_url }}" target="_blank" rel="noopener" class="badge badge-green" title="Bukti tanda terima Coretax">Terima</a>
                                    @endif
                                    @if ($m->bukti_bayar_url)
                                        <a href="{{ $m->bukti_bayar_url }}" target="_blank" rel="noopener" class="badge badge-blue" title="Bukti bayar">Bayar</a>
                                    @endif
                                    @if (! $m->bukti_terima_url && ! $m->bukti_bayar_url)
                                        <span class="text-secondary">—</span>
                                    @endif
                                </span>
                            </td>
                            <td class="text-right">
                                <a href="{{ route('ppn.show', $m) }}" class="btn btn-primary btn-sm">Kelola</a>
                                <form method="POST" action="{{ route('ppn.destroy', $m) }}" class="inline" data-confirm="Hapus masa {{ $m->label() }} beserta faktur masukannya?">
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
                            <td colspan="9" class="text-center text-secondary">Belum ada masa PPN — buat masa bulan berjalan dulu.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($masas->hasPages())
            <div class="px-3 py-2">{{ $masas->links() }}</div>
        @endif
    </div>
@endsection
