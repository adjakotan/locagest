<?php

namespace Tests\Feature;

use App\Enums\Fund;
use App\Models\ExpenseCategory;
use App\Models\ManagerInvitation;
use App\Models\User;
use App\Notifications\ExpensePendingApproval;
use App\Notifications\ExpenseProcessed;
use App\Notifications\PaymentDeclared;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

/** Lot 9 — F06–F09, F108, RG15, RG16, R10, R11, R12, R21 */
class ManagerTest extends LocaGestTestCase
{
    private function expensePayload($property, int $amount, array $extra = []): array
    {
        return ['property_id' => $property->id, 'category_id' => ExpenseCategory::first()->id, 'amount' => $amount,
            'spent_at' => today()->toDateString(), 'method' => 'cash', 'funded_from' => 'main', ...$extra];
    }

    public function test_r10_manager_cannot_open_unassigned_property(): void
    {
        $owner = $this->owner();
        $a = $this->property($owner, ['name' => 'Immeuble A']);
        $b = $this->property($owner, ['name' => 'Immeuble B']);
        $manager = $this->manager($a, ['can_record_payments' => true]);

        $this->actingAs($manager)->getJson("/api/properties/{$a->id}")->assertOk();
        $this->getJson("/api/properties/{$b->id}")->assertForbidden();
        $this->getJson("/api/properties/{$b->id}/cash")->assertForbidden();
        $this->getJson('/api/properties')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Immeuble A');
        // Un gestionnaire ne modifie pas le bien et ne retire pas d'argent.
        $this->putJson("/api/properties/{$a->id}", ['name' => 'X', 'address' => 'Y', 'city' => 'Z'])->assertForbidden();
        $this->postJson("/api/properties/{$a->id}/cash/withdrawals", ['amount' => 1])->assertForbidden();
        $this->postJson('/api/properties', ['name' => 'X', 'address' => 'Y', 'city' => 'Z'])->assertForbidden();
    }

    public function test_permissions_are_enforced_per_property(): void
    {
        $owner = $this->owner();
        $lease = $this->lease($owner);
        $property = $lease->unit->property;
        $invoice = $lease->invoices()->first();

        // Sans la permission « paiements » : refus.
        $readonly = $this->manager($property);
        $this->actingAs($readonly)->getJson("/api/invoices/{$invoice->id}")->assertOk();
        $this->postJson("/api/invoices/{$invoice->id}/payments", ['amount' => 1000, 'paid_at' => today()->toDateString(), 'method' => 'cash'])->assertForbidden();
        $this->postJson('/api/expenses', $this->expensePayload($property, 1000))->assertForbidden();

        // Avec la permission : accepté.
        $cashier = $this->manager($property, ['can_record_payments' => true]);
        $this->actingAs($cashier)->postJson("/api/invoices/{$invoice->id}/payments", ['amount' => 1000, 'paid_at' => today()->toDateString(), 'method' => 'cash'])->assertCreated();
    }

    public function test_r11_manager_expense_above_threshold_is_pending_and_owner_notified(): void
    {
        Notification::fake();
        $owner = $this->owner(['approval_threshold' => 100000]);
        $property = $this->property($owner);
        $this->fund($property, 500000, $owner);
        $manager = $this->manager($property, ['can_record_expenses' => true]);

        // Sous le seuil : validée tout de suite.
        $this->actingAs($manager)->postJson('/api/expenses', $this->expensePayload($property, 50000))->assertCreated()->assertJsonPath('data.status', 'approved');
        // Au-dessus : en attente, absente des totaux, propriétaire notifié.
        $id = $this->postJson('/api/expenses', $this->expensePayload($property, 150000))
            ->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');
        $this->assertSame(450000, $property->balance(Fund::Main));
        Notification::assertSentTo($owner, ExpensePendingApproval::class);
        $this->actingAs($owner)->getJson('/api/dashboard')->assertJsonPath('pending_expenses_count', 1)->assertJsonPath('expenses_month', 50000);

        // Le propriétaire valide : l'argent sort.
        $this->postJson("/api/expenses/$id/approve")->assertOk()->assertJsonPath('data.status', 'approved');
        $this->assertSame(300000, $property->balance(Fund::Main));
    }

    public function test_r12_manager_cannot_approve_own_expense(): void
    {
        Notification::fake();
        $owner = $this->owner(['approval_threshold' => 100000]);
        $property = $this->property($owner);
        $this->fund($property, 500000, $owner);
        $m1 = $this->manager($property, ['can_record_expenses' => true]);
        $m2 = $this->manager($property, ['can_record_expenses' => true]);

        $id = $this->actingAs($m1)->postJson('/api/expenses', $this->expensePayload($property, 150000))->json('data.id');
        $this->postJson("/api/expenses/$id/approve")->assertUnprocessable()->assertJsonValidationErrors('expense');
        $this->postJson("/api/expenses/$id/reject")->assertUnprocessable();
        // Un autre gestionnaire « dépenses » peut valider.
        $this->actingAs($m2)->postJson("/api/expenses/$id/approve")->assertOk()->assertJsonPath('data.status', 'approved');
        // US 3.3-4 : l'auteur est informé de la décision
        Notification::assertSentTo($m1, ExpenseProcessed::class, fn ($n) => $n->approved);
    }

    public function test_rejected_expense_is_never_paid_and_manager_informed(): void
    {
        Notification::fake();
        $owner = $this->owner(['approval_threshold' => 10000]);
        $property = $this->property($owner);
        $this->fund($property, 100000, $owner);
        $manager = $this->manager($property, ['can_record_expenses' => true]);
        $id = $this->actingAs($manager)->postJson('/api/expenses', $this->expensePayload($property, 50000))->json('data.id');

        $this->actingAs($owner)->postJson("/api/expenses/$id/reject", ['reason' => 'Trop cher'])->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->postJson("/api/expenses/$id/approve")->assertUnprocessable();
        $this->assertSame(100000, $property->balance(Fund::Main));
        Notification::assertSentTo($manager, ExpenseProcessed::class, fn ($n) => ! $n->approved);
    }

    public function test_r21_second_approval_is_refused_when_cash_is_insufficient(): void
    {
        Notification::fake();
        $owner = $this->owner(['approval_threshold' => 10000]);
        $property = $this->property($owner);
        $this->fund($property, 100000, $owner);
        $manager = $this->manager($property, ['can_record_expenses' => true]);
        $e1 = $this->actingAs($manager)->postJson('/api/expenses', $this->expensePayload($property, 60000))->json('data.id');
        $e2 = $this->postJson('/api/expenses', $this->expensePayload($property, 60000))->json('data.id');

        $this->actingAs($owner)->postJson("/api/expenses/$e1/approve")->assertOk();
        $this->postJson("/api/expenses/$e2/approve")->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->assertSame(40000, $property->balance(Fund::Main));
        $this->assertDatabaseHas('expenses', ['id' => $e2, 'status' => 'pending']);
    }

    public function test_invitation_flow_creates_manager_account(): void
    {
        Mail::fake();
        $owner = $this->owner();
        $property = $this->property($owner);
        $url = $this->actingAs($owner)->postJson("/api/properties/{$property->id}/managers", [
            'email' => 'gerant@example.com', 'name' => 'Gérant', 'can_record_payments' => true, 'can_handle_maintenance' => true,
        ])->assertCreated()->assertJsonPath('status', 'invited')->json('url');
        $token = basename($url);

        $this->getJson('/api/managers')->assertOk()->assertJsonCount(1, 'invitations');
        auth()->forgetGuards();
        $this->getJson("/api/manager-invitations/$token")->assertOk()->assertJsonPath('property', $property->name);
        $this->postJson("/api/manager-invitations/$token/accept", ['name' => 'Paul Gérant', 'password' => 'secret123', 'password_confirmation' => 'secret123'])
            ->assertCreated()->assertJsonPath('data.role', 'manager')->assertJsonPath('data.managed_properties.0.can_record_payments', true);
        // Usage unique
        $this->postJson("/api/manager-invitations/$token/accept", ['name' => 'X', 'password' => 'secret123', 'password_confirmation' => 'secret123'])->assertStatus(410);

        $manager = User::where('email', 'gerant@example.com')->first();
        $this->assertTrue($manager->canAccessProperty($property, 'can_handle_maintenance'));
        $this->assertFalse($manager->canAccessProperty($property, 'can_record_expenses'));
        $this->assertNotNull(ManagerInvitation::first()->accepted_at);
    }

    public function test_owner_updates_and_removes_manager_history_kept(): void
    {
        Notification::fake();
        $owner = $this->owner();
        $lease = $this->lease($owner);
        $property = $lease->unit->property;
        $manager = $this->manager($property, ['can_record_payments' => true]);
        $invoice = $lease->invoices()->first();
        $this->actingAs($manager)->postJson("/api/invoices/{$invoice->id}/payments", ['amount' => 5000, 'paid_at' => today()->toDateString(), 'method' => 'cash'])->assertCreated();

        $this->actingAs($owner)->putJson("/api/properties/{$property->id}/managers/{$manager->id}", ['can_record_payments' => false, 'can_record_expenses' => true])->assertOk();
        $this->assertTrue($manager->canAccessProperty($property, 'can_record_expenses'));
        $this->deleteJson("/api/properties/{$property->id}/managers/{$manager->id}")->assertOk();
        $this->assertFalse($manager->fresh()->canAccessProperty($property));
        // F08 : les saisies restent ; F09 : le journal sait qui a fait quoi.
        $this->assertDatabaseHas('payments', ['recorded_by' => $manager->id, 'amount' => 5000]);
        $this->getJson('/api/activity')->assertOk()->assertJsonFragment(['action' => 'payment.recorded'])->assertJsonFragment(['action' => 'manager.removed']);
        // Un autre propriétaire ne voit pas ce journal
        $this->actingAs($this->owner())->getJson('/api/activity')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_r18_declared_payment_notifies_payment_managers(): void
    {
        Notification::fake();
        $owner = $this->owner();
        $lease = $this->lease($owner);
        $property = $lease->unit->property;
        $cashier = $this->manager($property, ['can_record_payments' => true]);
        $other = $this->manager($property, ['can_handle_maintenance' => true]);
        $tenantUser = User::factory()->create(['role' => 'tenant']);
        $lease->tenant->update(['user_id' => $tenantUser->id]);

        $this->actingAs($tenantUser)->postJson('/api/me/invoices/'.$lease->invoices()->first()->id.'/payments', [
            'amount' => 50000, 'paid_at' => today()->toDateString(), 'method' => 'mobile_money', 'reference' => 'MP123',
        ])->assertCreated();
        Notification::assertSentTo([$owner, $cashier], PaymentDeclared::class);
        Notification::assertNotSentTo($other, PaymentDeclared::class);
    }
}
