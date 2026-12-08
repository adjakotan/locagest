<?php

namespace App\Http\Controllers\Api;

use App\Enums\Fund;
use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Models\ExpenseCategory;
use App\Models\Property;
use App\Models\RecurringExpense;
use App\Models\Unit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** F116 : dépenses récurrentes préparées chaque mois (à valider). */
class RecurringExpenseController extends Controller
{
    private function present(RecurringExpense $r): array
    {
        return [
            'id' => $r->id,
            'property' => ['id' => $r->property->id, 'name' => $r->property->name],
            'unit' => $r->unit ? ['id' => $r->unit->id, 'label' => $r->unit->label] : null,
            'category' => ['id' => $r->category->id, 'name' => $r->category->name],
            'amount' => $r->amount,
            'day_of_month' => $r->day_of_month,
            'method' => $r->method->value,
            'funded_from' => $r->funded_from->value,
            'funded_from_label' => $r->funded_from->label(),
            'supplier' => $r->supplier,
            'description' => $r->description,
            'active' => $r->active,
            'last_generated_period' => $r->last_generated_period?->format('Y-m'),
        ];
    }

    public function index(Request $request): JsonResponse
    {
        $items = RecurringExpense::with(['property', 'unit', 'category'])
            ->whereHas('property', fn ($q) => $q->visibleTo($request->user()))
            ->when($request->query('property'), fn ($q, $p) => $q->where('property_id', $p))
            ->orderBy('property_id')->orderBy('day_of_month')->get();

        return response()->json(['data' => $items->map(fn ($r) => $this->present($r))]);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'property_id' => ['required', 'integer', 'exists:properties,id'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'category_id' => ['required', 'integer', 'exists:expense_categories,id'],
            'amount' => ['required', 'integer', 'min:1'],
            'day_of_month' => ['required', 'integer', 'between:1,28'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'funded_from' => ['required', Rule::enum(Fund::class)],
            'supplier' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:255'],
            'active' => ['sometimes', 'boolean'],
        ]);
    }

    private function check(array $data, Property $property): void
    {
        $this->authorize('update', $property);
        if (! empty($data['unit_id']) && Unit::find($data['unit_id'])?->property_id !== $property->id) {
            throw ValidationException::withMessages(['unit_id' => 'Ce logement n\'appartient pas au bien choisi.']);
        }
        if (! ExpenseCategory::whereKey($data['category_id'])->where(fn ($q) => $q->whereNull('owner_id')->orWhere('owner_id', $property->owner_id))->exists()) {
            throw ValidationException::withMessages(['category_id' => 'Catégorie inconnue.']);
        }
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $property = Property::findOrFail($data['property_id']);
        $this->check($data, $property);
        $r = RecurringExpense::create([...$data, 'created_by' => $request->user()->id]);

        return response()->json(['data' => $this->present($r->load(['property', 'unit', 'category']))], 201);
    }

    public function update(Request $request, RecurringExpense $recurringExpense): JsonResponse
    {
        $this->authorize('update', $recurringExpense->property);
        $data = $this->validated($request);
        $property = Property::findOrFail($data['property_id']);
        $this->check($data, $property);
        $recurringExpense->update($data);

        return response()->json(['data' => $this->present($recurringExpense->fresh(['property', 'unit', 'category']))]);
    }

    public function destroy(RecurringExpense $recurringExpense): JsonResponse
    {
        $this->authorize('update', $recurringExpense->property);
        $recurringExpense->delete();

        return response()->json(['message' => 'Dépense récurrente supprimée.']);
    }
}
