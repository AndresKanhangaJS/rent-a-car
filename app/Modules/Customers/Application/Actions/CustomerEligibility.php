<?php

namespace App\Modules\Customers\Application\Actions;

use App\Modules\Customers\Application\DocumentExpiry;
use App\Modules\Customers\Domain\Enums\CustomerStatus;
use App\Modules\Customers\Domain\Models\Customer;
use App\Modules\Customers\Domain\Models\Driver;

/**
 * API pública para Reservations/Rentals (RF-10, RN-04, RN-06, D5).
 * Elegível: activo, não bloqueado, documento válido; condutor activo, carta válida e ≥ 18 anos.
 */
class CustomerEligibility
{
    public function __construct(private readonly BlockedElsewhere $blockedElsewhere) {}

    /**
     * Versão por IDs para outros módulos (não expõe modelos). Condutor de outro cliente conta como inelegível.
     *
     * @return array{eligible: bool, reasons: list<string>, warnings: list<string>}
     */
    public function forIds(int $customerId, ?int $driverId = null): array
    {
        $customer = Customer::query()->withoutGlobalScopes()->findOrFail($customerId);
        $driver = $driverId === null ? null : Driver::query()->withoutGlobalScopes()->find($driverId);
        if ($driverId !== null && $driver === null) {
            return ['eligible' => false, 'reasons' => ['Condutor inexistente.'], 'warnings' => []];
        }

        return $this->handle($customer, $driver);
    }

    /**
     * @return array{eligible: bool, reasons: list<string>, warnings: list<string>}
     */
    public function handle(Customer $customer, ?Driver $driver = null): array
    {
        $customer->loadMissing('individual');
        $reasons = [];
        $warnings = [];

        if ($customer->status === CustomerStatus::Blocked) {
            $last = $customer->blocks()->with('reason:id,name')->where('action', 'block')->latest('id')->first();
            $reasons[] = 'Cliente bloqueado'.($last ? ': '.$last->reason->name : '').'.';
        } elseif ($customer->status === CustomerStatus::Inactive) {
            $reasons[] = 'Cliente inactivo.';
        }

        $document = DocumentExpiry::state($customer->individual?->id_document_expires_on);
        if ($document === DocumentExpiry::EXPIRED) {
            $reasons[] = 'Documento de identificação expirado.';
        } elseif ($document === DocumentExpiry::EXPIRING) {
            $warnings[] = 'Documento de identificação expira nos próximos 30 dias.';
        }

        if ($driver !== null) {
            if ($driver->customer_id !== $customer->id || ! $driver->is_active) {
                $reasons[] = 'Condutor inactivo ou de outro cliente.';
            }
            if ($driver->birth_date->age < Driver::MINIMUM_AGE) {
                $reasons[] = 'O condutor tem menos de 18 anos.';
            }

            $licence = DocumentExpiry::state($driver->licence_expires_on);
            if ($licence === DocumentExpiry::EXPIRED) {
                $reasons[] = 'Carta de condução expirada.';
            } elseif ($licence === DocumentExpiry::EXPIRING) {
                $warnings[] = 'Carta de condução expira nos próximos 30 dias.';
            }
        }

        foreach ($this->blockedElsewhere->handle($customer) as $reason) {
            $warnings[] = "Bloqueado noutra delegação: {$reason}.";
        }

        return ['eligible' => $reasons === [], 'reasons' => $reasons, 'warnings' => $warnings];
    }
}
