<?php

namespace App\Support;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Auth;
use LogicException;

/**
 * The athlete whose data the app is working with: the signed-in user (web, or MCP over OAuth), or one set explicitly
 * for console commands, seeders and webhooks. Every athlete-owned model is scoped to this user (BelongsToAthlete).
 * Registered as a scoped singleton, so it resets between requests and jobs.
 */
class CurrentAthlete
{
    private ?User $explicit = null;

    public function user(): ?User
    {
        if ($this->explicit) {
            return $this->explicit;
        }
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }

    public function id(): ?int
    {
        return $this->user()?->getKey();
    }

    /** The athlete, or an exception when none is selected (writes must never fall back to "nobody"). */
    public function require(): User
    {
        return $this->user() ?? throw new LogicException('No athlete is selected.');
    }

    public function set(?User $user): void
    {
        $this->explicit = $user;
    }

    /**
     * Run a callback as another athlete, then restore the previous one.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function as(User $user, Closure $callback): mixed
    {
        $previous = $this->explicit;
        $this->explicit = $user;
        try {
            return $callback();
        } finally {
            $this->explicit = $previous;
        }
    }
}
