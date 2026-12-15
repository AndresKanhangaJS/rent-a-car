<?php

namespace App\Modules\Customers\Application\Actions;

use App\Models\User;
use App\Modules\Customers\Application\CustomerRules;
use App\Modules\Customers\Domain\Enums\CustomerType;
use App\Modules\Customers\Domain\Models\Customer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** RF-01 / RF-02 / CA-01: novo cliente activo; particular com carta passa a condutor principal (RN-03). */
class RegisterCustomer
{
    /**
     * @param  array<string, mixed>  $data  validado (CustomerRequest / importador)
     */
    public function handle(array $data, ?User $by): Customer
    {
        try {
            return DB::transaction(function () use ($data) {
                $type = CustomerType::from((string) $data['type']);
                $consent = (bool) ($data['marketing_consent'] ?? false);

                $customer = Customer::query()->create([
                    'branch_id' => (int) $data['branch_id'],
                    'type' => $type,
                    'name' => $data['name'],
                    'nif' => $data['nif'] ?? null,
                    'nif_normalized' => Customer::normalizeCode($data['nif'] ?? null),
                    'email' => $data['email'] ?? null,
                    'phone' => $data['phone'],
                    'phone_normalized' => Customer::normalizePhone((string) $data['phone']),
                    'address' => $data['address'],
                    'city' => $data['city'] ?? null,
                    'province' => $data['province'] ?? null,
                    'country' => $data['country'] ?? 'AO',
                    'marketing_consent' => $consent,
                    'marketing_consent_at' => now(), // RN-12: data da decisão (sim ou não)
                    'notes' => $data['notes'] ?? null,
                ]);

                if ($type === CustomerType::Company) {
                    $customer->company()->create([
                        'trade_name' => $data['trade_name'] ?? null,
                        'contact_name' => $data['contact_name'],
                        'contact_phone' => $data['contact_phone'] ?? null,
                        'contact_email' => $data['contact_email'] ?? null,
                    ]);

                    return $customer;
                }

                $customer->individual()->create([
                    'branch_id' => $customer->branch_id,
                    'birth_date' => $data['birth_date'],
                    'nationality' => $data['nationality'],
                    'id_document_type' => $data['id_document_type'],
                    'id_document_number' => $data['id_document_number'],
                    'id_document_number_normalized' => Customer::normalizeCode((string) $data['id_document_number']),
                    'id_document_country' => $data['id_document_country'],
                    'id_document_expires_on' => $data['id_document_expires_on'] ?? null,
                ]);

                if (($data['licence_number'] ?? null) !== null) {
                    $customer->drivers()->create([
                        'full_name' => $customer->name,
                        'birth_date' => $data['birth_date'],
                        'licence_number' => $data['licence_number'],
                        'licence_country' => $data['licence_country'],
                        'licence_issued_on' => $data['licence_issued_on'],
                        'licence_expires_on' => $data['licence_expires_on'],
                        'licence_categories' => $data['licence_categories'] ?? null,
                        'is_primary' => true,
                    ]);
                }

                return $customer;
            });
        } catch (UniqueConstraintViolationException $e) {
            throw CustomerRules::fromUniqueViolation($e);
        }
    }
}
