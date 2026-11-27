@extends('layouts.print')

@section('title', 'Rekap PPN ' . $masa->label())

@section('content')
    <h2 style="margin:0 0 4px">REKAP PPN MASA {{ $masa->label() }}</h2>
    <p style="margin:0 0 16px;font-size:12px">
        NPWP {{ $masa->npwp }} · Tarif {{ $masa->tarif_ppn }}% · DPP nilai lain {{ $masa->faktor_num }}/{{ $masa->faktor_den }}
    </p>

    <table class="tbl" style="width:100%;margin-bottom:16px">
        <tbody>
            <tr><td>Bruto penjualan</td><td style="text-align:right">{{ number_format($masa->bruto, 0, ',', '.') }}</td></tr>
            <tr><td>DPP</td><td style="text-align:right">{{ number_format($masa->dpp_keluaran, 0, ',', '.') }}</td></tr>
            <tr><td>DPP Nilai Lain</td><td style="text-align:right">{{ number_format($masa->dpp_nilai_lain_keluaran, 0, ',', '.') }}</td></tr>
            <tr><td><strong>PPN Keluaran</strong></td><td style="text-align:right"><strong>{{ number_format($masa->ppn_keluaran, 0, ',', '.') }}</strong></td></tr>
            <tr><td>PPN Masukan</td><td style="text-align:right">{{ number_format($masa->ppn_masukan, 0, ',', '.') }}</td></tr>
            <tr><td>Kompensasi awal</td><td style="text-align:right">{{ number_format($masa->kompensasi_awal, 0, ',', '.') }}</td></tr>
            <tr>
                <td><strong>{{ $masa->kurang_lebih >= 0 ? 'PPN Kurang Bayar' : 'PPN Lebih Bayar' }}</strong></td>
                <td style="text-align:right"><strong>{{ number_format(abs($masa->kurang_lebih), 0, ',', '.') }}</strong></td>
            </tr>
            <tr><td>Pembayaran (NTPN)</td><td style="text-align:right">{{ $masa->ntpn ?: '-' }}{{ $masa->tanggal_bayar ? ' · '.$masa->tanggal_bayar->format('d/m/Y') : '' }}</td></tr>
            <tr><td>Pelaporan</td><td style="text-align:right">{{ $masa->tanggal_lapor ? $masa->tanggal_lapor->format('d/m/Y') : '-' }}</td></tr>
        </tbody>
    </table>

    <h3 style="margin:0 0 6px;font-size:13px">Faktur Pajak Masukan ({{ $masukan->count() }})</h3>
    <table class="tbl" style="width:100%;font-size:10px">
        <thead>
            <tr>
                <th>Tanggal</th>
                <th>Nomor Faktur</th>
                <th>Penjual</th>
                <th style="text-align:right">DPP</th>
                <th style="text-align:right">PPN</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($masukan as $f)
                <tr>
                    <td>{{ $f->tanggal_faktur->format('d/m/Y') }}</td>
                    <td class="mono">{{ $f->nomor_faktur }}</td>
                    <td>{{ $f->nama_penjual }}</td>
                    <td style="text-align:right">{{ number_format($f->dpp, 0, ',', '.') }}</td>
                    <td style="text-align:right">{{ number_format($f->ppn, 0, ',', '.') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endsection
