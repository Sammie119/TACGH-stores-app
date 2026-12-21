<?php

namespace App\Http\Controllers;

use App\Exports\StockCountReportExport;
use App\Models\Branch;
use App\Models\StockCount;
use App\Models\StockPeriod;
use App\Services\StockCountReport;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Stock Count report (Reports › Stock count).
 * Access is per department: see StockCountReport::allowedDepartments().
 */
class StockCountReportController extends Controller
{
    public function index(Request $request)
    {
        $departments = $this->departmentsFor($request);
        $periods     = StockPeriod::orderByDesc('is_active')->orderByDesc('start_date')->get();
        $report      = $this->resolveReport($request, $departments, $periods->first());

        return view('reports.stock-counts', [
            'departments'  => array_intersect_key(StockCount::DEPARTMENTS, array_flip($departments)),
            'periods'      => $periods,
            'branches'     => Branch::orderBy('name')->get(['id', 'name']),
            'categories'   => StockCount::CATEGORIES,
            'report'       => $report,
            'officerNames' => $report?->officerNames() ?? collect(),
            'data'         => $report && $request->boolean('generate') ? $report->build() : null,
        ]);
    }

    /** Officer names for the selected filters, to refresh the Officer dropdown. */
    public function officers(Request $request)
    {
        $report = $this->resolveReport($request, $this->departmentsFor($request));

        return response()->json($report?->officerNames() ?? []);
    }

    public function print(Request $request)
    {
        return $this->document($request, true);
    }

    public function pdf(Request $request)
    {
        return $this->document($request, false);
    }

    public function excel(Request $request)
    {
        $report = $this->requireReport($request);

        return Excel::download(
            new StockCountReportExport($report->build()),
            $this->fileName($report) . '.xlsx'
        );
    }

    private function document(Request $request, bool $forPrint)
    {
        $report = $this->requireReport($request);
        $data   = $report->build();
        $logo   = $this->logoBase64();

        if ($forPrint) {
            return view('pdf.stock-count-report', compact('data', 'logo') + ['forPrint' => true]);
        }

        // Wide reports (many officers) get landscape pages.
        $orientation = $data['allOfficers'] && count($data['officers']) > 3 ? 'landscape' : 'portrait';

        return Pdf::loadView('pdf.stock-count-report', compact('data', 'logo') + ['forPrint' => false])
            ->setPaper('a4', $orientation)
            ->setOptions(['isHtml5ParserEnabled' => true, 'defaultFont' => 'sans-serif'])
            ->stream($this->fileName($report) . '.pdf', ['Attachment' => false]);
    }

    /** Departments this user may report on; 403 if none. */
    private function departmentsFor(Request $request): array
    {
        $departments = StockCountReport::allowedDepartments($request->user());
        abort_if(empty($departments), 403, 'You do not have access to stock count reports.');

        return $departments;
    }

    private function requireReport(Request $request): StockCountReport
    {
        $report = $this->resolveReport($request, $this->departmentsFor($request));
        abort_if(!$report, 404, 'Select a stock period.');

        return $report;
    }

    private function resolveReport(Request $request, array $departments, ?StockPeriod $defaultPeriod = null): ?StockCountReport
    {
        $request->validate([
            'stock_period_id' => 'nullable|integer',
            'branch_id'       => 'nullable|integer',
            'department'      => 'nullable|string',
            'stock_category'  => 'nullable|string',
            'officer'         => 'nullable|string|max:255',
        ]);

        $department = $request->input('department') ?: $departments[0];
        abort_unless(in_array($department, $departments, true), 403, 'You do not have access to this department\'s stock counts.');

        $period = $request->filled('stock_period_id')
            ? StockPeriod::find($request->integer('stock_period_id'))
            : ($defaultPeriod ?? StockPeriod::orderByDesc('is_active')->orderByDesc('start_date')->first());
        if (!$period) {
            return null;
        }

        $category = $request->input('stock_category');

        return new StockCountReport(
            period:     $period,
            department: $department,
            branch:     $request->filled('branch_id') ? Branch::find($request->integer('branch_id')) : null,
            category:   array_key_exists((string) $category, StockCount::CATEGORIES) ? $category : null,
            officer:    $request->filled('officer') ? trim($request->input('officer')) : null,
        );
    }

    private function fileName(StockCountReport $report): string
    {
        return 'stock-count-' . Str::slug($report->period->name) . '-' . $report->department . '-' . now()->format('Y-m-d');
    }

    private function logoBase64(): ?string
    {
        $path = public_path('images/tac-logo.png');

        return is_file($path) ? 'data:image/png;base64,' . base64_encode(file_get_contents($path)) : null;
    }
}
