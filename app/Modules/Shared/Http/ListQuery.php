<?php

namespace App\Modules\Shared\Http;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Parâmetros normalizados de listagem (pesquisa, ordenação, paginação) com whitelist de colunas.
 * Nunca interpola input do utilizador em SQL: colunas de ordenação vêm sempre da whitelist.
 */
final readonly class ListQuery
{
    public const int DEFAULT_PER_PAGE = 25;

    public const int MAX_PER_PAGE = 100;

    /**
     * @param  'asc'|'desc'  $direction
     */
    private function __construct(
        public string $search,
        public string $sort,
        public string $direction,
        public int $perPage,
    ) {}

    /**
     * @param  list<string>  $sortable
     * @param  'asc'|'desc'  $defaultDirection
     */
    public static function fromRequest(Request $request, array $sortable, string $defaultSort, string $defaultDirection = 'asc'): self
    {
        $sort = $request->string('sort')->toString();
        $direction = strtolower($request->string('direction')->toString());

        return new self(
            search: mb_substr(trim($request->string('search')->toString()), 0, 100),
            sort: in_array($sort, $sortable, true) ? $sort : $defaultSort,
            direction: $direction === 'asc' || $direction === 'desc' ? $direction : $defaultDirection,
            perPage: max(1, min(self::MAX_PER_PAGE, $request->integer('per_page', self::DEFAULT_PER_PAGE))),
        );
    }

    /**
     * Pesquisa "contém" em várias colunas (escapando wildcards LIKE).
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $columns
     * @return Builder<TModel>
     */
    public function applySearch(Builder $query, array $columns): Builder
    {
        if ($this->search === '') {
            return $query;
        }

        $term = '%'.addcslashes($this->search, '%_\\').'%';

        return $query->where(function (Builder $q) use ($columns, $term) {
            foreach ($columns as $column) {
                $q->orWhere($column, 'like', $term);
            }
        });
    }

    /**
     * @return array{search: string, sort: string, direction: string, per_page: int}
     */
    public function toArray(): array
    {
        return ['search' => $this->search, 'sort' => $this->sort, 'direction' => $this->direction, 'per_page' => $this->perPage];
    }
}
