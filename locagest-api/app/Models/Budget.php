<?php

namespace App\Models;

use App\Enums\ExpenseStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** F111 : budget annuel (month = null) ou mensuel, par bien et par catégorie. */
class Budget extends Model
{
    protected $fillable = ['property_id', 'category_id', 'year', 'month', 'amount', 'alerted_80_at', 'alerted_100_at'];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'amount' => 'integer',
            'alerted_80_at' => 'datetime',
            'alerted_100_at' => 'datetime',
        ];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'category_id');
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public function periodBounds(): array
    {
        if ($this->month) {
            $start = CarbonImmutable::create($this->year, $this->month, 1);

            return [$start, $start->endOfMonth()];
        }
        $start = CarbonImmutable::create($this->year, 1, 1);

        return [$start, $start->endOfYear()];
    }

    /** Réalisé : dépenses validées du bien dans la catégorie et la période (RG15). */
    public function spent(): int
    {
        [$from, $to] = $this->periodBounds();

        return (int) Expense::where('property_id', $this->property_id)
            ->where('category_id', $this->category_id)
            ->where('status', ExpenseStatus::Approved)
            ->whereBetween('spent_at', [$from->toDateString(), $to->toDateString().' 23:59:59'])
            ->sum('amount');
    }

    public function percent(?int $spent = null): int
    {
        $spent ??= $this->spent();

        return $this->amount > 0 ? (int) floor($spent * 100 / $this->amount) : 0;
    }

    public function periodLabel(): string
    {
        return $this->month
            ? ucfirst(CarbonImmutable::create($this->year, $this->month, 1)->locale('fr')->translatedFormat('F Y'))
            : 'Année '.$this->year;
    }
}
