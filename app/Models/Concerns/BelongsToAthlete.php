<?php

namespace App\Models\Concerns;

use App\Models\Scopes\AthleteScope;
use App\Models\User;
use App\Support\CurrentAthlete;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Data that belongs to one athlete. Queries only ever see the current athlete's rows (AthleteScope), new rows always
 * belong to the current athlete (whatever user_id the input carried) and a row's owner never changes. With no athlete
 * selected, queries return nothing and a new row needs an explicit user_id.
 *
 * @mixin Model
 */
trait BelongsToAthlete
{
    public static function bootBelongsToAthlete(): void
    {
        static::addGlobalScope(new AthleteScope);

        static::creating(function (Model $model): void {
            $athleteId = app(CurrentAthlete::class)->id();
            if ($athleteId !== null) {
                $model->setAttribute('user_id', $athleteId);
            } elseif ($model->getAttribute('user_id') === null) {
                throw new LogicException('No athlete is selected: cannot save a new '.class_basename($model).'.');
            }
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('user_id')) {
                $model->setAttribute('user_id', $model->getOriginal('user_id'));
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
