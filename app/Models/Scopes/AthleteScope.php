<?php

namespace App\Models\Scopes;

use App\Support\CurrentAthlete;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/** Limits a query to the current athlete's rows; with no athlete selected it matches nothing. */
class AthleteScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $athleteId = app(CurrentAthlete::class)->id();

        if ($athleteId === null) {
            $builder->whereRaw('1 = 0');

            return;
        }

        $builder->where($model->qualifyColumn('user_id'), $athleteId);
    }
}
