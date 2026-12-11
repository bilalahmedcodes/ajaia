<?php

namespace Database\Seeders;

use App\Enums\ShareRole;
use App\Models\Document;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Demo data for reviewers. All accounts use the password "password".
 *
 *  alice@ajaia.test  owns 2 docs; shares one with Bob (editor) and Carol (viewer)
 *  bob@ajaia.test    owns 1 doc; shares it with Alice (viewer)
 *  carol@ajaia.test  owns nothing; only sees what is shared with her
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $users = collect([
            'alice' => 'Alice Owner',
            'bob' => 'Bob Editor',
            'carol' => 'Carol Viewer',
        ])->map(fn ($name, $handle) => User::updateOrCreate(
            ['email' => "{$handle}@ajaia.test"],
            ['name' => $name, 'password' => Hash::make('password'), 'email_verified_at' => now()],
        ));

        $welcome = $this->doc($users['alice'], 'Welcome to Ajaia Docs', <<<'HTML'
            <h1>Welcome to Ajaia Docs</h1>
            <p>This is a <strong>lightweight collaborative editor</strong>. Try the toolbar: <em>italic</em>, <u>underline</u>, headings and lists.</p>
            <h2>Things to try</h2>
            <ul><li><p>Rename this document from the title field</p></li><li><p>Share it with another seeded user</p></li><li><p>Import a .txt, .md or .docx file from the dashboard</p></li></ul>
            <ol><li><p>Changes save automatically</p></li><li><p>Reload — formatting is preserved</p></li></ol>
            HTML);
        $welcome->shares()->updateOrCreate(['user_id' => $users['bob']->id], ['role' => ShareRole::Editor]);
        $welcome->shares()->updateOrCreate(['user_id' => $users['carol']->id], ['role' => ShareRole::Viewer]);

        $this->doc($users['alice'], 'Q1 planning (private)', '<h1>Q1 planning</h1><p>Only Alice can see this document.</p>');

        $bobs = $this->doc($users['bob'], "Bob's meeting notes", '<h2>Standup</h2><ul><li><p>Shipped importer</p></li><li><p>Next: sharing UI</p></li></ul>');
        $bobs->shares()->updateOrCreate(['user_id' => $users['alice']->id], ['role' => ShareRole::Viewer]);
    }

    private function doc(User $owner, string $title, string $html): Document
    {
        // Never overwrite a demo doc reviewers have already edited (seed runs on every deploy).
        $existing = Document::where('owner_id', $owner->id)->where('title', $title)->first();
        if ($existing) {
            return $existing;
        }

        $doc = new Document(['title' => $title, 'content' => preg_replace('/>\s+</', '><', trim($html))]);
        $doc->owner()->associate($owner);
        $doc->save();

        return $doc;
    }
}
