<table>
    <tr>
        <td colspan="4" style="font-weight:bold;font-size:14px;text-align:center">TRADING ACCOUNT FORMAT</td>
    </tr>
    <tr>
        <td colspan="4" style="text-align:center">
            {{ \Carbon\Carbon::parse($dateFrom)->format('d M Y') }} — {{ \Carbon\Carbon::parse($dateTo)->format('d M Y') }}
        </td>
    </tr>
    <tr><td colspan="4"></td></tr>
    <tr>
        <td>SALES FOR THE PERIOD</td>
        <td></td>
        <td></td>
        <td style="font-weight:bold;text-align:right">{{ number_format($figures['sales'], 2) }}</td>
    </tr>
    <tr>
        <td>OPENING INVENTORY</td>
        <td style="text-align:right">{{ number_format($figures['opening'], 2) }}</td>
        <td></td>
        <td></td>
    </tr>
    <tr>
        <td>ADD: PURCHASES FOR THE PERIOD</td>
        <td style="text-align:right">{{ number_format($figures['purchases'], 2) }}</td>
        <td></td>
        <td></td>
    </tr>
    <tr>
        <td>COST OF GOODS AVAILABLE FOR SALES</td>
        <td></td>
        <td style="font-weight:bold;text-align:right">{{ number_format($figures['cogas'], 2) }}</td>
        <td></td>
    </tr>
    <tr>
        <td>LESS: CLOSING INVENTORY</td>
        <td></td>
        <td style="text-align:right">{{ number_format($figures['closing'], 2) }}</td>
        <td></td>
    </tr>
    <tr>
        <td style="font-weight:bold">COST OF GOODS SOLD</td>
        <td></td>
        <td></td>
        <td style="font-weight:bold;text-align:right">{{ number_format($figures['cogs'], 2) }}</td>
    </tr>
    <tr>
        <td style="font-weight:bold">GROSS PROFIT</td>
        <td></td>
        <td></td>
        <td style="font-weight:bold;text-align:right">{{ number_format($figures['grossProfit'], 2) }}</td>
    </tr>
</table>
