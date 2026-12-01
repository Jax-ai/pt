<?php

namespace App\Models;

use Database\Factories\StravaAccountFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Hidden(['access_token', 'refresh_token'])]
class StravaAccount extends Model
{
    /** @use HasFactory<StravaAccountFactory> */
    use HasFactory;

    public const VISIBILITIES = [
        '' => 'My Strava default',
        'followers_only' => 'Followers only',
        'only_me' => 'Only me',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'expires_at' => 'datetime',
            'scopes' => 'array',
            'auto_post' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function hasScope(string $scope): bool
    {
        return in_array($scope, $this->scopes ?? [], true);
    }

    public function canPost(): bool
    {
        return $this->hasScope('activity:write');
    }

    /** Refresh a little early so a token never expires mid-request. */
    public function tokenNeedsRefresh(): bool
    {
        return $this->expires_at->subMinutes(5)->isPast();
    }

    public function displayName(): string
    {
        return trim($this->firstname.' '.$this->lastname) ?: ($this->username ?: 'Athlete '.$this->athlete_id);
    }

    public function profileLink(): string
    {
        return 'https://www.strava.com/athletes/'.$this->athlete_id;
    }
}
