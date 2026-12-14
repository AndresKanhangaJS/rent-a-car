<?php

namespace App\Modules\Identity\Application\Actions;

use App\Models\User;
use App\Modules\Identity\Notifications\UserInvitation;

class SendInvitation
{
    public const string BROKER = 'invitations';

    public function handle(User $user): void
    {
        $user->forceFill(['invited_at' => now()])->save();
        $user->notify(new UserInvitation);
    }
}
