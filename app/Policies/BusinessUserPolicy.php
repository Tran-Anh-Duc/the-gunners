<?php

namespace App\Policies;

use App\Models\BusinessUser;
use App\Models\User;

class BusinessUserPolicy
{
    public function grantOwnership(User $actor, BusinessUser $target, int $businessId): bool
    {
        return $this->isAuthorizedOwner($actor, $businessId)
            && (int) $target->business_id === $businessId
            && ! $target->is_owner;
    }

    public function revokeOwnership(User $actor, BusinessUser $target, int $businessId): bool
    {
        if ($actor->id === $target->user_id) {
            return false;
        }

        return $this->isAuthorizedOwner($actor, $businessId)
            && (int) $target->business_id === $businessId
            && $target->is_owner
            && BusinessUser::query()
                ->where('business_id', $businessId)
                ->where('is_owner', true)
                ->count() > 1;
    }

    protected function isAuthorizedOwner(User $actor, int $businessId): bool
    {
        $membership = $actor->activeBusinessMemberships()
            ->where('business_id', $businessId)
            ->first();

        return $membership !== null
            && ($membership->is_owner || $membership->role === 'owner');
    }
}
