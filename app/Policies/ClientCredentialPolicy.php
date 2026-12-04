<?php

namespace App\Policies;

use App\Models\Client;
use App\Models\ClientCredential;
use App\Models\User;

class ClientCredentialPolicy
{
    /** Partners and managers see client logins; other staff only their own clients' (if the module is on for them). */
    public function viewAny(User $user): bool
    {
        return ! $user->isArticle() && $user->canAccessModule('credentials');
    }

    /** The firm's own logins (ICAI, ERI, bank…) are for partners only. */
    public function firmLogins(User $user): bool
    {
        return $user->isPartner() && $user->canAccessModule('credentials');
    }

    public function create(User $user): bool
    {
        return $user->canAccessModule('credentials')
            && $user->hasRole('partner', 'manager', 'associate');
    }

    public function createForClient(User $user, Client $client): bool
    {
        if (! $this->create($user)) {
            return false;
        }

        return app(ClientPolicy::class)->update($user, $client);
    }

    public function view(User $user, ClientCredential $credential): bool
    {
        return $this->canAccessCredential($user, $credential);
    }

    public function update(User $user, ClientCredential $credential): bool
    {
        return $this->canAccessCredential($user, $credential);
    }

    public function delete(User $user, ClientCredential $credential): bool
    {
        return $this->canAccessCredential($user, $credential);
    }

    private function canAccessCredential(User $user, ClientCredential $credential): bool
    {
        if (! $user->canAccessModule('credentials')) {
            return false;
        }
        if ((int) $credential->organization_id !== (int) $user->organization_id) {
            return false;
        }
        if ($credential->client_id === null) {
            return $user->isPartner();
        }

        if ($user->hasRole('partner', 'manager')) {
            return app(ClientPolicy::class)->view($user, $credential->client);
        }

        return app(ClientPolicy::class)->update($user, $credential->client);
    }
}
