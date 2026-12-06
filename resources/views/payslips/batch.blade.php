<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Payslips</title>
    <style>
        @page { size: A4 portrait; margin: 8mm 10mm; }
        body { margin: 0; font-family: DejaVu Sans, sans-serif; font-size: 9px; line-height: 1.15; color: #111; }
        .page { page-break-after: always; }
        .page.last { page-break-after: auto; }
        .header { text-align: center; border-bottom: 2px solid #16a34a; padding-bottom: 4px; margin-bottom: 5px; }
        .header img { display: block; margin: 0 auto 3px; }
        .header p { font-size: 9px; margin: 1px 0 0; color: #555; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 3px; }
        .meta td { padding: 1px 4px; font-size: 8.5px; vertical-align: top; }
        .meta td.label { color: #666; width: 18%; }
        .meta td.value { font-weight: bold; width: 32%; }
        .section-title { background: #f3f4f6; font-weight: bold; font-size: 9px; padding: 3px 6px; border-left: 3px solid #16a34a; }
        table.lines { width: 100%; border-collapse: collapse; margin-top: 2px; }
        table.lines th, table.lines td { border: 1px solid #e5e7eb; padding: 1px 4px; font-size: 8.5px; }
        table.lines th { background: #fafafa; text-align: left; }
        table.lines .amt { text-align: right; width: 30%; }
        table.lines .qty { text-align: right; width: 18%; }
        .two-col { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .two-col > tbody > tr > td, .two-col > tr > td { vertical-align: top; padding: 0 3px; width: 50%; }
        .summary { margin-top: 6px; border-top: 2px solid #16a34a; padding-top: 3px; }
        .summary table { width: 100%; border-collapse: collapse; }
        .summary td { padding: 2px 6px; font-size: 10px; }
        .summary td.amt { text-align: right; font-weight: bold; }
        .summary tr.net { background: #ecfdf5; color: #065f46; }
        .summary tr.net td { font-size: 12px; }
        .signature { margin-top: 10px; font-size: 9px; }
        .signature .line { border-top: 1px solid #333; width: 70%; margin: 20px auto 0; padding-top: 2px; text-align: center; }
    </style>
</head>
<body>
    @php
        // Logo: pinakamalaking sukat na kasya sa 180mm x 30mm nang hindi nababanat
        $logoPath = public_path('assets/logo/logo1.png');
        $logo = null;
        if (is_file($logoPath)) {
            [$w, $h] = getimagesize($logoPath);
            $logoWidth = min(180, 30 * $w / $h);
            $logoHeight = $logoWidth * $h / $w;
            $logo = 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath));
        }
    @endphp
    @foreach ($payslips as $payslip)
        <div class="page {{ $loop->last ? 'last' : '' }}">
            <div class="header">
                @if ($logo)
                    <img src="{{ $logo }}" alt="Company logo" style="width: {{ $logoWidth }}mm; height: {{ $logoHeight }}mm;">
                @endif
                <p>Reference No: {{ $payslip['reference_no'] }}</p>
                <p>Cutoff:
                    {{ !empty($period->start_date) ? \Carbon\Carbon::parse($period->start_date)->format('M d, Y') : '' }}
                    @if (!empty($period->start_date) && !empty($period->end_date))
                        to
                    @endif
                    {{ !empty($period->end_date) ? \Carbon\Carbon::parse($period->end_date)->format('M d, Y') : '' }}
                </p>
            </div>

            <table class="meta">
                <tr>
                    <td class="label">Employee</td>
                    <td class="value">{{ $payslip['employee']['name'] ?? '' }}</td>
                    <td class="label">Emp ID</td>
                    <td class="value">{{ $payslip['employee']['emp_id'] ?? '' }}</td>
                </tr>
                <tr>
                    <td class="label">Tax Status</td>
                    <td class="value">{{ $payslip['employee']['tax_status'] ?? '' }}</td>
                    <td class="label">Account No</td>
                    <td class="value">{{ $payslip['employee']['account_no'] ?? '' }}</td>
                </tr>
                <tr>
                    <td class="label">SSS No</td>
                    <td class="value">{{ $payslip['employee']['sss_no'] ?? '' }}</td>
                    <td class="label">PhilHealth No</td>
                    <td class="value">{{ $payslip['employee']['philhealth_no'] ?? '' }}</td>
                </tr>
                <tr>
                    <td class="label">Pag-IBIG No</td>
                    <td class="value">{{ $payslip['employee']['pagibig_no'] ?? '' }}</td>
                    <td class="label">TIN</td>
                    <td class="value">{{ $payslip['employee']['tin_no'] ?? '' }}</td>
                </tr>
                <tr>
                    <td class="label">Daily Rate</td>
                    <td class="value">{{ number_format($payslip['rates']['daily'] ?? 0, 2) }}</td>
                    <td class="label"></td>
                    <td class="value"></td>
                </tr>
            </table>

            <table class="two-col">
                <tr>
                    <td>
                        <div class="section-title">EARNINGS</div>
                        <table class="lines">
                            <thead>
                                <tr><th>Description</th><th class="qty">Qty</th><th class="amt">Amount</th></tr>
                            </thead>
                            <tbody>
                                @forelse ($payslip['earnings'] as $line)
                                    <tr>
                                        <td>{{ $line['label'] }}</td>
                                        <td class="qty">{{ $line['qty'] !== null ? number_format($line['qty'], 2) : '' }}</td>
                                        <td class="amt">{{ number_format($line['amount'], 2) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3">No earnings</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </td>
                    <td>
                        <div class="section-title">DEDUCTIONS</div>
                        <table class="lines">
                            <thead>
                                <tr><th>Description</th><th class="amt">Amount</th></tr>
                            </thead>
                            <tbody>
                                @forelse ($payslip['deductions'] as $line)
                                    <tr>
                                        <td>{{ $line['label'] }}</td>
                                        <td class="amt">{{ number_format($line['amount'], 2) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="2">No deductions</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </td>
                </tr>
            </table>

            <div class="summary">
                <table>
                    <tr>
                        <td>Gross Pay</td>
                        <td class="amt">{{ number_format($payslip['summary']['gross_pay'], 2) }}</td>
                    </tr>
                    <tr>
                        <td>Total Deductions</td>
                        <td class="amt">{{ number_format($payslip['summary']['total_deductions'], 2) }}</td>
                    </tr>
                    <tr class="net">
                        <td><strong>NET PAY</strong></td>
                        <td class="amt"><strong>{{ number_format($payslip['summary']['net_pay'], 2) }}</strong></td>
                    </tr>
                </table>
            </div>

            <div class="signature">
                <table style="width:100%; border-collapse:collapse;">
                    <tr>
                        <td style="width:50%;">
                            <div class="line">Employee Signature</div>
                        </td>
                        <td style="width:50%;">
                            <div class="line">Authorized Signatory</div>
                        </td>
                    </tr>
                </table>
            </div>
        </div>
    @endforeach
</body>
</html>