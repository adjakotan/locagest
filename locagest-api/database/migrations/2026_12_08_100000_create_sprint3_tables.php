<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Schéma LocaGest — Sprint 3 (lots 8, 9 et 11) : gestionnaires, invitations, budgets,
 * parts refacturées, dépenses récurrentes, journal d'activité, notifications.
 */
return new class extends Migration
{
    public function up(): void
    {
        // F06, F07 : gestionnaires d'un bien et permissions par bien (§5.2).
        Schema::create('property_managers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->boolean('can_record_payments')->default(false);
            $table->boolean('can_record_expenses')->default(false);
            $table->boolean('can_manage_leases')->default(false);
            $table->boolean('can_handle_maintenance')->default(false);
            $table->timestamps();
            $table->unique(['property_id', 'user_id']);
        });

        // F06 : invitation d'un gestionnaire par e-mail (lien à usage unique, expirant).
        Schema::create('manager_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('name')->nullable();
            $table->string('token')->unique(); // haché (sha256)
            $table->boolean('can_record_payments')->default(false);
            $table->boolean('can_record_expenses')->default(false);
            $table->boolean('can_manage_leases')->default(false);
            $table->boolean('can_handle_maintenance')->default(false);
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
            $table->index(['email', 'accepted_at']);
        });

        // F111 : budgets prévisionnels ; colonnes d'alerte pour ne notifier qu'une fois (80 %, 100 %).
        Schema::create('budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('expense_categories')->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month')->nullable(); // null = budget annuel
            $table->unsignedInteger('amount');
            $table->timestamp('alerted_80_at')->nullable();
            $table->timestamp('alerted_100_at')->nullable();
            $table->timestamps();
            $table->unique(['property_id', 'category_id', 'year', 'month']);
        });

        // F106 / RG24 : parts d'une dépense refacturée, en attente jusqu'à la prochaine facture.
        Schema::create('rebill_shares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_id')->constrained()->restrictOnDelete();
            $table->foreignId('lease_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('amount');
            $table->enum('status', ['pending', 'billed', 'cancelled'])->default('pending');
            $table->foreignId('invoice_item_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['lease_id', 'status']);
        });

        // F116 : modèles de dépenses récurrentes (ex. salaire du gardien).
        Schema::create('recurring_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('category_id')->constrained('expense_categories');
            $table->unsignedInteger('amount');
            $table->unsignedTinyInteger('day_of_month'); // 1–28
            $table->enum('method', ['cash', 'mobile_money', 'transfer'])->default('cash');
            $table->enum('funded_from', ['main', 'reserve'])->default('main');
            $table->string('supplier')->nullable();
            $table->string('description')->nullable();
            $table->boolean('active')->default(true);
            $table->date('last_generated_period')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->foreignId('recurring_expense_id')->nullable()->after('maintenance_request_id')->constrained()->nullOnDelete();
            $table->string('reject_reason')->nullable()->after('cancel_reason');
        });

        // F09 : journal d'activité — qui a saisi, modifié ou annulé quoi, et quand.
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete(); // propriétaire concerné
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete(); // auteur
            $table->foreignId('property_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 60);
            $table->string('subject_type', 60)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('description');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['owner_id', 'created_at']);
        });

        // Notifications internes (canal « database ») — L1, L3.
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('recurring_expense_id');
            $table->dropColumn('reject_reason');
        });
        foreach (['notifications', 'activity_logs', 'recurring_expenses', 'rebill_shares', 'budgets', 'manager_invitations', 'property_managers'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
