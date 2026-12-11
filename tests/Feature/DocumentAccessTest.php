<?php

namespace Tests\Feature;

use App\Enums\ShareRole;
use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The sharing model is the riskiest part of the app: a bug here leaks or
 * corrupts someone else's document. These tests pin down the access matrix.
 */
class DocumentAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Document $doc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
        $this->doc = Document::factory()->for($this->owner, 'owner')->create(['title' => 'Plan', 'content' => '<p>v1</p>']);
    }

    private function userWithRole(?ShareRole $role): User
    {
        $user = User::factory()->create();
        if ($role) {
            $this->doc->shares()->create(['user_id' => $user->id, 'role' => $role]);
        }

        return $user;
    }

    public static function matrix(): array
    {
        // role, can view, can edit, can share, can delete
        return [
            'editor' => [ShareRole::Editor, true, true, false, false],
            'viewer' => [ShareRole::Viewer, true, false, false, false],
            'stranger' => [null, false, false, false, false],
        ];
    }

    #[DataProvider('matrix')]
    public function test_access_matrix_is_enforced_server_side(?ShareRole $role, bool $view, bool $edit, bool $share, bool $delete): void
    {
        $user = $this->userWithRole($role);
        $this->actingAs($user);

        $this->get(route('documents.show', $this->doc))->assertStatus($view ? 200 : 403);

        $this->patchJson(route('documents.update', $this->doc), ['version' => 1, 'content' => '<p>hacked</p>'])
            ->assertStatus($edit ? 200 : 403);

        $this->post(route('documents.shares.store', $this->doc), ['email' => User::factory()->create()->email, 'role' => 'viewer'])
            ->assertStatus($share ? 302 : 403);

        $this->delete(route('documents.destroy', $this->doc))->assertStatus($delete ? 302 : 403);

        $this->assertDatabaseHas('documents', ['id' => $this->doc->id]);
        $this->assertSame($edit ? '<p>hacked</p>' : '<p>v1</p>', $this->doc->fresh()->content);
    }

    public function test_owner_can_rename_edit_and_content_persists_with_formatting(): void
    {
        $html = '<h1>Title</h1><p><strong>bold</strong> <em>it</em> <u>under</u></p><ul><li><p>one</p></li></ul><ol><li><p>two</p></li></ol>';

        $this->actingAs($this->owner)
            ->patchJson(route('documents.update', $this->doc), ['version' => 1, 'title' => 'Renamed', 'content' => $html])
            ->assertOk()
            ->assertJson(['version' => 2, 'title' => 'Renamed']);

        $this->get(route('documents.show', $this->doc))
            ->assertInertia(fn (Assert $page) => $page
                ->component('documents/edit')
                ->where('document.title', 'Renamed')
                ->where('document.content', $html)
                ->where('document.version', 2)
                ->where('access.role', 'owner'));
    }

    public function test_stale_version_is_rejected_to_prevent_silent_overwrites(): void
    {
        $editor = $this->userWithRole(ShareRole::Editor);

        // Owner saves first (version 1 -> 2)...
        $this->actingAs($this->owner)->patchJson(route('documents.update', $this->doc), ['version' => 1, 'content' => '<p>owner</p>'])->assertOk();

        // ...editor still holds version 1, so their save must not clobber it.
        $this->actingAs($editor)->patchJson(route('documents.update', $this->doc), ['version' => 1, 'content' => '<p>editor</p>'])
            ->assertStatus(409);

        $this->assertSame('<p>owner</p>', $this->doc->fresh()->content);
    }

    public function test_saved_html_is_sanitised(): void
    {
        $this->actingAs($this->owner)
            ->patchJson(route('documents.update', $this->doc), [
                'version' => 1,
                'content' => '<p onclick="alert(1)">hi<script>alert(1)</script></p><img src=x onerror=alert(1)>',
            ])->assertOk();

        $this->assertSame('<p>hi</p>', $this->doc->fresh()->content);
    }

    public function test_empty_title_is_rejected(): void
    {
        $this->actingAs($this->owner)
            ->patchJson(route('documents.update', $this->doc), ['version' => 1, 'title' => '   '])
            ->assertStatus(422)
            ->assertJsonValidationErrors('title');
    }

    public function test_dashboard_separates_owned_and_shared_documents(): void
    {
        $bob = $this->userWithRole(ShareRole::Viewer);
        Document::factory()->for($bob, 'owner')->create(['title' => 'Bob own']);

        $this->actingAs($bob)->get(route('documents.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('documents/index')
                ->has('owned', 1)
                ->where('owned.0.title', 'Bob own')
                ->has('shared', 1)
                ->where('shared.0.title', 'Plan')
                ->where('shared.0.role', 'viewer')
                ->where('shared.0.owner.name', $this->owner->name));
    }

    public function test_owner_can_share_change_role_and_revoke(): void
    {
        $bob = User::factory()->create(['email' => 'bob@example.com']);
        $this->actingAs($this->owner);

        $this->post(route('documents.shares.store', $this->doc), ['email' => 'BOB@example.com ', 'role' => 'viewer'])->assertSessionHasNoErrors();
        $this->assertSame(ShareRole::Viewer, $this->doc->roleFor($bob));

        // Sharing again updates the role rather than duplicating.
        $this->post(route('documents.shares.store', $this->doc), ['email' => 'bob@example.com', 'role' => 'editor']);
        $this->assertSame(1, $this->doc->shares()->count());
        $this->assertSame(ShareRole::Editor, $this->doc->fresh()->roleFor($bob));

        $share = $this->doc->shares()->first();
        $this->delete(route('documents.shares.destroy', [$this->doc, $share]))->assertRedirect();
        $this->actingAs($bob)->get(route('documents.show', $this->doc))->assertForbidden();
    }

    public function test_share_validation_errors(): void
    {
        $this->actingAs($this->owner);

        $this->post(route('documents.shares.store', $this->doc), ['email' => 'nobody@example.com', 'role' => 'editor'])
            ->assertSessionHasErrors('email');
        $this->post(route('documents.shares.store', $this->doc), ['email' => $this->owner->email, 'role' => 'editor'])
            ->assertSessionHasErrors('email');
        $this->post(route('documents.shares.store', $this->doc), ['email' => User::factory()->create()->email, 'role' => 'admin'])
            ->assertSessionHasErrors('role');

        $this->assertSame(0, $this->doc->shares()->count());
    }

    public function test_cannot_revoke_a_share_through_another_document(): void
    {
        $otherDoc = Document::factory()->create();
        $share = $otherDoc->shares()->create(['user_id' => User::factory()->create()->id, 'role' => ShareRole::Viewer]);

        // Owner of $this->doc tries to delete a share that belongs to someone else's doc.
        $this->actingAs($this->owner)
            ->delete(route('documents.shares.destroy', [$this->doc, $share]))
            ->assertNotFound();

        $this->assertModelExists($share);
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('documents.show', $this->doc))->assertRedirect(route('login'));
        $this->patchJson(route('documents.update', $this->doc), ['version' => 1])->assertUnauthorized();
    }
}
