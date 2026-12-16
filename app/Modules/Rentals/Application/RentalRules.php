<?php

namespace App\Modules\Rentals\Application;

use App\Modules\Customers\Application\Actions\CustomerDirectory;
use App\Modules\Customers\Application\Actions\CustomerEligibility;
use App\Modules\Rentals\Domain\Enums\ContractStatus;
use App\Modules\Rentals\Domain\Models\RentalContract;
use Illuminate\Validation\ValidationException;

/** Regras partilhadas pelas Actions de Contratos (RN-01, RN-02, RN-15). */
class RentalRules
{
    public const int MAX_ADDITIONAL_DRIVERS = 5;

    public function __construct(
        private readonly CustomerDirectory $customers,
        private readonly CustomerEligibility $eligibility,
    ) {}

    /**
     * RN-01 / RN-02: cliente da delegação e activo; condutores activos do cliente. No check-out exige o condutor principal
     * e a elegibilidade completa de todos os condutores.
     *
     * @param  list<int>  $additional
     * @return list<string> avisos
     */
    public function assertParties(int $branchId, int $customerId, ?int $driverId, array $additional, bool $checkingOut): array
    {
        $profile = $this->customers->profile($customerId);
        if ($profile === null || $profile['branch_id'] !== $branchId) {
            self::fail('customer_id', 'O cliente tem de pertencer à delegação de levantamento.');
        }
        if ($profile['status'] !== 'active') {
            self::fail('customer_id', 'O cliente está inactivo ou bloqueado.');
        }

        $active = array_column($profile['drivers'], 'value');
        if ($driverId === null && $checkingOut) {
            self::fail('driver_id', 'Indique o condutor principal.');
        }
        foreach ([$driverId, ...$additional] as $id) {
            if ($id !== null && ! in_array((string) $id, $active, true)) {
                self::fail($id === $driverId ? 'driver_id' : 'additional_drivers', 'O condutor não está activo ou é de outro cliente.');
            }
        }
        if (in_array($driverId, $additional, true) || count(array_unique($additional)) !== count($additional)) {
            self::fail('additional_drivers', 'Os condutores adicionais não podem repetir o condutor principal.');
        }
        if (count($additional) > self::MAX_ADDITIONAL_DRIVERS) {
            self::fail('additional_drivers', 'No máximo '.self::MAX_ADDITIONAL_DRIVERS.' condutores adicionais.');
        }

        $main = $this->eligibility->forIds($customerId, $driverId);
        if ($checkingOut && ! $main['eligible']) {
            self::fail('driver_id', 'Não é possível entregar a viatura: '.implode(' ', $main['reasons']));
        }
        $warnings = $main['warnings'];
        foreach ($additional as $id) {
            $result = $this->eligibility->forIds($customerId, $id);
            if ($checkingOut && ! $result['eligible']) {
                self::fail('additional_drivers', 'Condutor adicional não elegível: '.implode(' ', $result['reasons']));
            }
        }

        return $warnings;
    }

    /** RN-15: só no estado indicado; finais são imutáveis. */
    public static function assertStatus(RentalContract $contract, ContractStatus ...$allowed): void
    {
        if (! in_array($contract->status, $allowed, true)) {
            self::fail('contract', "Não é possível fazer esta operação num contrato «{$contract->status->label()}».");
        }
    }

    public static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
