<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Call Force AI Monthly Finance Report</title>
</head>
<body style="font-family: Arial, sans-serif; color: #0f172a; line-height: 1.5; max-width: 720px; margin: 0 auto; padding: 24px;">
    <h2 style="margin-bottom: 4px;">Call Force AI — Monthly Finance Report</h2>
    <p style="color: #475569; margin-top: 0;">Period: <strong>{{ $report['month_label'] }}</strong></p>

    <table style="width: 100%; border-collapse: collapse; margin: 16px 0;">
        <tr>
            <td style="padding: 12px; border: 1px solid #e2e8f0;"><strong>Total Calls</strong><br>{{ number_format($report['total_calls']) }}</td>
            <td style="padding: 12px; border: 1px solid #e2e8f0;"><strong>Revenue</strong><br>${{ number_format($report['revenue_usd'], 2) }}</td>
            <td style="padding: 12px; border: 1px solid #e2e8f0;"><strong>Cost</strong><br>${{ number_format($report['cost_usd'], 2) }}</td>
            <td style="padding: 12px; border: 1px solid #e2e8f0;"><strong>Net Profit ({{ $report['margin_pct'] }}%)</strong><br>${{ number_format($report['profit_usd'], 2) }}</td>
        </tr>
    </table>

    <h3>Top Organizations by Revenue</h3>
    <table style="width: 100%; border-collapse: collapse;">
        <thead>
            <tr style="background: #f8fafc;">
                <th style="text-align: left; padding: 8px; border: 1px solid #e2e8f0;">Organization</th>
                <th style="text-align: right; padding: 8px; border: 1px solid #e2e8f0;">Calls</th>
                <th style="text-align: right; padding: 8px; border: 1px solid #e2e8f0;">Revenue</th>
                <th style="text-align: right; padding: 8px; border: 1px solid #e2e8f0;">Cost</th>
                <th style="text-align: right; padding: 8px; border: 1px solid #e2e8f0;">Profit</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($report['top_organizations'] as $org)
                <tr>
                    <td style="padding: 8px; border: 1px solid #e2e8f0;">{{ $org['name'] }}</td>
                    <td style="text-align: right; padding: 8px; border: 1px solid #e2e8f0;">{{ number_format($org['calls_count']) }}</td>
                    <td style="text-align: right; padding: 8px; border: 1px solid #e2e8f0;">${{ number_format($org['revenue_usd'], 2) }}</td>
                    <td style="text-align: right; padding: 8px; border: 1px solid #e2e8f0;">${{ number_format($org['cost_usd'], 2) }}</td>
                    <td style="text-align: right; padding: 8px; border: 1px solid #e2e8f0;">${{ number_format($org['profit_usd'], 2) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" style="padding: 8px; border: 1px solid #e2e8f0; text-align: center;">No call transactions recorded for this period.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>

