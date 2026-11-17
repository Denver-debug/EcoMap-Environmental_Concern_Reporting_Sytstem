<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Signed-in devices of an account. Stored sessions (database session
 * driver) can be listed and ended; rotating the remember token ends "Keep
 * me signed in" on every device that did not get the new token.
 *
 * Session IDs are bearer secrets, so the API only ever shows an HMAC of them.
 */
class UserSessions
{
    /**
     * Signs the account out everywhere, including this device.
     */
    public function endAll(User $user): void
    {
        $this->rotateRememberToken($user);
        $this->table()?->where('user_id', $user->id)->delete();
    }

    /**
     * Signs the account out on every other device. The device making the
     * request stays signed in, and stays remembered if it was.
     */
    public function endOthers(Request $request, User $user): void
    {
        $current = $this->currentId($request);

        $this->table()?->where('user_id', $user->id)
            ->when($current !== null, fn (Builder $query) => $query->where('id', '!=', $current))
            ->delete();

        $this->rotateKeepingThisDevice($request, $user);
    }

    /**
     * Signs out one other device, by the id list() shows. False when there
     * is no such session, or it is the device making the request.
     */
    public function end(Request $request, User $user, string $publicId): bool
    {
        $table = $this->table();

        if ($table === null) {
            return false;
        }

        $match = $table->where('user_id', $user->id)->pluck('id')
            ->first(fn (string $id) => hash_equals($this->publicId($id), $publicId));

        if ($match === null || $match === $this->currentId($request)) {
            return false;
        }

        $this->table()?->where('id', $match)->delete();

        // Its remember cookie would sign it straight back in.
        $this->rotateKeepingThisDevice($request, $user);

        return true;
    }

    /**
     * The account's signed-in devices, most recently active first.
     *
     * @return list<array{id: string, ip_address: string|null, user_agent: string|null, last_active_at: string, current: bool}>
     */
    public function list(Request $request, User $user): array
    {
        $table = $this->table();

        if ($table === null) {
            return [];
        }

        $current = $this->currentId($request);

        return array_values($table->where('user_id', $user->id)
            ->orderByDesc('last_activity')
            ->limit(50)
            ->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(fn (object $row) => [
                'id' => $this->publicId((string) $row->id),
                'ip_address' => $row->ip_address,
                'user_agent' => $row->user_agent !== null ? Str::limit((string) $row->user_agent, 300, '') : null,
                'last_active_at' => Carbon::createFromTimestamp((int) $row->last_activity)->toIso8601String(),
                'current' => $row->id === $current,
            ])
            ->all());
    }

    /**
     * Whether sessions are stored where they can be listed and ended.
     */
    public function manageable(): bool
    {
        return $this->table() !== null;
    }

    private function publicId(string $sessionId): string
    {
        return substr(hash_hmac('sha256', $sessionId, (string) config('app.key')), 0, 32);
    }

    private function currentId(Request $request): ?string
    {
        return $request->hasSession() ? $request->session()->getId() : null;
    }

    private function rotateKeepingThisDevice(Request $request, User $user): void
    {
        $this->rotateRememberToken($user);

        $guard = Auth::guard('web');

        // The old remember cookie no longer matches; issue one with the new token.
        if ($request->cookies->has($guard->getRecallerName()) && $guard->user()?->is($user)) {
            $guard->login($user, remember: true);
        }
    }

    private function rotateRememberToken(User $user): void
    {
        $user->forceFill(['remember_token' => Str::random(60)])->save();
    }

    private function table(): ?Builder
    {
        if (config('session.driver') !== 'database') {
            return null;
        }

        return DB::connection(config('session.connection'))->table((string) config('session.table', 'sessions'));
    }
}
