<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Exceptions\HttpResponseException;

abstract class Controller
{
    /**
     * Pagine en gardant les filtres. Une page au-delà de la dernière renvoie sur
     * la dernière page existante plutôt que sur une liste vide.
     *
     * @param  Builder<*>|Relation<*, *, *>  $query
     */
    protected function paginated(Builder|Relation $query, int $perPage): LengthAwarePaginator
    {
        $paginator = $query->paginate($perPage)->withQueryString();

        if ($paginator->currentPage() > $paginator->lastPage()) {
            throw new HttpResponseException(redirect($paginator->url($paginator->lastPage())));
        }

        return $paginator;
    }
}
