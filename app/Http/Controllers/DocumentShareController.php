<?php

namespace App\Http\Controllers;

use App\Enums\ShareRole;
use App\Models\Document;
use App\Models\DocumentShare;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DocumentShareController extends Controller
{
    public function store(Request $request, Document $document): RedirectResponse
    {
        $this->authorize('share', $document);

        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', Rule::enum(ShareRole::class)],
        ]);

        $recipient = User::where('email', strtolower(trim($data['email'])))->first();

        if (! $recipient) {
            throw ValidationException::withMessages(['email' => 'No user with that email exists. They need an account first.']);
        }
        if ($document->isOwnedBy($recipient)) {
            throw ValidationException::withMessages(['email' => 'You already own this document.']);
        }

        // Re-sharing with the same person just updates their role.
        $document->shares()->updateOrCreate(
            ['user_id' => $recipient->id],
            ['role' => $data['role']],
        );

        return back()->with('success', "Shared with {$recipient->name} as {$data['role']}.");
    }

    public function destroy(Document $document, DocumentShare $share): RedirectResponse
    {
        $this->authorize('share', $document);
        abort_unless((int) $share->document_id === (int) $document->id, 404);

        $share->delete();

        return back()->with('success', 'Access removed.');
    }
}
