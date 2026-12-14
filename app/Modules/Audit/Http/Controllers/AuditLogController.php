<?php

namespace App\Modules\Audit\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Audit\Domain\Models\AuditEntry;
use App\Modules\Audit\Http\Resources\AuditEntryResource;
use App\Modules\Identity\Domain\Enums\Permission;
use App\Modules\Shared\Http\ListQuery;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()->hasPermissionTo(Permission::AuditView->value), 403);

        $validated = $request->validate([
            'causer' => ['nullable', 'integer'],
            'log' => ['nullable', 'in:administration,security'],
            'event' => ['nullable', 'string', 'max:40'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $list = ListQuery::fromRequest($request, ['created_at'], 'created_at', 'desc');

        $query = AuditEntry::query()
            ->with(['causer' => fn ($q) => $q->select(['id', 'name', 'email'])])
            ->when($validated['causer'] ?? null, fn ($q, $id) => $q->where('causer_type', (new User)->getMorphClass())->where('causer_id', $id))
            ->when($validated['log'] ?? null, fn ($q, $log) => $q->where('log_name', $log))
            ->when($validated['event'] ?? null, fn ($q, $event) => $q->where('event', $event))
            ->when($validated['from'] ?? null, fn ($q, $from) => $q->where('created_at', '>=', Carbon::parse($from, 'Africa/Luanda')->startOfDay()->utc()))
            ->when($validated['to'] ?? null, fn ($q, $to) => $q->where('created_at', '<=', Carbon::parse($to, 'Africa/Luanda')->endOfDay()->utc()))
            ->orderBy('created_at', $list->direction)
            ->orderBy('id', $list->direction);

        return Inertia::render('admin/audit/index', [
            'entries' => AuditEntryResource::collection($query->simplePaginate($list->perPage)->withQueryString()),
            'filters' => [...$list->toArray(), ...array_merge(['causer' => null, 'log' => '', 'event' => '', 'from' => '', 'to' => ''], array_filter($validated))],
            'causers' => User::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
