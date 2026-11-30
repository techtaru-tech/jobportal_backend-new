<?php

namespace App\Http\Controllers\Api\Admin\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * The filters every admin list shares: place (`region` = state, `city`) and
 * a date window (`from`, `to`, both Y-m-d and inclusive).
 *
 * `region` rather than `state` because several lists already use `state`
 * for their own status filter.
 *
 * Where a person is: a job seeker by their home state / city; an employer by
 * their company's city or the place of the jobs they post. Companies store a
 * city only, so a state matches the cities listed under it in
 * config/india_locations.php.
 */
trait AdminListFilters
{
    /** @return array{0: string, 1: string} [state, city] */
    protected function place(Request $request): array
    {
        return [
            trim((string) $request->query('region', '')),
            trim((string) $request->query('city', '')),
        ];
    }

    /** @return array<int, string> */
    protected function citiesOf(string $state): array
    {
        return config('india_locations')[$state] ?? [];
    }

    /** Postings (or anything with `state` / `city` columns) in the place. */
    protected function wherePlaceColumns(Builder $query, string $state, string $city, string $stateColumn = 'state', string $cityColumn = 'city'): void
    {
        if ($state !== '') {
            $query->where($stateColumn, $state);
        }
        if ($city !== '') {
            $query->where($cityColumn, $city);
        }
    }

    /** Companies in the place: by their own city, or where their jobs are. */
    protected function whereCompanyPlace(Builder $query, string $state, string $city): void
    {
        $cities = $city !== '' ? [$city] : $this->citiesOf($state);

        $query->where(fn (Builder $w) => $w
            ->whereIn('city', $cities)
            ->orWhereHas('jobPostings', fn (Builder $j) => $this->wherePlaceColumns($j, $state, $city)));
    }

    /** Accounts (a `users` query) in the place, job seekers and employers alike. */
    protected function whereUserPlace(Builder $query, string $state, string $city): void
    {
        $query->where(fn (Builder $w) => $w
            ->whereHas('candidateProfile', fn (Builder $p) => $this->wherePlaceColumns($p, $state, $city, 'home_state', 'home_city'))
            ->orWhereHas('organisations', fn (Builder $o) => $this->whereCompanyPlace($o, $state, $city))
            ->orWhereHas('jobPostings', fn (Builder $j) => $this->wherePlaceColumns($j, $state, $city)));
    }

    /**
     * Applies `region` / `city` through [$via] — null for a `users` query,
     * else the relation that leads to the account (e.g. `user`).
     */
    protected function filterUsersByPlace(Builder $query, Request $request, ?string $via = null): void
    {
        [$state, $city] = $this->place($request);
        if ($state === '' && $city === '') {
            return;
        }

        $via === null
            ? $this->whereUserPlace($query, $state, $city)
            : $query->whereHas($via, fn (Builder $u) => $this->whereUserPlace($u, $state, $city));
    }

    /** `from` / `to` on [$column], inclusive, ignored when not a date. */
    protected function filterDates(Builder $query, Request $request, string $column): void
    {
        foreach (['from' => '>=', 'to' => '<='] as $param => $op) {
            $value = (string) $request->query($param, '');
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
                $query->whereDate($column, $op, $value);
            }
        }
    }
}
