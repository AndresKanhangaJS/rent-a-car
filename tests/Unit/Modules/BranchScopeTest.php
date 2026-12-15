<?php

use App\Modules\Identity\Domain\Enums\Role;
use App\Modules\Organization\Domain\Concerns\BelongsToBranch;
use App\Modules\Organization\Domain\Models\Branch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class ScopedRecord extends Model
{
    use BelongsToBranch;

    protected $table = 'scoped_records';

    protected $guarded = [];
}

beforeEach(function () {
    Schema::create('scoped_records', function (Blueprint $table) {
        $table->id();
        $table->foreignId('branch_id');
        $table->timestamps();
    });
});

afterEach(fn () => Schema::dropIfExists('scoped_records'));

// T-11 / CA-04
test('branch scope limits local roles to their branches', function () {
    [$a, $b, $c] = Branch::factory()->count(3)->create()->all();
    foreach ([$a, $b, $c] as $branch) {
        ScopedRecord::query()->create(['branch_id' => $branch->id]);
    }

    Auth::login(userWithRole(Role::CounterAgent, [$a, $b]));

    expect(ScopedRecord::query()->pluck('branch_id')->sort()->values()->all())->toBe([$a->id, $b->id])
        ->and(ScopedRecord::query()->find(ScopedRecord::query()->withoutGlobalScopes()->where('branch_id', $c->id)->value('id')))->toBeNull();
});

test('branch scope does not filter global roles or system context', function () {
    Branch::factory()->count(3)->create()->each(fn ($b) => ScopedRecord::query()->create(['branch_id' => $b->id]));

    expect(ScopedRecord::query()->count())->toBe(3);

    Auth::login(userWithRole(Role::Auditor));
    expect(ScopedRecord::query()->count())->toBe(3);
});
