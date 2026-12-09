<?php

namespace App\Http\Controllers\Api;

use App\Enums\ExpenseStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\Property;
use App\Services\ReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** F113–F115 : rapport financier (JSON, PDF, Excel). */
class ReportController extends Controller
{
    public function __construct(private ReportService $reports) {}

    /** @return array{0: Collection, 1: CarbonImmutable, 2: CarbonImmutable, 3: ?Property} */
    private function scope(Request $request): array
    {
        $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'property' => ['nullable', 'integer'],
        ]);
        $from = CarbonImmutable::parse($request->query('from') ?? now()->startOfYear()->toDateString())->startOfDay();
        $to = CarbonImmutable::parse($request->query('to') ?? now()->toDateString())->startOfDay();
        abort_if($from->diffInMonths($to) > 36, 422, 'La période ne peut pas dépasser 3 ans.');

        $property = null;
        if ($request->query('property')) {
            $property = Property::findOrFail($request->query('property'));
            $this->authorize('view', $property);
        }
        $ids = Property::visibleTo($request->user())->when($property, fn ($q) => $q->whereKey($property->id))->pluck('id');

        return [$ids, $from, $to, $property];
    }

    public function financial(Request $request): JsonResponse
    {
        [$ids, $from, $to] = $this->scope($request);

        return response()->json($this->reports->financial($ids, $from, $to));
    }

    /** F115 : export PDF (rapport) ou Excel (encaissements et dépenses détaillés). */
    public function export(Request $request)
    {
        $format = $request->query('format', 'pdf');
        abort_unless(in_array($format, ['pdf', 'xlsx'], true), 422, 'Format inconnu (pdf ou xlsx).');
        [$ids, $from, $to, $property] = $this->scope($request);
        $report = $this->reports->financial($ids, $from, $to);
        $user = $request->user();
        $name = 'rapport-financier-'.$from->format('Ymd').'-'.$to->format('Ymd');

        if ($format === 'pdf') {
            return Pdf::loadView('pdf.financial-report', [
                'report' => $report,
                'owner' => $user->company_name ?: $user->name,
                'scope' => $property?->name ?? 'Tous les biens',
            ])->setPaper('a4')->download($name.'.pdf');
        }

        return $this->xlsx($report, $ids, $from, $to, $name);
    }

    private function xlsx(array $report, Collection $ids, CarbonImmutable $from, CarbonImmutable $to, string $name)
    {
        $book = new Spreadsheet;
        $range = [$from->toDateString(), $to->toDateString().' 23:59:59'];

        // Feuille 1 : synthèse mensuelle
        $s = $book->getActiveSheet()->setTitle('Synthèse');
        $s->fromArray([['Mois', 'Encaissements', 'Dépenses', 'dont refacturées', 'Résultat net']], null, 'A1');
        $r = 2;
        foreach ($report['months'] as $m) {
            $s->fromArray([[$m['label'], $m['collected'], $m['expenses'], $m['rebilled_expenses'], $m['net']]], null, 'A'.$r++);
        }
        $t = $report['totals'];
        $s->fromArray([['Total', $t['collected'], $t['expenses'], $t['rebilled_expenses'], $t['net']]], null, 'A'.$r);
        $s->getStyle('A'.$r.':E'.$r)->getFont()->setBold(true);

        // Feuille 2 : encaissements
        $p = $book->createSheet()->setTitle('Encaissements');
        $p->fromArray([['Date', 'Bien', 'Logement', 'Locataire', 'Facture', 'Mode', 'Référence', 'Montant']], null, 'A1');
        $r = 2;
        Payment::with(['invoice.lease.unit.property', 'invoice.lease.tenant'])
            ->whereHas('invoice.lease.unit', fn ($q) => $q->whereIn('property_id', $ids))
            ->where('status', PaymentStatus::Confirmed)->whereBetween('paid_at', $range)
            ->orderBy('paid_at')->each(function (Payment $pay) use ($p, &$r) {
                $l = $pay->invoice->lease;
                $p->fromArray([[$pay->paid_at->format('d/m/Y'), $l->unit->property->name, $l->unit->label, $l->tenant->full_name,
                    $pay->invoice->invoice_number, $pay->method->label(), $pay->reference, $pay->amount]], null, 'A'.$r++);
            });

        // Feuille 3 : dépenses
        $e = $book->createSheet()->setTitle('Dépenses');
        $e->fromArray([['Date', 'Bien', 'Logement', 'Catégorie', 'Fournisseur', 'Description', 'Caisse', 'Refacturation', 'Montant']], null, 'A1');
        $r = 2;
        Expense::with(['property', 'unit', 'category'])->whereIn('property_id', $ids)
            ->where('status', ExpenseStatus::Approved)->whereBetween('spent_at', $range)
            ->orderBy('spent_at')->each(function (Expense $x) use ($e, &$r) {
                $e->fromArray([[$x->spent_at->format('d/m/Y'), $x->property->name, $x->unit?->label ?? 'Parties communes', $x->category->name,
                    $x->supplier, $x->description, $x->funded_from->label(), $x->rebill_mode === 'none' ? 'Non' : 'Oui', $x->amount]], null, 'A'.$r++);
            });

        // Feuille 4 : rentabilité par logement (RG14)
        $u = $book->createSheet()->setTitle('Rentabilité');
        $u->fromArray([['Bien', 'Logement', 'Loyer', 'Encaissé', 'Dépenses directes', 'Part des dépenses communes', 'Résultat net']], null, 'A1');
        $r = 2;
        foreach ($report['properties'] as $prop) {
            foreach ($prop['units'] as $unit) {
                $u->fromArray([[$prop['name'], $unit['label'], $unit['rent'], $unit['collected'], $unit['direct_expenses'], $unit['common_share'], $unit['net']]], null, 'A'.$r++);
            }
        }

        foreach ($book->getAllSheets() as $sheet) {
            $sheet->getStyle('A1:'.$sheet->getHighestColumn().'1')->getFont()->setBold(true);
            foreach (range('A', $sheet->getHighestColumn()) as $col) {
                $sheet->getColumnDimension($col)->setAutoSize(true);
            }
            $sheet->getStyle('B2:'.$sheet->getHighestColumn().$sheet->getHighestRow())->getNumberFormat()->setFormatCode('#,##0');
        }
        $book->setActiveSheetIndex(0);

        return response()->streamDownload(function () use ($book) {
            (new Xlsx($book))->save('php://output');
        }, $name.'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
