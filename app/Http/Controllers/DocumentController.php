<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateDocumentRequest;
use App\Models\Document;
use App\Support\HtmlSanitizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DocumentController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        $owned = Document::query()
            ->where('owner_id', $user->id)
            ->withCount('shares')
            ->latest('updated_at')
            ->get(['id', 'title', 'updated_at'])
            ->map(fn (Document $d) => [
                'id' => $d->id,
                'title' => $d->title,
                'updated_at' => $d->updated_at->toIso8601String(),
                'shares_count' => $d->shares_count,
            ]);

        $shared = Document::query()
            ->sharedWith($user)
            ->with(['owner:id,name,email', 'shares' => fn ($q) => $q->where('user_id', $user->id)])
            ->latest('updated_at')
            ->get(['id', 'title', 'owner_id', 'updated_at'])
            ->map(fn (Document $d) => [
                'id' => $d->id,
                'title' => $d->title,
                'updated_at' => $d->updated_at->toIso8601String(),
                'owner' => ['name' => $d->owner->name, 'email' => $d->owner->email],
                'role' => $d->shares->first()?->role->value,
            ]);

        return Inertia::render('documents/index', [
            'owned' => $owned,
            'shared' => $shared,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $document = new Document(['title' => 'Untitled document', 'content' => '']);
        $document->owner()->associate($request->user());
        $document->save();

        return to_route('documents.show', $document);
    }

    public function show(Request $request, Document $document): Response
    {
        $this->authorize('view', $document);

        $user = $request->user();
        $document->load(['owner:id,name,email', 'shares.user:id,name,email']);
        $isOwner = $document->isOwnedBy($user);

        return Inertia::render('documents/edit', [
            'document' => [
                'id' => $document->id,
                'title' => $document->title,
                'content' => $document->content ?? '',
                'version' => $document->version,
                'updated_at' => $document->updated_at->toIso8601String(),
                'owner' => ['name' => $document->owner->name, 'email' => $document->owner->email],
            ],
            'access' => [
                'role' => $isOwner ? 'owner' : $document->roleFor($user)?->value,
                'can_edit' => $user->can('update', $document),
                'can_share' => $user->can('share', $document),
                'can_delete' => $user->can('delete', $document),
            ],
            // Only the owner manages sharing, so only the owner sees the full list.
            'shares' => $isOwner
                ? $document->shares->map(fn ($s) => [
                    'id' => $s->id,
                    'role' => $s->role->value,
                    'user' => ['name' => $s->user->name, 'email' => $s->user->email],
                ])->values()
                : [],
        ]);
    }

    /**
     * Autosave + rename endpoint (JSON). Uses optimistic locking on `version`
     * so two editors can't silently overwrite each other.
     */
    public function update(UpdateDocumentRequest $request, Document $document): JsonResponse
    {
        $data = $request->validated();
        $changes = [];

        if (array_key_exists('title', $data)) {
            $changes['title'] = trim($data['title']);
        }
        if (array_key_exists('content', $data)) {
            $changes['content'] = HtmlSanitizer::clean($data['content']);
        }

        if ($changes === []) {
            return response()->json(['version' => $document->version, 'updated_at' => $document->updated_at->toIso8601String()]);
        }

        // Atomic compare-and-swap: only succeeds if nobody saved in between.
        $affected = Document::query()
            ->whereKey($document->id)
            ->where('version', $data['version'])
            ->update([...$changes, 'version' => $data['version'] + 1, 'updated_at' => now()]);

        if ($affected === 0) {
            $document->refresh()->load('owner:id,name');

            return response()->json([
                'message' => 'This document was changed by someone else since you opened it. Reload to get the latest version.',
                'version' => $document->version,
            ], 409);
        }

        $document->refresh();

        return response()->json([
            'version' => $document->version,
            'title' => $document->title,
            'updated_at' => $document->updated_at->toIso8601String(),
        ]);
    }

    public function destroy(Document $document): RedirectResponse
    {
        $this->authorize('delete', $document);

        $document->delete();

        return to_route('documents.index')->with('success', "Deleted \"{$document->title}\".");
    }
}
