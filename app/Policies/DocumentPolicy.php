<?php

namespace App\Policies;

use App\Models\Document;
use App\Models\User;

/**
 * Access matrix:
 *
 *              view  edit  share  delete
 *   owner       ✓     ✓     ✓      ✓
 *   editor      ✓     ✓     ✗      ✗
 *   viewer      ✓     ✗     ✗      ✗
 *   anyone else ✗     ✗     ✗      ✗
 */
class DocumentPolicy
{
    public function view(User $user, Document $document): bool
    {
        return $document->isOwnedBy($user) || $document->roleFor($user) !== null;
    }

    public function update(User $user, Document $document): bool
    {
        return $document->isOwnedBy($user) || (bool) $document->roleFor($user)?->canEdit();
    }

    public function share(User $user, Document $document): bool
    {
        return $document->isOwnedBy($user);
    }

    public function delete(User $user, Document $document): bool
    {
        return $document->isOwnedBy($user);
    }
}
