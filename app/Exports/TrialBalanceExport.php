<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\FromView;

class TrialBalanceExport implements FromView
{
    public function __construct(
        protected array $lines,
        protected string $asOf
    ) {}

    public function view(): View
    {
        return view('exports.trial-balance', [
            'lines' => $this->lines,
            'asOf'  => $this->asOf,
        ]);
    }
}
