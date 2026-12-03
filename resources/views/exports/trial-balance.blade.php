<table>
    <tr>
        <td colspan="3" style="font-weight:bold;font-size:14px;text-align:center">TRIAL BALANCE</td>
    </tr>
    <tr>
        <td colspan="3" style="text-align:center">As of {{ \Carbon\Carbon::parse($asOf)->format('d M Y') }}</td>
    </tr>
    <tr><td colspan="3"></td></tr>
    <tr style="font-weight:bold">
        <td>Account</td>
        <td style="text-align:right">Debit</td>
        <td style="text-align:right">Credit</td>
    </tr>
    @foreach($lines['debits'] as $line)
        <tr>
            <td>{{ $line['label'] }}</td>
            <td style="text-align:right">{{ number_format($line['amount'], 2) }}</td>
            <td></td>
        </tr>
    @endforeach
    @foreach($lines['credits'] as $line)
        <tr>
            <td>{{ $line['label'] }}</td>
            <td></td>
            <td style="text-align:right">{{ number_format($line['amount'], 2) }}</td>
        </tr>
    @endforeach
    <tr style="font-weight:bold">
        <td>TOTAL</td>
        <td style="text-align:right">{{ number_format($lines['totalDebits'], 2) }}</td>
        <td style="text-align:right">{{ number_format($lines['totalCredits'], 2) }}</td>
    </tr>
    <tr>
        <td colspan="3" style="font-size:9px;color:#666666">
            Derived from operational data — this system has no chart of accounts or journal.
            Owner's Equity is a computed balancing figure, not a tracked capital account.
        </td>
    </tr>
</table>
