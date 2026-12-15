<?php

namespace App\Modules\Shared\Import;

use App\Models\User;

/**
 * Importador de um tipo de registo (ADR 009). Cada módulo regista os seus em ImportRegistry.
 * Uma instância nova é criada por ficheiro, pelo que pode guardar estado entre linhas
 * (ex.: detectar duplicados dentro do próprio ficheiro).
 */
interface Importer
{
    /** Identificador estável, ex.: `fleet.vehicles`. */
    public function type(): string;

    public function label(): string;

    public function authorize(User $user): bool;

    /**
     * Colunas do modelo, por ordem: chave => [header, example, required].
     *
     * @return array<string, array{header: string, example: string, required: bool}>
     */
    public function columns(): array;

    /**
     * Valida e converte uma linha (chaves = chaves de columns()).
     * Devolve [dados prontos a gravar, erros por chave de coluna].
     *
     * @param  array<string, string>  $row
     * @return array{0: array<string, mixed>|null, 1: array<string, string>}
     */
    public function validate(array $row, User $user): array;

    /**
     * Grava as linhas validadas (já dentro de uma transacção).
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public function store(array $rows, User $user): void;
}
