<?php

use App\Models\User;
use App\Modules\Billing\Application\Actions\OpenSeries;
use App\Modules\Billing\Application\Actions\SaveIssuer;
use App\Modules\Billing\Domain\Enums\DocumentType;
use App\Modules\Billing\Domain\Enums\SourceType;
use App\Modules\Billing\Domain\Models\Document;
use App\Modules\Identity\Domain\Enums\Role;
use App\Modules\Organization\Domain\Models\Branch;
use App\Modules\Payments\Application\Actions\RecordReservationPayment;
use App\Modules\Rentals\Application\Actions\CloseRental;
use App\Modules\Rentals\Domain\Models\RentalContract;

/** Chave RSA de teste, gerada uma vez por processo num ficheiro temporário (nunca no repositório). */
function billingTestKey(): string
{
    static $path = null;
    if ($path === null) {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);
        $path = tempnam(sys_get_temp_dir(), 'billing-key-');
        file_put_contents($path, $pem);
        register_shutdown_function(fn () => @unlink($path));
    }

    return $path;
}

/** Emitente fictício e séries FT, RC e NC activas (homologação) para a delegação. */
function billingSetup(Branch $branch, array $types = ['FT', 'RC', 'NC']): User
{
    config(['billing.signing_key_path' => billingTestKey(), 'billing.environment' => 'homologation', 'billing.agt_enabled' => false]);
    $finance = userWithRole(Role::Finance);
    app(SaveIssuer::class)->handle([
        'nif' => '5000000000', 'name' => 'Empresa de Teste, Lda', 'address' => 'Rua de Teste, 1', 'city' => 'Luanda', 'province' => 'Luanda',
        'country' => 'AO', 'vat_regime' => 'Geral', 'software_name' => 'Rent-a-Car', 'software_version' => '1.0', 'certificate_number' => null,
    ], $finance);
    $year = (int) now('Africa/Luanda')->format('Y');
    foreach ($types as $type) {
        app(OpenSeries::class)->handle($branch->id, DocumentType::from($type), $year, $finance);
    }

    return $finance;
}

/** Contrato de 3 dias devolvido e fechado, com pré-pagamento opcional na reserva. */
function closedContract(array $ctx, int $prepayment = 0): RentalContract
{
    $reservation = reserve($ctx, inHours(24), inHours(96));
    if ($prepayment > 0) {
        app(RecordReservationPayment::class)->handle($reservation->id, [
            'amount' => $prepayment, 'method' => 'transfer', 'reference' => 'TRF-1', 'branch_id' => $ctx['branch']->id,
        ], $ctx['agent']);
    }
    test()->travel(24)->hours();
    $contract = checkOutContract($ctx, openFromReservation($ctx, $reservation), $ctx['vehicles'][0]);
    test()->travel(72)->hours();
    $returned = checkInContract($ctx, $contract, 100);
    $manager = userWithRole(Role::BranchManager, [$ctx['branch']]);

    return app(CloseRental::class)->handle($returned, [], $manager, true)[0];
}

function contractInvoice(RentalContract $c): ?Document
{
    return Document::query()->withoutGlobalScopes()->where('source_type', SourceType::Contract)->where('source_id', $c->id)
        ->where('document_type', 'FT')->latest('id')->first();
}
