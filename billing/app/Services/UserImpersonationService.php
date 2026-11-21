<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

class UserImpersonationService
{
    private const SESSION_KEY = 'developer.impersonation.impersonator_id';

    public function canStartFrom(?User $user): bool
    {
        return $user?->isDeveloper() && !$this->isImpersonating();
    }

    public function isImpersonating(): bool
    {
        $impersonatorId = session(self::SESSION_KEY);

        if (!$impersonatorId || !Auth::check()) {
            return false;
        }

        if ((int) Auth::id() === (int) $impersonatorId) {
            $this->clear();

            return false;
        }

        if (!User::query()->whereKey($impersonatorId)->exists()) {
            $this->clear();

            return false;
        }

        return true;
    }

    public function impersonator(): ?User
    {
        if (!$this->isImpersonating()) {
            return null;
        }

        return User::query()->find(session(self::SESSION_KEY));
    }

    public function start(User $developer, User $target): void
    {
        session([self::SESSION_KEY => $developer->getKey()]);

        Auth::login($target);
    }

    public function stop(): ?User
    {
        $impersonator = $this->impersonator();

        $this->clear();

        if ($impersonator) {
            Auth::login($impersonator);
        }

        return $impersonator;
    }

    public function clear(): void
    {
        session()->forget(self::SESSION_KEY);
    }
}
