<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Laporan Kas {{ $periodLabel }}</title>
    <style>
        @page { margin: 34pt 32pt 38pt; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 9px; color: #0f172a; }
        h1 { margin: 0 0 4px; font-size: 18px; color: #047857; }
        h2 { margin: 0 0 3px; font-size: 13px; }
        p { margin: 0 0 8px; }
        .muted { color: #64748b; }
        .brand { border-bottom: 2px solid #047857; margin-bottom: 13px; padding-bottom: 8px; }
        .summary { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        .summary td { width: 25%; border: 1px solid #e2e8f0; padding: 9px 6px; vertical-align: top; }
        .amount { margin-top: 5px; font-size: 12px; font-weight: bold; }
        .income { color: #047857; }
        .expense { color: #dc2626; }
        table.transactions { width: 100%; table-layout: fixed; border-collapse: collapse; }
        .transactions th { background: #047857; color: white; padding: 7px 4px; text-align: left; }
        .transactions td { padding: 7px 4px; border-bottom: 1px solid #e2e8f0; vertical-align: top; word-wrap: break-word; }
        .transactions tbody tr:nth-child(even) { background: #f8fafc; }
        .transactions .money { text-align: right; }
        .transactions thead { display: table-header-group; }
        .transactions tr { page-break-inside: avoid; }
        .total { font-weight: bold; background: #ecfdf5; }
        .footnote { font-size: 8px; color: #64748b; margin-top: 12px; }
    </style>
</head>
<body>
@php
    $rupiah=fn ($n)=>($n<0?'−':'').'Rp '.number_format(abs($n),0,',','.');
    $dateLabel=fn ($date)=>\Illuminate\Support\Carbon::parse($date)->locale('id')->translatedFormat('d M Y');
@endphp
<div class="brand">
    <h1>KasKita</h1>
    <h2>Laporan Keuangan Bulanan — {{ $periodLabel }}</h2>
    <p class="muted">Disusun oleh {{ $author }} (Bendahara) • Dibuat {{ $generatedAt }}</p>
</div>
<table class="summary">
    <tr>
        <td><span class="muted">Saldo Awal</span><div class="amount">{{ $rupiah($opening) }}</div></td>
        <td><span class="muted">Total Pemasukan</span><div class="amount income">{{ $rupiah($income) }}</div></td>
        <td><span class="muted">Total Pengeluaran</span><div class="amount expense">{{ $rupiah($expense) }}</div></td>
        <td><span class="muted">Saldo Akhir</span><div class="amount">{{ $rupiah($closing) }}</div></td>
    </tr>
</table>
<table class="transactions">
    <thead>
        <tr><th style="width: 15%;">Tanggal</th><th style="width: 35%;">Uraian Transaksi</th><th style="width: 16%;">Jenis</th><th class="money" style="width: 17%;">Pemasukan</th><th class="money" style="width: 17%;">Pengeluaran</th></tr>
    </thead>
    <tbody>
        @forelse($transactions as $transaction)
            <tr>
                <td>{{ $dateLabel($transaction['date']) }}</td>
                <td>{{ $transaction['description'] }}</td>
                <td class="{{ $transaction['income']!==null?'income':'expense' }}">{{ $transaction['type'] }}</td>
                <td class="money income">{{ $transaction['income']!==null?$rupiah($transaction['income']):'—' }}</td>
                <td class="money expense">{{ $transaction['expense']!==null?$rupiah($transaction['expense']):'—' }}</td>
            </tr>
        @empty
            <tr><td colspan="5">Tidak ada transaksi pada periode ini.</td></tr>
        @endforelse
        <tr class="total">
            <td colspan="3">Total Transaksi Periode</td>
            <td class="money income">{{ $rupiah($income) }}</td>
            <td class="money expense">{{ $rupiah($expense) }}</td>
        </tr>
    </tbody>
</table>
<p class="footnote">Saldo akhir = saldo awal + pemasukan − pengeluaran. Laporan berisi {{ $transactions->count() }} transaksi berdasarkan tanggal pembayaran dan pengeluaran. Dokumen mencerminkan data saat ekspor.</p>
</body>
</html>
