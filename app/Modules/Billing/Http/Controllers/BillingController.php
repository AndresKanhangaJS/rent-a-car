<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Billing\Application\Actions\CancelDocument;
use App\Modules\Billing\Application\Actions\IssueCreditNote;
use App\Modules\Billing\Application\Actions\IssuePending;
use App\Modules\Billing\Application\Actions\IssueReceipt;
use App\Modules\Billing\Domain\Enums\AgtStatus;
use App\Modules\Billing\Domain\Enums\DocumentStatus;
use App\Modules\Billing\Domain\Enums\DocumentType;
use App\Modules\Billing\Domain\Enums\Environment;
use App\Modules\Billing\Domain\Models\Document;
use App\Modules\Billing\Domain\Models\DocumentLine;
use App\Modules\Billing\Domain\Models\PendingDocument;
use App\Modules\Billing\Domain\Models\ReceiptItem;
use App\Modules\Billing\Http\Requests\CancelDocumentRequest;
use App\Modules\Billing\Http\Requests\CreditNoteRequest;
use App\Modules\Billing\Infrastructure\QrCode;
use App\Modules\Identity\Application\ActiveBranch;
use App\Modules\Organization\Application\BranchAccess;
use App\Modules\Organization\Domain\Models\Branch;
use App\Modules\Shared\Http\ListQuery;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Spec Facturação §8. Regras nas Actions; autorização na DocumentPolicy. */
class BillingController extends Controller
{
    private const string TZ = 'Africa/Luanda';

    public function __construct(private readonly BranchAccess $access) {}

    /** RF-11: documentos de uma delegação. */
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Document::class);
        [$branchId, $branches] = $this->branchContext($request);
        $filters = [
            'type' => DocumentType::tryFrom($request->string('type')->toString())->value ?? '',
            'status' => DocumentStatus::tryFrom($request->string('status')->toString())->value ?? '',
            'agt' => AgtStatus::tryFrom($request->string('agt')->toString())->value ?? '',
            'from' => self::date($request->string('from')->toString()),
            'to' => self::date($request->string('to')->toString()),
        ];

        $list = ListQuery::fromRequest($request, ['issued_at', 'document_no', 'gross_total'], 'issued_at', 'desc');
        $page = Document::query()->where('branch_id', $branchId)
            ->when($filters['type'] !== '', fn (Builder $q) => $q->where('document_type', $filters['type']))
            ->when($filters['status'] !== '', fn (Builder $q) => $q->where('status', $filters['status']))
            ->when($filters['agt'] !== '', fn (Builder $q) => $q->where('agt_status', $filters['agt']))
            ->when($filters['from'] !== '', fn (Builder $q) => $q->where('issued_at', '>=', CarbonImmutable::parse($filters['from'], self::TZ)->startOfDay()->utc()))
            ->when($filters['to'] !== '', fn (Builder $q) => $q->where('issued_at', '<=', CarbonImmutable::parse($filters['to'], self::TZ)->endOfDay()->utc()))
            ->when($list->search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('document_no', 'like', addcslashes(mb_strtoupper($list->search), '%_\\').'%')
                ->orWhere('customer_name', 'like', addcslashes($list->search, '%_\\').'%')
                ->orWhere('source_reference', 'like', addcslashes(mb_strtoupper($list->search), '%_\\').'%')))
            ->orderBy($list->sort, $list->direction)->orderByDesc('id')->paginate($list->perPage)->withQueryString();

        return Inertia::render('billing/index', [
            'documents' => $page->through(fn (Document $d) => self::row($d)),
            'filters' => [...$list->toArray(), ...$filters, 'branch' => (string) $branchId],
            'options' => [
                'branches' => $branches, 'types' => DocumentType::options(), 'statuses' => DocumentStatus::options(), 'agt' => AgtStatus::options(),
            ],
            'environment' => Environment::current()->label(),
            'pendingCount' => PendingDocument::query()->where('branch_id', $branchId)->whereNull('resolved_at')->count(),
        ]);
    }

    public function show(Request $request, Document $document): Response
    {
        Gate::authorize('view', $document);
        $user = self::user($request);
        $d = $document->load(['lines', 'issuedBy:id,name', 'cancelledBy:id,name']);

        $credited = DocumentLine::query()->whereIn('origin_line_id', $d->lines->pluck('id'))
            ->whereIn('document_id', Document::query()->withoutGlobalScopes()->select('id')->where('status', DocumentStatus::Issued))
            ->groupBy('origin_line_id')->pluck(DB::raw('sum(gross)'), 'origin_line_id')->map(fn ($v) => (int) $v);

        // Documentos ligados: da factura, os recibos e notas de crédito; do recibo ou da NC, a factura.
        $related = Document::query()->withoutGlobalScopes()
            ->where(fn (Builder $q) => $q->where('related_document_id', $d->id)->when($d->related_document_id !== null, fn (Builder $w) => $w->orWhere('id', $d->related_document_id)))
            ->orderBy('issued_at')->get()->map(fn (Document $r) => [...self::row($r), 'visible' => $this->access->canAccess($user, $r->branch_id)]);

        $isInvoice = $d->document_type === DocumentType::Invoice;

        return Inertia::render('billing/show', [
            'document' => [
                ...self::row($d), 'customer_nif' => $d->customer_nif, 'customer_address' => $d->customer_address,
                'net_total' => $d->net_total, 'tax_total' => $d->tax_total, 'reason' => $d->reason, 'cancel_reason' => $d->cancel_reason,
                'cancelled_at' => $d->cancelled_at?->toIso8601String(), 'cancelled_by' => $d->cancelledBy?->name,
                'issued_by' => $d->issuedBy->name ?? 'Sistema', 'hash_excerpt' => QrCode::hashExcerpt($d->hash),
                'open' => $isInvoice && $d->isValid() ? app(IssueReceipt::class)->open($d) : null,
            ],
            'lines' => $d->lines->map(fn (DocumentLine $l) => [
                'id' => $l->id, 'description' => $l->description, 'quantity' => $l->quantity, 'unit_price' => $l->unit_price,
                'net' => $l->net, 'tax_rate_bp' => $l->tax_rate_bp, 'tax_amount' => $l->tax_amount, 'gross' => $l->gross,
                'exemption' => $l->exemption_code === null ? null : "{$l->exemption_code} {$l->exemption_reason}",
                'available' => $l->gross - (int) ($credited[$l->id] ?? 0),
            ])->values(),
            'related' => $related->values(),
            'can' => [
                'creditNote' => $isInvoice && $d->isValid() && $user->can('creditNote', $d),
                'cancel' => $d->isValid() && $d->document_type !== DocumentType::Receipt && $d->agt_status->allowsCancel() && $user->can('cancel', $d),
            ],
        ]);
    }

    /** RF-08: original na primeira impressão; depois, segunda via. */
    public function print(Request $request, Document $document): Response
    {
        Gate::authorize('view', $document);
        $d = $document->load('lines');
        $copy = $d->printed_at !== null;
        if (! $copy) {
            $d->fill(['printed_at' => now()])->save();
        }
        activity('billing')->event('printed')->performedOn($d)->causedBy(self::user($request))
            ->withProperties(['copy' => $copy])->log("Documento {$d->document_no} impresso".($copy ? ' (segunda via)' : ''));

        $taxes = $d->lines->groupBy('tax_rate_bp')->map(fn ($g, $rate) => [
            'rate_bp' => (int) $rate, 'net' => (int) $g->sum('net'), 'tax' => (int) $g->sum('tax_amount'),
        ])->values();
        $paid = $d->document_type === DocumentType::Receipt
            ? ReceiptItem::query()->where('receipt_id', $d->id)->with('invoice:id,document_no,gross_total')->get()
                ->map(fn (ReceiptItem $i) => ['document_no' => $i->invoice->document_no, 'gross_total' => $i->invoice->gross_total, 'amount' => $i->amount])->values()
            : [];

        return Inertia::render('billing/print', [
            'document' => [
                ...self::row($d), 'issuer' => $d->issuer, 'customer_nif' => $d->customer_nif, 'customer_address' => $d->customer_address,
                'net_total' => $d->net_total, 'tax_total' => $d->tax_total, 'reason' => $d->reason, 'cancel_reason' => $d->cancel_reason,
                'related_no' => $d->related?->document_no, 'hash_excerpt' => QrCode::hashExcerpt($d->hash), 'hash_control' => $d->hash_control,
                'test' => $d->environment === Environment::Homologation,
            ],
            'lines' => $d->lines->map(fn (DocumentLine $l) => $l->only(['description', 'quantity', 'unit_price', 'net', 'tax_rate_bp', 'tax_amount', 'gross', 'exemption_code', 'exemption_reason']))->values(),
            'taxes' => $taxes,
            'receiptItems' => $paid,
            'copy' => $copy,
            'qr' => QrCode::svg($d),
        ]);
    }

    public function creditNote(CreditNoteRequest $request, Document $document, IssueCreditNote $issue): RedirectResponse
    {
        $note = $issue->handle($document, (string) $request->validated('reason'), $request->amounts(), self::user($request));
        self::toast("Nota de crédito {$note->document_no} emitida.");

        return to_route('billing.documents.show', $note->id);
    }

    public function cancel(CancelDocumentRequest $request, Document $document, CancelDocument $cancel): RedirectResponse
    {
        $d = $cancel->handle($document, (string) $request->validated('reason'), self::user($request));
        self::toast("Documento {$d->document_no} anulado.");

        return back();
    }

    /** RF-16. */
    public function pending(Request $request): Response
    {
        Gate::authorize('viewAny', Document::class);
        [$branchId, $branches] = $this->branchContext($request);
        $list = ListQuery::fromRequest($request, ['created_at', 'reference'], 'created_at', 'desc');
        $page = PendingDocument::query()->where('branch_id', $branchId)->whereNull('resolved_at')
            ->when($list->search !== '', fn (Builder $q) => $q->where('reference', 'like', addcslashes(mb_strtoupper($list->search), '%_\\').'%'))
            ->orderBy($list->sort, $list->direction)->orderByDesc('id')->paginate($list->perPage)->withQueryString();

        return Inertia::render('billing/pending', [
            'pending' => $page->through(fn (PendingDocument $p) => [
                'id' => $p->id, 'source' => $p->source_type->label(), 'reference' => $p->reference, 'reason' => $p->reason,
                'created_at' => $p->created_at?->toIso8601String(), 'updated_at' => $p->updated_at?->toIso8601String(),
            ]),
            'filters' => [...$list->toArray(), 'branch' => (string) $branchId],
            'options' => ['branches' => $branches],
            'canIssue' => self::user($request)->can('issueInBranch', [Document::class, $branchId]),
        ]);
    }

    public function issuePending(Request $request, PendingDocument $pending, IssuePending $issue): RedirectResponse
    {
        $user = self::user($request);
        Gate::authorize('issueInBranch', [Document::class, $pending->branch_id]);
        $document = $issue->handle($pending, $user);
        self::toast($document === null ? 'Nada a emitir: o valor já está liquidado.' : "Documento {$document->document_no} emitido.");

        return back();
    }

    /** @return array<string, mixed> */
    private static function row(Document $d): array
    {
        return [
            'id' => $d->id, 'document_no' => $d->document_no, 'type' => $d->document_type->value, 'type_label' => $d->document_type->label(),
            'status' => $d->status->value, 'status_label' => $d->status->label(), 'agt_status' => $d->agt_status->value,
            'agt_label' => $d->agt_status->label(), 'issued_at' => $d->issued_at->toIso8601String(), 'customer' => $d->customer_name,
            'source_reference' => $d->source_reference, 'gross_total' => $d->gross_total, 'currency' => $d->currency,
            'environment' => $d->environment->value,
        ];
    }

    private static function date(string $value): string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : '';
    }

    /** @return array{0: int, 1: list<array{value: string, label: string}>} */
    private function branchContext(Request $request): array
    {
        $user = self::user($request);
        $branches = $this->access->selectableBranches($user);
        $requested = $request->integer('branch');
        $active = app(ActiveBranch::class)->get($user);
        $id = $requested > 0 ? $requested : ($active !== null ? $active->id : ($branches->first()->id ?? 0));
        abort_if($id > 0 && ! $this->access->canAccess($user, $id), 403);

        return [$id, array_values($branches->map(fn (Branch $b) => ['value' => (string) $b->id, 'label' => $b->name])->all())];
    }

    private static function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    public static function toast(string $message): void
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);
    }
}
