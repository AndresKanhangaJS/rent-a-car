<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Billing\Application\Actions\OpenSeries;
use App\Modules\Billing\Application\Actions\SaveIssuer;
use App\Modules\Billing\Application\Actions\SaveTaxExemption;
use App\Modules\Billing\Application\Actions\VerifyChain;
use App\Modules\Billing\Domain\Enums\DocumentType;
use App\Modules\Billing\Domain\Enums\Environment;
use App\Modules\Billing\Domain\Exceptions\CannotIssue;
use App\Modules\Billing\Domain\Models\Document;
use App\Modules\Billing\Domain\Models\Issuer;
use App\Modules\Billing\Domain\Models\Series;
use App\Modules\Billing\Domain\Models\TaxExemption;
use App\Modules\Billing\Http\Requests\IssuerRequest;
use App\Modules\Billing\Http\Requests\SeriesRequest;
use App\Modules\Billing\Http\Requests\TaxExemptionRequest;
use App\Modules\Organization\Domain\Models\Branch;
use App\Modules\Shared\Http\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Spec Facturação RF-01, RF-02, RF-09, RF-13 (sede, global). */
class BillingSettingsController extends Controller
{
    public function series(Request $request): Response
    {
        Gate::authorize('manageSeries', Document::class);
        $list = ListQuery::fromRequest($request, ['year', 'code', 'document_type'], 'year', 'desc');
        $branch = $request->integer('branch');
        $page = Series::query()->withoutGlobalScopes()->with('branch:id,name')
            ->where('environment', Environment::current())
            ->when($branch > 0, fn (Builder $q) => $q->where('branch_id', $branch))
            ->when($list->search !== '', fn (Builder $q) => $q->where('code', 'like', addcslashes(mb_strtoupper($list->search), '%_\\').'%'))
            ->orderBy($list->sort, $list->direction)->orderBy('code')->orderBy('document_type')->paginate($list->perPage)->withQueryString();
        $year = (int) now('Africa/Luanda')->format('Y');

        return Inertia::render('billing/series', [
            'series' => $page->through(fn (Series $s) => [
                'id' => $s->id, 'branch' => $s->branch->name, 'type' => $s->document_type->value, 'type_label' => $s->document_type->label(),
                'code' => $s->code, 'year' => $s->year, 'status' => $s->status->value, 'status_label' => $s->status->label(),
                'last_number' => $s->last_number, 'last_issued_at' => $s->last_issued_at?->toIso8601String(),
            ]),
            'filters' => [...$list->toArray(), 'branch' => $branch > 0 ? (string) $branch : ''],
            'options' => [
                'branches' => Branch::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])
                    ->map(fn (Branch $b) => ['value' => (string) $b->id, 'label' => $b->name])->values(),
                'types' => DocumentType::options(),
                'years' => [['value' => (string) $year, 'label' => (string) $year], ['value' => (string) ($year + 1), 'label' => (string) ($year + 1)]],
            ],
            'environment' => Environment::current()->label(),
        ]);
    }

    public function storeSeries(SeriesRequest $request, OpenSeries $open): RedirectResponse
    {
        $s = $open->handle($request->integer('branch_id'), DocumentType::from($request->string('document_type')->toString()), $request->integer('year'), self::user($request));
        BillingController::toast("Série {$s->code} ({$s->document_type->label()}) criada.");

        return back();
    }

    /** RF-09 / CA-13. */
    public function verify(Series $series, VerifyChain $verify): RedirectResponse
    {
        Gate::authorize('manageSeries', Document::class);
        try {
            $result = $verify->handle($series);
        } catch (CannotIssue $x) {
            throw ValidationException::withMessages(['series' => $x->getMessage()]);
        }
        if ($result['invalid'] !== null) {
            throw ValidationException::withMessages(['series' => "A cadeia da série {$series->code} falha em {$result['invalid']}."]);
        }
        BillingController::toast("Série {$series->code}: {$result['checked']} documentos verificados, cadeia válida.");

        return back();
    }

    public function settings(Request $request): Response
    {
        Gate::authorize('manageSettings', Document::class);
        $issuer = Issuer::current();

        return Inertia::render('billing/settings', [
            'issuer' => $issuer?->only(['nif', 'name', 'address', 'city', 'province', 'country', 'vat_regime', 'software_name', 'software_version', 'certificate_number']),
            'exemptions' => TaxExemption::query()->orderBy('tax_code')->orderByDesc('valid_from')->limit(200)->get()
                ->map(fn (TaxExemption $e) => [
                    'id' => $e->id, 'code' => $e->code, 'tax_code' => $e->tax_code, 'description' => $e->description, 'legal_basis' => $e->legal_basis,
                    'valid_from' => $e->valid_from->toDateString(), 'valid_to' => $e->valid_to?->toDateString(), 'is_active' => $e->is_active,
                ])->values(),
            'environment' => Environment::current()->label(),
        ]);
    }

    public function saveIssuer(IssuerRequest $request, SaveIssuer $save): RedirectResponse
    {
        $save->handle($request->validated(), self::user($request));
        BillingController::toast('Dados do emitente guardados.');

        return back();
    }

    public function storeExemption(TaxExemptionRequest $request, SaveTaxExemption $save): RedirectResponse
    {
        $save->handle(null, $request->validated());
        BillingController::toast('Motivo de isenção guardado.');

        return back();
    }

    public function updateExemption(TaxExemptionRequest $request, TaxExemption $exemption, SaveTaxExemption $save): RedirectResponse
    {
        $save->handle($exemption, $request->validated());
        BillingController::toast('Motivo de isenção guardado.');

        return back();
    }

    private static function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
