<?php

namespace Tests\Feature;

use App\Enums\Fund;
use App\Models\ExpenseCategory;
use App\Models\InvoiceItem;
use App\Models\Lease;
use App\Models\RebillShare;
use App\Models\RecurringExpense;
use App\Models\User;
use App\Notifications\BudgetThresholdReached;
use App\Notifications\InvoiceIssued;
use App\Notifications\InvoiceReminder;
use App\Services\LeaseService;
use App\Services\RebillingService;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;

/** Lot 8 et lot 11 — F15, F90, F94, F106–F116, RG14, RG23, RG24, R16, R19 */
class FinanceReportTest extends LocaGestTestCase
{
    /** Bien avec un bail par loyer donné. */
    private function propertyWithLeases(User $owner, array $rents): array
    {
        $property = $this->property($owner);
        $leases = [];
        foreach ($rents as $rent) {
            $unit = $this->unit($property, $rent);
            $leases[] = app(LeaseService::class)->create([
                'unit_id' => $unit->id, 'tenant_id' => $this->tenant($owner)->id,
                'start_date' => today()->startOfMonth()->toDateString(), 'due_day' => 28,
            ]);
        }

        return [$property, $leases];
    }

    private function expense($property, int $amount, array $extra = []): array
    {
        return ['property_id' => $property->id, 'category_id' => ExpenseCategory::first()->id, 'amount' => $amount,
            'spent_at' => today()->toDateString(), 'method' => 'cash', 'funded_from' => 'main', ...$extra];
    }

    public function test_split_rounding_goes_to_last_share(): void
    {
        $this->assertSame([1 => 3333, 2 => 3333, 3 => 3334], RebillingService::split(10000, [1 => 1, 2 => 1, 3 => 1]));
        $this->assertSame(['a' => 6000, 'b' => 4000], RebillingService::split(10000, ['a' => 60000, 'b' => 40000]));
        $this->assertSame(10001, array_sum(RebillingService::split(10001, [1 => 35000, 2 => 40000, 3 => 50000])));
    }

    public function test_r19_equal_rebilling_lands_on_next_invoices(): void
    {
        $owner = $this->owner();
        [$property, $leases] = $this->propertyWithLeases($owner, [30000, 40000, 50000]);
        $this->fund($property, 100000, $owner);

        $id = $this->actingAs($owner)->postJson('/api/expenses', $this->expense($property, 10000, ['description' => 'Facture d\'eau commune', 'rebill_mode' => 'equal']))
            ->assertCreated()->json('data.id');
        // RG23 : la dépense reste une sortie de caisse.
        $this->assertSame(90000, $property->balance(Fund::Main));
        $this->getJson("/api/expenses/$id")->assertJsonCount(3, 'data.rebill_shares');

        $this->artisan('invoices:generate', ['--month' => today()->addMonthNoOverflow()->format('Y-m')])->assertSuccessful();
        $amounts = collect($leases)->map(fn (Lease $l) => $l->invoices()->latest('period')->first()->items()->where('expense_id', $id)->value('amount'))->all();
        $this->assertSame([3333, 3333, 3334], $amounts);
        // La facture suivante contient loyer + part.
        $this->assertSame(30000 + 3333, $leases[0]->invoices()->latest('period')->first()->amount_due);
        $this->assertDatabaseMissing('rebill_shares', ['status' => 'pending']);

        // Rejouer la génération n'ajoute rien (R3).
        $this->artisan('invoices:generate', ['--month' => today()->addMonthNoOverflow()->format('Y-m')]);
        $this->assertSame(3, InvoiceItem::where('expense_id', $id)->count());

        // F74 : le locataire voit le justificatif.
        $item = $leases[2]->invoices()->latest('period')->first();
        $this->getJson("/api/invoices/{$item->id}")->assertJsonFragment(['expense_total' => 10000, 'shares_count' => 3]);
    }

    public function test_by_rent_and_single_rebilling(): void
    {
        $owner = $this->owner();
        [$property, $leases] = $this->propertyWithLeases($owner, [60000, 40000]);
        $this->fund($property, 100000, $owner);
        $this->actingAs($owner);

        $byRent = $this->postJson('/api/expenses', $this->expense($property, 10000, ['rebill_mode' => 'by_rent']))->json('data.id');
        $this->assertSame([6000, 4000], RebillShare::where('expense_id', $byRent)->orderBy('lease_id')->pluck('amount')->all());

        // F107 : dégâts refacturés à un seul locataire
        $single = $this->postJson('/api/expenses', $this->expense($property, 15000, ['rebill_mode' => 'single', 'rebill_lease_id' => $leases[1]->id]))->json('data.id');
        $this->assertDatabaseHas('rebill_shares', ['expense_id' => $single, 'lease_id' => $leases[1]->id, 'amount' => 15000]);

        // Bail d'un autre bien : refusé
        $otherLease = $this->lease($owner);
        $this->postJson('/api/expenses', $this->expense($property, 1000, ['rebill_mode' => 'single', 'rebill_lease_id' => $otherLease->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('rebill_lease_id');

        // Annulation : les parts non facturées sont annulées
        $this->postJson("/api/expenses/$single/cancel", ['reason' => 'Erreur'])->assertOk();
        $this->assertDatabaseHas('rebill_shares', ['expense_id' => $single, 'status' => 'cancelled']);
    }

    public function test_r16_common_expense_split_by_rent_in_profitability(): void
    {
        $owner = $this->owner();
        [$property, $leases] = $this->propertyWithLeases($owner, [60000, 40000]);
        $this->fund($property, 50000, $owner);
        $this->actingAs($owner)->postJson('/api/expenses', $this->expense($property, 10000))->assertCreated();
        // Dépense refacturée : exclue de la rentabilité (RG23)
        $this->postJson('/api/expenses', $this->expense($property, 5000, ['rebill_mode' => 'equal']))->assertCreated();
        foreach ($leases as $l) {
            $inv = $l->invoices()->first();
            $this->postJson("/api/invoices/{$inv->id}/payments", ['amount' => $inv->amount_due, 'paid_at' => today()->toDateString(), 'method' => 'cash'])->assertCreated();
        }

        $report = $this->getJson('/api/reports/financial?property='.$property->id.'&from='.today()->startOfMonth()->toDateString().'&to='.today()->toDateString())->assertOk()->json();
        $units = collect($report['properties'][0]['units'])->keyBy('rent');
        $this->assertSame(6000, $units[60000]['common_share']);
        $this->assertSame(4000, $units[40000]['common_share']);
        $this->assertSame(54000, $units[60000]['net']);
        $this->assertSame(100000, $report['totals']['collected']);
        $this->assertSame(90000, $report['totals']['net']);
        $this->assertSame(5000, $report['totals']['rebilled_expenses']);

        // Exports
        $this->get('/api/reports/financial/export?format=pdf')->assertOk()->assertHeader('content-type', 'application/pdf');
        $xlsx = $this->get('/api/reports/financial/export?format=xlsx');
        $xlsx->assertOk();
        $this->assertStringStartsWith('PK', $xlsx->streamedContent());

        // Un gestionnaire n'a pas accès aux rapports
        $this->actingAs($this->manager($property, ['can_record_payments' => true]))->getJson('/api/reports/financial')->assertForbidden();
    }

    public function test_budgets_alert_once_at_80_and_100_percent(): void
    {
        Notification::fake();
        $owner = $this->owner();
        $property = $this->property($owner);
        $this->fund($property, 500000, $owner);
        $cat = ExpenseCategory::first();
        $this->actingAs($owner)->postJson('/api/budgets', ['property_id' => $property->id, 'category_id' => $cat->id, 'year' => today()->year, 'amount' => 100000])->assertCreated();

        $this->postJson('/api/expenses', $this->expense($property, 50000))->assertCreated();
        Notification::assertNothingSent();
        $this->postJson('/api/expenses', $this->expense($property, 35000))->assertCreated(); // 85 %
        Notification::assertSentToTimes($owner, BudgetThresholdReached::class, 1);
        $this->artisan('budgets:check')->assertSuccessful(); // pas de doublon
        Notification::assertSentToTimes($owner, BudgetThresholdReached::class, 1);
        $this->postJson('/api/expenses', $this->expense($property, 20000))->assertCreated(); // 105 %
        Notification::assertSentToTimes($owner, BudgetThresholdReached::class, 2);

        $this->getJson('/api/budgets?year='.today()->year)->assertOk()->assertJsonPath('data.0.spent', 105000)->assertJsonPath('data.0.percent', 105);
    }

    public function test_recurring_expenses_are_prepared_once_per_month_as_pending(): void
    {
        $owner = $this->owner();
        $property = $this->property($owner);
        $this->actingAs($owner)->postJson('/api/recurring-expenses', [
            'property_id' => $property->id, 'category_id' => ExpenseCategory::first()->id, 'amount' => 40000,
            'day_of_month' => 1, 'method' => 'cash', 'funded_from' => 'main', 'description' => 'Salaire du gardien',
        ])->assertCreated();

        $this->artisan('expenses:recurring')->assertSuccessful();
        $this->artisan('expenses:recurring')->assertSuccessful();
        $this->assertDatabaseCount('expenses', 1);
        $this->assertDatabaseHas('expenses', ['amount' => 40000, 'status' => 'pending']);
        $this->assertSame(0, $property->balance(Fund::Main)); // rien ne sort avant validation
        $this->assertSame(today()->startOfMonth()->toDateString(), RecurringExpense::first()->last_generated_period->toDateString());
    }

    public function test_forecast(): void
    {
        $owner = $this->owner();
        [$property] = $this->propertyWithLeases($owner, [50000]);
        RecurringExpense::create(['property_id' => $property->id, 'category_id' => ExpenseCategory::first()->id, 'amount' => 20000,
            'day_of_month' => 5, 'method' => 'cash', 'funded_from' => 'main', 'created_by' => $owner->id]);

        $this->actingAs($owner)->getJson("/api/properties/{$property->id}/cash/forecast")->assertOk()
            ->assertJsonPath('expected_in.unpaid_invoices', 50000)
            ->assertJsonPath('expected_in.next_rents', 50000)
            ->assertJsonPath('expected_out.main', 20000)
            ->assertJsonPath('projected.main', 90000 - 20000)
            ->assertJsonPath('worst_case_main', -20000)
            ->assertJsonPath('sufficient', false);
    }

    public function test_f15_csv_import_is_all_or_nothing(): void
    {
        $owner = $this->owner();
        $property = $this->property($owner);
        $this->actingAs($owner);

        $bad = UploadedFile::fake()->createWithContent('logements.csv', "libelle;type;loyer\nChambre 10;chambre;35000\nChambre 11;garage;30000\n");
        $this->postJson("/api/properties/{$property->id}/units/import", ['file' => $bad])->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->assertSame(0, $property->units()->count());

        $good = UploadedFile::fake()->createWithContent('logements.csv', "\xEF\xBB\xBFLibellé;Type;Loyer\nChambre 10;Chambre;35 000\nAppart A;appartement;120000\n;;\n");
        $this->postJson("/api/properties/{$property->id}/units/import", ['file' => $good])->assertCreated()->assertJsonPath('created', 2);
        $this->assertDatabaseHas('units', ['property_id' => $property->id, 'label' => 'Chambre 10', 'type' => 'room', 'default_rent' => 35000]);

        // Doublon refusé
        $again = UploadedFile::fake()->createWithContent('logements.csv', "libelle,type,loyer\nChambre 10,chambre,35000\n");
        $this->postJson("/api/properties/{$property->id}/units/import", ['file' => $again])->assertUnprocessable();
    }

    public function test_f94_f90_tenant_notifications_and_bell(): void
    {
        $owner = $this->owner();
        $tenantUser = User::factory()->create(['role' => 'tenant']);
        $tenant = $this->tenant($owner, ['user_id' => $tenantUser->id]);
        $property = $this->property($owner);
        $unit = $this->unit($property);
        Notification::fake();
        $lease = app(LeaseService::class)->create(['unit_id' => $unit->id, 'tenant_id' => $tenant->id, 'start_date' => today()->startOfMonth()->toDateString(), 'due_day' => 28]);
        Notification::assertSentTo($tenantUser, InvoiceIssued::class);

        $invoice = $lease->invoices()->first();
        $this->travelTo(CarbonImmutable::parse($invoice->due_date)->subDays(3)->setTime(8, 0));
        $this->artisan('invoices:remind')->assertSuccessful();
        Notification::assertSentTo($tenantUser, InvoiceReminder::class);
    }

    public function test_notification_center(): void
    {
        $owner = $this->owner(['approval_threshold' => 1000]);
        $property = $this->property($owner);
        $this->fund($property, 50000, $owner);
        $manager = $this->manager($property, ['can_record_expenses' => true]);
        $this->actingAs($manager)->postJson('/api/expenses', $this->expense($property, 5000))->assertJsonPath('data.status', 'pending');

        $res = $this->actingAs($owner)->getJson('/api/notifications')->assertOk()->assertJsonPath('unread', 1);
        $this->assertStringContainsString('/owner/expenses', $res->json('data.0.url'));
        $this->postJson('/api/notifications/'.$res->json('data.0.id').'/read')->assertOk()->assertJsonPath('unread', 0);
    }
}
