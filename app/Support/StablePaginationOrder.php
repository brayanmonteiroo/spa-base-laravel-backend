<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class StablePaginationOrder
{
    /**
     * Aplica ORDER BY com desempate por id para paginação estável.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function apply(Builder $query, string $column, string $direction): Builder
    {
        $query->orderBy($column, $direction);

        if ($column !== 'id') {
            $query->orderBy('id', $direction);
        }

        return $query;
    }
}
