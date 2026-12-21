<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $title }}</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'DejaVu Sans', Arial, sans-serif;
            font-size: 10px;
            color: #1e293b;
            padding: 20px;
        }

        .header {
            text-align: center;
            margin-bottom: 20px;
            border-bottom: 2px solid #284034;
            padding-bottom: 12px;
        }

        .header h1 {
            font-size: 16px;
            font-weight: bold;
            color: #1e293b;
            margin-bottom: 4px;
        }

        .header p {
            font-size: 9px;
            color: #64748b;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }

        thead tr {
            background-color: #284034;
            color: #ffffff;
        }

        th {
            padding: 8px 6px;
            text-align: left;
            font-size: 9px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }

        td {
            padding: 7px 6px;
            border-bottom: 1px solid #e2e8f0;
            font-size: 9px;
            vertical-align: top;
        }

        tbody tr:nth-child(even) {
            background-color: #f8fafc;
        }

        .text-right {
            text-align: right;
        }

        .text-center {
            text-align: center;
        }

        .footer {
            margin-top: 20px;
            text-align: right;
            font-size: 8px;
            color: #94a3b8;
        }

        .no-col {
            width: 30px;
            text-align: center;
        }
        .structured-report { table-layout: fixed; }
        .structured-report .no-col { width: 4%; }
        .structured-report th, .structured-report td {
            overflow-wrap: break-word;
            word-wrap: break-word;
            font-size: 8px;
            padding: 7px 4px;
        }
        .status-badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 6px;
            font-size: 7.5px;
            font-weight: bold;
            white-space: nowrap;
            line-height: 1.1;
        }
        .status-aktif {
            background-color: #DCFCE7;
            color: #166534;
        }
        .status-dibatalkan {
            background-color: #FEE2E2;
            color: #B91C1C;
        }
        .status-dikoreksi {
            background-color: #FEF3C7;
            color: #92400E;
        }
        .status-nonaktif {
            background-color: #F1F5F9;
            color: #64748B;
        }
        .status-tersedia {
            background-color: #DCFCE7;
            color: #166534;
        }
        .status-menipis {
            background-color: #FEF3C7;
            color: #92400E;
        }
        .status-habis {
            background-color: #FEE2E2;
            color: #991B1B;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>{{ $title }}</h1>
        <p>Diekspor pada: {{ $exportDate }}</p>
    </div>

    <table class="{{ !empty($columnStyles) ? 'structured-report' : '' }}">
        <thead>
            <tr>
                <th class="no-col">No</th>
                @foreach ($headers as $header)
                    <th class="text-{{ $columnStyles[$loop->index]['align'] ?? 'left' }}" @if(isset($columnStyles[$loop->index])) style="width: {{ $columnStyles[$loop->index]['width'] }}" @endif>{{ $header }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $index => $row)
                <tr>
                    <td class="no-col">{{ $index + 1 }}</td>
                    @foreach ($row as $cell)
                        @php
                            $headerName = $headers[$loop->index] ?? '';
                            $normalizedStatus = strtolower(trim((string) $cell));
                        @endphp
                        <td class="text-{{ $columnStyles[$loop->index]['align'] ?? 'left' }}">
                            @if (in_array($headerName, ['Status', 'Status Stok'], true))
                                <span class="status-badge {{ match ($normalizedStatus) {
                                    'dibatalkan' => 'status-dibatalkan',
                                    'dikoreksi' => 'status-dikoreksi',
                                    'nonaktif' => 'status-nonaktif',
                                    'tersedia' => 'status-tersedia',
                                    'menipis' => 'status-menipis',
                                    'habis', 'anomali saldo' => 'status-habis',
                                    default => 'status-aktif',
                                } }}">{{ $cell }}</span>
                            @else
                                {{ $cell }}
                            @endif
                        </td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ count($headers) + 1 }}" class="text-center" style="padding: 20px;">
                        Tidak ada data untuk ditampilkan.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">
        <p>Total data: {{ count($rows) }} baris &mdash; Sistem Persediaan Barang</p>
    </div>
</body>
</html>
