<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\FromView;

class TradingAccountExport implements FromView
{
    public function __construct(
        protected array $figures,
        protected string $dateFrom,
        protected string $dateTo
    ) {}

    public function view(): View
    {
        return view('exports.trading-account', [
            'figures'  => $this->figures,
            'dateFrom' => $this->dateFrom,
            'dateTo'   => $this->dateTo,
        ]);
    }
}
