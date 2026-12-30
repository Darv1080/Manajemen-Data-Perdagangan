<?php

namespace App\Policies;

use App\Models\TradeRecord;
use App\Models\TradeRecordVersion;
use App\Models\User;

class TradeRecordPolicy
{
    public function viewPublished(User $user): bool
    {
        return in_array($user->role, ['operator', 'verifikator', 'viewer'], true);
    }

    public function create(User $user): bool
    {
        return $user->isOperator();
    }

    public function revise(User $user, ?TradeRecord $record = null): bool
    {
        return $user->isOperator();
    }

    public function verify(User $user, TradeRecordVersion $version): bool
    {
        return $user->isVerifikator() && (int) $version->submitted_by !== (int) $user->id;
    }
}
