@extends('layouts.app')

@section('title', 'Bayar Bulk Hutang')

@section('content')
    @include('pembelian.partials.nav-tabs')
    <div class="page-head animate-rise">
        <div>
            <h2 class="page-head-title">Bayar Bulk Hutang</h2>
            <p class="page-head-subtitle">Bayar banyak invoice satu supplier sekaligus — dialokasikan otomatis dari yang <strong>terlama</strong>, pratinjau dulu sebelum tercatat.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('beban-hutang.index') }}" class="btn btn-secondary btn-sm">
                <span class="material-symbols-outlined text-[16px]" aria-hidden="true">account_balance</span> Beban Hutang per Cabang
            </a>
        </div>
    </div>

    <div class="card animate-rise p-4" style="--rise-delay:.06s">
        <h3 class="mb-3 flex items-center gap-2 text-headline-sm text-on-surface">
            <span class="material-symbols-outlined text-[18px] text-secondary" aria-hidden="true">payments</span>
            Form Pembayaran Bulk
        </h3>
        <form method="POST" action="{{ route('pembelian.bayar-bulk.preview') }}" class="flex flex-wrap items-end gap-3">
            @csrf
            <div>
                <label class="label">Supplier <span class="text-danger-red">*</span></label>
                <x-combobox name="supplier_id" required placeholder="Cari supplier…" emptyText="Supplier tidak ditemukan" class="w-full md:w-56">
                    <option value="">-- Pilih Supplier --</option>
                    @foreach ($suppliers as $s)
                        <option value="{{ $s->id }}" @selected((string) old('supplier_id', request('supplier')) === (string) $s->id)>{{ $s->nama }}</option>
                    @endforeach
                </x-combobox>
                @error('supplier_id')<span class="hint text-danger-red">{{ $message }}</span>@enderror
            </div>
            <div>
                <label class="label">Cabang Beban (opsional)</label>
                <x-combobox name="cabang" placeholder="Semua cabang" emptyText="Cabang tidak ditemukan" class="w-full md:w-56">
                    <option value="">Semua cabang</option>
                    @foreach ($daftarCabang as $cb)
                        <option value="{{ $cb }}" @selected((string) old('cabang', request('cabang')) === (string) $cb)>{{ $cb }}</option>
                    @endforeach
                </x-combobox>
                <span class="hint">Kosongkan = alokasi ke semua faktur supplier (perilaku lama).</span>
            </div>
            <div>
                <label class="label text-danger-red">Nominal Bayar (Rp) <span class="text-danger-red">*</span></label>
                <input type="number" name="nominal" min="1" step="1" required value="{{ old('nominal') }}" class="input mono w-44 text-right @error('nominal') input-error @enderror" placeholder="1500000">
                @error('nominal')<span class="hint text-danger-red">{{ $message }}</span>@enderror
            </div>
            <div>
                <label class="label">Tanggal Bayar <span class="text-danger-red">*</span></label>
                <input type="date" name="tanggal_bayar" value="{{ old('tanggal_bayar', now()->format('Y-m-d')) }}" required class="input">
            </div>
            <div class="min-w-52 flex-1">
                <label class="label">Link Bukti Transfer (opsional)</label>
                <input type="url" name="bukti_url" maxlength="1000" value="{{ old('bukti_url') }}" placeholder="https://drive.google.com/..." class="input @error('bukti_url') input-error @enderror">
                @error('bukti_url')<span class="hint text-danger-red">{{ $message }}</span>@enderror
            </div>
            <div class="min-w-52 flex-1">
                <label class="label">Catatan (opsional)</label>
                <input type="text" name="catatan" maxlength="255" value="{{ old('catatan') }}" placeholder="mis. transfer BCA" class="input">
            </div>
            <button class="btn btn-success shadow-sm"><span class="material-symbols-outlined text-[18px]" aria-hidden="true">preview</span> Pratinjau Alokasi</button>
        </form>
        <p class="hint mt-2">Mencakup <strong>semua</strong> invoice belum lunas supplier tsb — dialokasikan otomatis dari yang <strong>terlama</strong>. Isi <strong>Cabang Beban</strong> utk membatasi ke faktur satu cabang saja. Kelebihan di atas total = kembalian (tidak dicatat).</p>
    </div>

    <div class="card animate-rise overflow-hidden" style="--rise-delay:.12s">
        <div class="border-b border-outline-variant bg-slate-50 px-4 py-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <span class="material-symbols-outlined text-[18px] text-secondary" aria-hidden="true">history</span>
                    <h3 class="text-headline-sm text-on-surface">Riwayat Bayar Bulk</h3>
                    @if ($adaFilter ?? false)
                        <span class="badge badge-slate">{{ $riwayat->total() }} hasil</span>
                    @endif
                </div>
                <form method="GET" action="{{ route('pembelian.bayar-bulk.index') }}" class="flex flex-wrap items-center gap-2 min-w-0">
                    <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari supplier / cabang / catatan..." aria-label="Cari riwayat bayar bulk" class="input w-56 py-1.5 text-[13px]">
                    <x-combobox name="cabang" aria-label="Filter cabang" placeholder="Semua cabang" emptyText="Cabang tidak ditemukan" class="w-40 md:w-44" inputClass="py-1.5 text-[13px]">
                        <option value="">Semua cabang</option>
                        @foreach ($daftarCabang as $cb)
                            <option value="{{ $cb }}" @selected((string) request('cabang') === (string) $cb)>{{ $cb }}</option>
                        @endforeach
                    </x-combobox>
                    <input type="date" name="dari" value="{{ request('dari') }}" aria-label="Dari tanggal bayar" title="Dari tanggal bayar" class="input w-auto py-1.5 text-[13px]">
                    <input type="date" name="sampai" value="{{ request('sampai') }}" aria-label="Sampai tanggal bayar" title="Sampai tanggal bayar" class="input w-auto py-1.5 text-[13px]">
                    <select name="entries" aria-label="Jumlah entri per halaman" class="input w-auto py-1.5 text-[13px]" onchange="this.form.submit()">
                        @foreach ([10, 25, 50, 100] as $n)
                            <option value="{{ $n }}" @selected((int) request('entries', 10) === $n)>{{ $n }} entri</option>
                        @endforeach
                    </select>
                    <button class="btn btn-secondary btn-sm">Cari</button>
                    @if ($adaFilter ?? false)
                        <a href="{{ route('pembelian.bayar-bulk.index') }}" class="btn btn-secondary btn-sm">Reset</a>
                    @endif
                </form>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="tbl tbl-cards">
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Tanggal Bayar</th>
                        <th>Supplier</th>
                        <th>Cabang</th>
                        <th class="text-right">Dialokasikan</th>
                        <th class="text-right">Kembalian</th>
                        <th class="text-center">Invoice</th>
                        <th>Bukti</th>
                        <th class="text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="rise-rows">
                    @forelse ($riwayat as $i => $h)
                        <tr>
                            <td data-label="No" class="text-secondary">{{ $riwayat->firstItem() + $i }}</td>
                            <td data-label="Tanggal Bayar">{{ $h->tanggal_bayar->format('d/m/Y') }}</td>
                            <td data-label="Supplier" class="font-medium">{{ $h->supplier?->nama }}</td>
                            <td data-label="Cabang">{{ $h->cabang ?? '-' }}</td>
                            <td data-label="Dialokasikan" class="mono text-right font-bold text-lunas-green">{{ rupiah($h->dialokasi) }}</td>
                            <td data-label="Kembalian" class="mono text-right">{{ (int) $h->kembalian > 0 ? rupiah($h->kembalian) : '-' }}</td>
                            <td data-label="Invoice" class="mono text-center">{{ (int) $h->baris_aktif }} invoice</td>
                            <td data-label="Bukti">
                                @if ($h->bukti_url)
                                    <a href="{{ $h->bukti_url }}" target="_blank" rel="noopener" class="btn btn-secondary btn-sm" title="{{ $h->bukti_url }}">
                                        <span class="material-symbols-outlined text-[16px]" aria-hidden="true">open_in_new</span> Bukti
                                    </a>
                                @else
                                    <span class="text-secondary">-</span>
                                @endif
                            </td>
                            <td data-label="Aksi" class="text-right">
                                <form method="POST" action="{{ route('pembelian.bayar-bulk.cancel', $h->uuid) }}"
                                    onsubmit="return confirm('Batalkan bulk {{ uang($h->dialokasi) }} ke {{ $h->supplier?->nama }}? Semua pembayaran satu paket ini dikembalikan & riwayatnya hilang.');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-secondary btn-sm" title="Batalkan bulk ini">
                                        <span class="material-symbols-outlined text-[16px]" aria-hidden="true">restart_alt</span> Batalkan
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="py-10 text-center text-secondary">{{ ($adaFilter ?? false) ? 'Tidak ada pembayaran bulk yang cocok dengan pencarian.' : 'Belum ada pembayaran bulk.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-outline-variant p-3">
            {{ $riwayat->links() }}
        </div>
    </div>
@endsection
