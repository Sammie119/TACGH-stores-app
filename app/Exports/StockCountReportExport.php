<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithTitle;

class StockCountReportExport implements FromView, ShouldAutoSize, WithTitle
{
    public function __construct(protected array $data) {}

    public function view(): View
    {
        return view('exports.stock-count-report', ['data' => $this->data]);
    }

    public function title(): string
    {
        return 'Stock count';
    }
}
