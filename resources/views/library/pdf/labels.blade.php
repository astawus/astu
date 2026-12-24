<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Library copy labels</title>
    <style>
        @page { margin: 22px; }
        * { font-family: DejaVu Sans, sans-serif; }
        body { color: #1f2d3d; font-size: 9px; margin: 0; }
        tr { page-break-inside: avoid; }
        .sheet-header { border-bottom: 2px solid #0f2b46; margin-bottom: 12px; padding-bottom: 6px; }
        .sheet-header h1 { color: #0f2b46; font-size: 15px; margin: 0; }
        .sheet-header .meta { color: #475569; font-size: 8px; margin-top: 3px; }
        table.labels { width: 100%; border-collapse: separate; border-spacing: 8px; margin-bottom: 4px; }
        td.label-cell { width: 50%; border: 1px solid #64748b; padding: 9px; vertical-align: top; }
        .school { color: #475569; font-size: 8px; font-weight: bold; letter-spacing: 0.4px; text-align: center; text-transform: uppercase; }
        .title { color: #0f2b46; font-size: 12px; font-weight: bold; margin: 4px 0 2px; text-align: center; }
        .book-meta { color: #475569; font-size: 8px; text-align: center; }
        table.codes { width: 100%; border-collapse: collapse; margin-top: 7px; }
        table.codes td { text-align: center; vertical-align: middle; }
        td.barcode-cell { width: 70%; }
        td.qr-cell { width: 30%; }
        .barcode-text { font-size: 10px; font-weight: bold; margin-top: 2px; text-align: center; }
        .copy-meta { color: #475569; font-size: 8px; margin-top: 5px; text-align: center; }
        .sheet-header { page-break-inside: avoid; }
    </style>
</head>
<body>
    <div class="sheet-header">
        <h1>{{ $school?->name ?? 'Library' }} - Library copy labels</h1>
        <div class="meta">
            @if ($titleFilter)
                Title: {{ $titleFilter->title }} -
            @endif
            {{ $labels->count() }} label(s) - generated {{ $generatedAt->format('d M Y H:i') }}
        </div>
    </div>

    @foreach ($labels->chunk(2) as $row)
        <table class="labels">
            <tr>
                @foreach ($row as $label)
                    <td class="label-cell">
                        <div class="school">{{ $school?->name ?? 'Library' }}</div>
                        <div class="title">{{ $label['title']?->title ?? 'Unknown title' }}</div>
                        <div class="book-meta">
                            {{ $label['title']?->author ?: 'Unknown author' }}
                            @if ($label['title']?->isbn)
                                - ISBN {{ $label['title']->isbn }}
                            @endif
                        </div>

                        <table class="codes">
                            <tr>
                                <td class="barcode-cell">
                                    {!! $label['barcodeSvg'] !!}
                                    <div class="barcode-text">{{ $label['copy']->barcode }}</div>
                                </td>
                                <td class="qr-cell">
                                    {!! $label['qrSvg'] !!}
                                </td>
                            </tr>
                        </table>

                        <div class="copy-meta">
                            Copy #{{ $label['copy']->id }} - Shelf: {{ $label['copy']->shelf_location ?: '-' }}
                            - Loan period: {{ $label['title']?->loan_days ?? 0 }} day(s)
                        </div>
                    </td>
                @endforeach
                @if ($row->count() === 1)
                    <td class="label-cell"></td>
                @endif
            </tr>
        </table>
    @endforeach
</body>
</html>
