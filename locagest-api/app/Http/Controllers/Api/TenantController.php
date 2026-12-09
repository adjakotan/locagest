<?php

namespace App\Http\Controllers\Api;

use App\Enums\InvoiceStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTenantRequest;
use App\Http\Resources\InvoiceResource;
use App\Http\Resources\PaymentResource;
use App\Http\Resources\TenantResource;
use App\Mail\TenantInvitationMail;
use App\Models\Payment;
use App\Models\Tenant;
use App\Services\ImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** F20–F22 : locataires ; F04 : invitation. */
class TenantController extends Controller
{
    private const BALANCE_SQL = '(select coalesce(sum(i.amount_due - i.amount_paid),0) from invoices i join leases l on l.id = i.lease_id where l.tenant_id = tenants.id and i.status != ?) as balance_due';

    /** F21 : recherche par nom ou téléphone. */
    public function index(Request $request)
    {
        $tenants = Tenant::visibleTo($request->user())
            ->select('tenants.*')
            ->selectRaw(self::BALANCE_SQL, [InvoiceStatus::Paid->value])
            ->when($request->query('search'), fn ($q, $s) => $q->where(fn ($q) => $q->where('full_name', 'like', "%$s%")->orWhere('phone', 'like', "%$s%")))
            ->with('activeLease.unit.property')
            ->orderBy('full_name')
            ->paginate($request->integer('per_page', 20));

        return TenantResource::collection($tenants);
    }

    public function store(StoreTenantRequest $request): JsonResponse
    {
        $data = $request->validated();
        unset($data['owner_id']);
        $tenant = Tenant::create([...$data, 'owner_id' => $request->tenantOwnerId()]);

        return (new TenantResource($tenant))->response()->setStatusCode(201);
    }

    /** F22 : fiche avec baux, factures, paiements, solde dû. */
    public function show(Tenant $tenant): JsonResponse
    {
        $this->authorize('view', $tenant);
        $tenant->load(['leases' => fn ($q) => $q->with('unit.property')->latest('start_date'), 'activeLease.unit.property']);
        $tenant->balance_due = $tenant->balanceDue();

        $invoices = $tenant->invoices()->with('lease.unit.property')->latest('period')->limit(24)->get();
        $payments = Payment::whereIn('invoice_id', $tenant->invoices()->select('invoices.id'))
            ->latest('paid_at')->limit(24)->get();

        return response()->json([
            'data' => new TenantResource($tenant),
            'invoices' => InvoiceResource::collection($invoices),
            'payments' => PaymentResource::collection($payments),
        ]);
    }

    public function update(StoreTenantRequest $request, Tenant $tenant): TenantResource
    {
        $this->authorize('update', $tenant);
        $data = $request->validated();
        unset($data['owner_id']);
        $tenant->update($data);

        return new TenantResource($tenant);
    }

    /** US 3.5 : import de locataires (CSV / Excel) ; lignes en erreur et doublons listés sans bloquer les autres. */
    public function import(Request $request, ImportService $importer): JsonResponse
    {
        abort_unless($request->user()->isOwner(), 403, 'Seul le propriétaire importe des locataires.');
        $request->validate(['file' => ['required', 'file', 'max:5120', 'mimes:csv,txt,xlsx,xls,ods']], ['file.mimes' => 'Format refusé : envoyez un fichier CSV ou Excel (.xlsx).']);
        $result = $importer->tenants($request->user()->id, $request->file('file'), $request->user());

        return response()->json(['message' => $result['created'].' locataire(s) importé(s)'.($result['skipped'] ? ', '.$result['skipped'].' ligne(s) ignorée(s).' : '.'), ...$result], $result['created'] ? 201 : 200);
    }

    /** F04 : invitation par e-mail ; lien à usage unique valable 7 jours. */
    public function invite(Tenant $tenant): JsonResponse
    {
        $this->authorize('update', $tenant);
        if ($tenant->user_id) {
            throw ValidationException::withMessages(['tenant' => 'Ce locataire a déjà un compte.']);
        }
        if (! $tenant->email) {
            throw ValidationException::withMessages(['email' => 'Renseignez l\'e-mail du locataire avant de l\'inviter.']);
        }

        $token = Str::random(48);
        DB::table('tenants')->where('id', $tenant->id)->update([
            'invitation_token' => hash('sha256', $token),
            'invitation_expires_at' => now()->addDays(7),
        ]);

        $url = rtrim(config('app.frontend_url'), '/').'/invitation/'.$token;
        Mail::to($tenant->email)->send(new TenantInvitationMail($tenant, $url));

        return response()->json(['message' => 'Invitation envoyée à '.$tenant->email.'.', 'url' => app()->isProduction() ? null : $url]);
    }
}
