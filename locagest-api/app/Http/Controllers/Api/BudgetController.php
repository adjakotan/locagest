<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Budget;
use App\Models\ExpenseCategory;
use App\Models\Property;
use App\Services\ActivityLogger;
use App\Services\BudgetService;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** F111 : budgets prévisionnels par bien et par catégorie ; prévu / réalisé. */
class BudgetController extends Controller
{
    public function __construct(private ReportService $reports) {}

    public function index(Request $request): JsonResponse
    {
        $year = $request->integer('year', (int) now()->year);
        $budgets = Budget::with(['property', 'category'])
            ->whereHas('property', fn ($q) => $q->visibleTo($request->user()))
            ->where('year', $year)
            ->when($request->query('property'), fn ($q, $p) => $q->where('property_id', $p))
            ->get()
            ->sortBy(fn ($b) => $b->property->name.'|'.($b->month ?? 0).'|'.$b->category->name)
            ->map(fn ($b) => $this->reports->budgetRow($b))->values();

        return response()->json([
            'year' => $year,
            'data' => $budgets,
            'totals' => ['amount' => $budgets->sum('amount'), 'spent' => $budgets->sum('spent')],
        ]);
    }

    /** Création, ou mise à jour si le budget existe déjà pour ce bien / catégorie / période. */
    public function store(Request $request, BudgetService $service): JsonResponse
    {
        $data = $request->validate([
            'property_id' => ['required', 'integer', 'exists:properties,id'],
            'category_id' => ['required', 'integer', 'exists:expense_categories,id'],
            'year' => ['required', 'integer', 'between:2020,2100'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'amount' => ['required', 'integer', 'min:1'],
        ]);
        $property = Property::findOrFail($data['property_id']);
        $this->authorize('update', $property);
        if (! ExpenseCategory::whereKey($data['category_id'])->where(fn ($q) => $q->whereNull('owner_id')->orWhere('owner_id', $property->owner_id))->exists()) {
            throw ValidationException::withMessages(['category_id' => 'Catégorie inconnue.']);
        }

        $budget = Budget::firstOrNew([
            'property_id' => $property->id, 'category_id' => $data['category_id'], 'year' => $data['year'], 'month' => $data['month'] ?? null,
        ]);
        $created = ! $budget->exists;
        // Montant modifié : les alertes repartent de zéro.
        $budget->fill(['amount' => $data['amount'], 'alerted_80_at' => null, 'alerted_100_at' => null])->save();
        ActivityLogger::log($request->user(), $property, 'budget.saved', 'Budget '.$budget->load('category')->category->name.' ('.$budget->periodLabel().') : '.ActivityLogger::money($budget->amount), $budget);
        $service->check($property->id);

        return response()->json(['message' => $created ? 'Budget créé.' : 'Budget mis à jour.', 'data' => $this->reports->budgetRow($budget->load(['property', 'category']))], $created ? 201 : 200);
    }

    public function destroy(Request $request, Budget $budget): JsonResponse
    {
        $this->authorize('update', $budget->property);
        $budget->delete();

        return response()->json(['message' => 'Budget supprimé.']);
    }
}
