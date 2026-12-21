<?php

namespace App\Http\Controllers;

use App\Models\StockPeriod;
use App\Traits\HasSoftDeleteActions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StockPeriodController extends Controller
{
    use HasSoftDeleteActions;

    public function index(Request $request)
    {
        $this->authorize('view stock periods');

        $query = $request->get('trashed')
            ? StockPeriod::onlyTrashed()
            : StockPeriod::query();

        $periods        = $query->latest()->paginate(15)->withQueryString();
        $trashedCount   = StockPeriod::onlyTrashed()->count();
        $showingTrashed = (bool) $request->get('trashed');
        $activePeriod   = StockPeriod::getActive();

        return view('stock-periods.index', compact(
            'periods', 'trashedCount', 'showingTrashed', 'activePeriod'
        ));
    }

    public function create()
    {
        $this->authorize('manage stock periods');

        return view('stock-periods.create');
    }

    public function store(Request $request)
    {
        $this->authorize('manage stock periods');

        $data = $this->validatePeriod($request);

        StockPeriod::create($data + ['is_active' => false, 'is_closed' => false]);

        return redirect()->route('stock-periods.index')
            ->with('success', 'Stock period created successfully.');
    }

    public function show(StockPeriod $stockPeriod)
    {
        return redirect()->route('stock-periods.index');
    }

    public function edit(StockPeriod $stockPeriod)
    {
        $this->authorize('manage stock periods');

        if ($stockPeriod->is_closed) {
            return redirect()->route('stock-periods.index')
                ->with('error', 'Closed stock periods cannot be edited.');
        }

        return view('stock-periods.edit', compact('stockPeriod'));
    }

    public function update(Request $request, StockPeriod $stockPeriod)
    {
        $this->authorize('manage stock periods');

        if ($stockPeriod->is_closed) {
            return back()->with('error', 'Closed stock periods cannot be edited.');
        }

        $stockPeriod->update($this->validatePeriod($request, $stockPeriod));

        return redirect()->route('stock-periods.index')
            ->with('success', 'Stock period updated.');
    }

    public function activate(StockPeriod $stockPeriod)
    {
        $this->authorize('manage stock periods');

        if ($stockPeriod->is_closed) {
            return back()->with('error', 'Cannot activate a closed stock period.');
        }

        // Only one stock period may be active: deactivate the others first.
        DB::transaction(function () use ($stockPeriod) {
            StockPeriod::where('id', '!=', $stockPeriod->id)
                ->where('is_active', true)
                ->update(['is_active' => false]);

            $stockPeriod->update(['is_active' => true]);
        });

        activity()
            ->performedOn($stockPeriod)
            ->causedBy(auth()->user())
            ->log('Activated stock period: ' . $stockPeriod->name);

        return back()->with('success', $stockPeriod->name . ' is now the active stock period.');
    }

    public function close(StockPeriod $stockPeriod)
    {
        $this->authorize('manage stock periods');

        if ($stockPeriod->is_closed) {
            return back()->with('error', 'Stock period is already closed.');
        }

        $stockPeriod->update([
            'is_active' => false,
            'is_closed' => true,
        ]);

        activity()
            ->performedOn($stockPeriod)
            ->causedBy(auth()->user())
            ->log('Closed stock period: ' . $stockPeriod->name);

        return back()->with('success', $stockPeriod->name . ' has been closed.');
    }

    public function destroy(StockPeriod $stockPeriod)
    {
        $this->authorize('manage stock periods');

        if ($stockPeriod->is_active || $stockPeriod->is_closed) {
            return back()->with('error', 'Active or closed stock periods cannot be deleted.');
        }

        return $this->softDelete($stockPeriod, 'stock-periods.index');
    }

    public function restore($id)
    {
        $this->authorize('manage stock periods');

        $period = StockPeriod::onlyTrashed()->findOrFail($id);
        return $this->restoreModel($period, 'stock-periods.index');
    }

    private function validatePeriod(Request $request, ?StockPeriod $stockPeriod = null): array
    {
        return $request->validate([
            'name'       => 'required|string|max:255|unique:stock_periods,name' . ($stockPeriod ? ',' . $stockPeriod->id : ''),
            'start_date' => 'required|date',
            'end_date'   => 'required|date|after_or_equal:start_date',
        ], [
            'end_date.after_or_equal' => 'The end date must be on or after the start date.',
        ]);
    }
}
