<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('app.receipt.title') }} {{ $receiptNumber }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: "Segoe UI", Tahoma, sans-serif; margin: 0; padding: 24px; color: #1d1d1f; background: #f6f6f4; }
        .sheet { max-width: 720px; margin: 0 auto; background: #fff; padding: 28px; border-radius: 12px; }
        header { display: flex; gap: 16px; align-items: center; border-bottom: 2px solid #C9452F; padding-bottom: 14px; margin-bottom: 18px; }
        header img { height: 56px; width: auto; }
        h1 { font-size: 18px; margin: 0; }
        .muted { color: #6b6b70; font-size: 13px; }
        table { width: 100%; border-collapse: collapse; margin: 14px 0; font-size: 14px; }
        th, td { text-align: right; padding: 7px 6px; border-bottom: 1px solid #eee; }
        th { color: #6b6b70; font-weight: 600; font-size: 13px; }
        .num { font-variant-numeric: tabular-nums; direction: ltr; text-align: left; }
        .totals td { border: none; padding: 4px 6px; }
        .totals .label { color: #6b6b70; }
        .due { font-size: 18px; font-weight: 700; }
        .paid { color: #1d7a3c; }
        .owing { color: #b3261e; }
        footer { margin-top: 18px; border-top: 1px solid #eee; padding-top: 10px; font-size: 12px; color: #6b6b70; }
        .actions { max-width: 720px; margin: 0 auto 14px; display: flex; gap: 10px; justify-content: flex-end; }
        .btn { padding: 8px 14px; border-radius: 8px; border: 1px solid #C9452F; background: #C9452F; color: #fff; cursor: pointer; font: inherit; text-decoration: none; }
        .btn.secondary { background: #fff; color: #C9452F; }
        @media print {
            body { background: #fff; padding: 0; }
            .sheet { box-shadow: none; border-radius: 0; padding: 0; max-width: none; }
            .actions { display: none; }
        }
    </style>
</head>
<body>
<div class="actions">
    <button class="btn" type="button" onclick="window.print()">{{ __('app.receipt.print') }}</button>
    <a class="btn secondary" href="{{ url()->previous() }}">{{ __('app.receipt.back') }}</a>
</div>

<div class="sheet">
    <header>
        @if ($logoUrl !== null)
            <img src="{{ $logoUrl }}" alt="">
        @endif
        <div>
            <h1>{{ $providerName }}</h1>
            <div class="muted">{{ $branchName }}@if ($branchCity !== null) — {{ $branchCity }}@endif</div>
        </div>
    </header>

    <table>
        <tr><th>{{ __('app.receipt.number') }}</th><td class="num"><span class="code">{{ $receiptNumber }}</span></td></tr>
        <tr><th>{{ __('app.receipt.booking') }}</th><td class="num"><span class="code">{{ $bookingReference }}</span></td></tr>
        <tr><th>{{ __('app.receipt.patient') }}</th><td>{{ $patientName ?? '—' }}</td></tr>
        <tr><th>{{ __('app.receipt.doctor') }}</th><td>{{ $doctorName ?? '—' }}</td></tr>
        <tr><th>{{ __('app.receipt.service') }}</th><td>{{ $serviceName ?? '—' }}</td></tr>
        <tr><th>{{ __('app.receipt.visit_time') }}</th><td class="num">{{ $startsAt }}</td></tr>
        <tr><th>{{ __('app.receipt.method') }}</th><td>{{ __('app.payment_method.'.$method) }}</td></tr>
    </table>

    <table class="totals">
        @if ($discount > 0)
            <tr><td class="label">{{ __('app.receipt.before_discount') }}</td><td class="num">{{ number_format($originalAmount / 100, 2) }} {{ $currency }}</td></tr>
            <tr><td class="label">{{ __('app.receipt.discount') }}{{ $offerLabel === null ? '' : ' — '.$offerLabel }}</td><td class="num">-{{ number_format($discount / 100, 2) }} {{ $currency }}</td></tr>
        @endif
        <tr><td class="label">{{ __('app.receipt.amount') }}</td><td class="num">{{ number_format($amount / 100, 2) }} {{ $currency }}</td></tr>
        <tr><td class="label">{{ __('app.receipt.paid') }}</td><td class="num paid">{{ number_format($paid / 100, 2) }} {{ $currency }}</td></tr>
        @if ($refunded > 0)
            <tr><td class="label">{{ __('app.receipt.refunded') }}</td><td class="num">{{ number_format($refunded / 100, 2) }} {{ $currency }}</td></tr>
        @endif
        <tr>
            <td class="label">{{ __('app.receipt.remaining') }}</td>
            <td class="num due {{ $remaining > 0 ? 'owing' : 'paid' }}">{{ number_format($remaining / 100, 2) }} {{ $currency }}</td>
        </tr>
    </table>

    @if ($entries !== [])
        <table>
            <thead>
                <tr>
                    <th>{{ __('app.receipt.entry_time') }}</th>
                    <th>{{ __('app.receipt.entry_type') }}</th>
                    <th>{{ __('app.receipt.method') }}</th>
                    <th>{{ __('app.receipt.collected_by') }}</th>
                    <th>{{ __('app.receipt.amount') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($entries as $entry)
                    <tr>
                        <td class="num">{{ $entry['occurred_at'] }}</td>
                        <td>{{ __('app.receipt.types.'.$entry['type']) }}</td>
                        <td>{{ __('app.payment_method.'.$entry['method']) }}</td>
                        <td>{{ $entry['actor_name'] ?? '—' }}</td>
                        <td class="num">{{ number_format($entry['amount_minor'] / 100, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <footer>
        {{ __('app.receipt.printed_by') }}: {{ $printedBy }} — {{ $printedAt->format('Y-m-d H:i') }}
    </footer>
</div>
</body>
</html>
