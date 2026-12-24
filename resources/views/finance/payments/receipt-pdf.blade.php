<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Payment receipt · {{ $payment->receipt_number }}</title>
    <style>
        @page { margin: 16px 20px; }
        * { font-family: DejaVu Sans, sans-serif; }
        body { color: #1f2d3d; font-size: 10px; margin: 0; }
        tr { page-break-inside: avoid; }
        .header { border-bottom: 2px solid #0f2b46; padding-bottom: 8px; margin-bottom: 12px; }
        .header h1 { color: #0f2b46; font-size: 16px; margin: 0; }
        .muted { color: #475569; font-size: 9px; }
        table { width: 100%; border-collapse: collapse; }
        .meta td { padding: 3px 0; vertical-align: top; }
        .meta .label { color: #475569; width: 95px; }
        .receipt-box { border: 1px solid #cbd5e1; border-radius: 6px; padding: 10px; margin: 10px 0; }
        .details { margin-top: 8px; }
        .details .label { width: 105px; }
        .amount { font-size: 20px; font-weight: bold; color: #0f2b46; }
        .badge { display: inline-block; padding: 2px 8px; border-radius: 10px; background: #dff5e7; color: #146c43; font-size: 9px; font-weight: bold; }
        .eyebrow { font-size: 12px; font-weight: bold; color: #2563d9; }
        .text-right { text-align: right; }
        .footer { margin-top: 14px; border-top: 1px solid #e3e8f0; padding-top: 8px; font-size: 9px; color: #475569; }
        .signature { margin-top: 22px; width: 45%; border-top: 1px solid #64748b; padding-top: 4px; font-size: 9px; color: #475569; }
        .header, .meta, .receipt-box, .signature, .footer { page-break-inside: avoid; }
    </style>
</head>
<body>
    <div class="header">
        <table>
            <tr>
                <td>
                    <h1>{{ $school?->name ?? 'School' }}</h1>
                    <div class="muted">{{ collect([$school?->address, $school?->city, $school?->region])->filter()->implode(', ') }}@if ($school?->telephone) · Tel: {{ $school->telephone }} @endif</div>
                </td>
                <td class="text-right">
                    <div class="eyebrow">OFFICIAL PAYMENT RECEIPT</div>
                    <div class="muted">Issued {{ $generatedAt->format('d M Y H:i') }}</div>
                </td>
            </tr>
        </table>
    </div>

    <table class="meta">
        <tr>
            <td class="label">Receipt number</td><td><strong>{{ $payment->receipt_number }}</strong></td>
            <td class="label">Status</td><td><span class="badge">VERIFIED</span></td>
        </tr>
        <tr>
            <td class="label">Student</td><td><strong>{{ $student?->fullName() ?? '—' }}</strong> ({{ $student?->student_number }})</td>
            <td class="label">Invoice</td><td>{{ $invoice?->invoice_number ?? '—' }} · {{ ucfirst(str_replace('_', ' ', $invoice?->category ?? '')) }}</td>
        </tr>
    </table>

    <div class="receipt-box">
        <table>
            <tr>
                <td>
                    <div class="muted">Amount received</div>
                    <div class="amount">{{ number_format((float) $payment->amount, 2) }} {{ $invoice?->currency ?? 'ETB' }}</div>
                </td>
                <td class="text-right">
                    <div class="muted">Payment method</div>
                    <div><strong>{{ ucfirst(str_replace('_', ' ', $payment->method)) }}</strong></div>
                </td>
            </tr>
        </table>
        <table class="details">
            <tr><td class="muted label">Payment date</td><td>{{ $payment->paid_at?->format('d M Y H:i') ?? '—' }}</td></tr>
            <tr><td class="muted label">Reference</td><td>{{ $payment->reference ?: '—' }}</td></tr>
            <tr><td class="muted label">Provider txn ID</td><td>{{ $payment->provider_transaction_id ?: '—' }}</td></tr>
            <tr><td class="muted label">Description</td><td>{{ $invoice?->description }}</td></tr>
            <tr><td class="muted label">Invoice balance after</td><td>{{ number_format((float) ($invoice?->balance ?? 0), 2) }} {{ $invoice?->currency ?? 'ETB' }}</td></tr>
            <tr><td class="muted label">Verified by</td><td>{{ $payment->verifier?->name ?? '—' }} {{ $payment->verified_at ? 'on '.$payment->verified_at->format('d M Y H:i') : '' }}</td></tr>
        </table>
    </div>

    <div class="signature">Authorised finance officer signature / school stamp</div>

    <div class="footer">
        This receipt confirms that the payment above was verified by an authorised finance officer in IEMS. It is only valid for a payment whose status is verified. {{ $school?->name }} · {{ $school?->official_email }}
    </div>
</body>
</html>
