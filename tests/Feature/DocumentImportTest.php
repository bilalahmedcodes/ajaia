<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;
use ZipArchive;

class DocumentImportTest extends TestCase
{
    use RefreshDatabase;

    private function importAs(User $user, UploadedFile $file)
    {
        return $this->actingAs($user)->post(route('documents.import'), ['file' => $file]);
    }

    public function test_markdown_import_creates_an_owned_document_with_formatting(): void
    {
        $user = User::factory()->create();
        $md = "# Launch plan\n\nSome **bold** and *italic* text.\n\n- one\n- two\n\n1. first\n\n<script>alert(1)</script>";

        $response = $this->importAs($user, UploadedFile::fake()->createWithContent('launch-plan.md', $md));

        $doc = Document::sole();
        $response->assertRedirect(route('documents.show', $doc));
        $this->assertSame($user->id, $doc->owner_id);
        $this->assertSame('launch-plan', $doc->title);
        $this->assertStringContainsString('<h1>Launch plan</h1>', $doc->content);
        $this->assertStringContainsString('<strong>bold</strong>', $doc->content);
        $this->assertStringContainsString('<em>italic</em>', $doc->content);
        $this->assertStringContainsString('<ul>', $doc->content);
        $this->assertStringContainsString('<ol>', $doc->content);
        $this->assertStringNotContainsString('script', $doc->content);
    }

    public function test_text_import_escapes_html_and_keeps_paragraphs(): void
    {
        $user = User::factory()->create();
        $this->importAs($user, UploadedFile::fake()->createWithContent('notes.txt', "Hello <b>world</b>\nline two\n\nSecond para"));

        $this->assertSame('<p>Hello &lt;b&gt;world&lt;/b&gt;<br>line two</p><p>Second para</p>', Document::sole()->content);
    }

    public function test_docx_import_maps_headings_runs_and_lists(): void
    {
        $user = User::factory()->create();
        $this->importAs($user, $this->fakeDocx('report.docx'));

        $doc = Document::sole();
        $this->assertSame('report', $doc->title);
        $this->assertSame(
            '<h1>Quarterly report</h1>'
            .'<p><strong>Bold</strong> <em>italic</em> <u>underlined</u></p>'
            .'<ul><li><p>Bullet A</p></li><li><p>Bullet B</p></li></ul>'
            .'<ol><li><p>Step 1</p></li></ol>',
            $doc->content,
        );
    }

    public function test_unsupported_file_type_is_rejected_with_a_clear_message(): void
    {
        $user = User::factory()->create();

        $this->importAs($user, UploadedFile::fake()->create('slides.pdf', 10, 'application/pdf'))
            ->assertSessionHasErrors(['file' => 'Only .txt, .md and .docx files can be imported.']);

        $this->assertSame(0, Document::count());
    }

    public function test_oversized_file_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->importAs($user, UploadedFile::fake()->create('big.txt', 3000, 'text/plain'))
            ->assertSessionHasErrors('file');

        $this->assertSame(0, Document::count());
    }

    public function test_corrupt_docx_returns_validation_error_not_500(): void
    {
        $user = User::factory()->create();

        $this->importAs($user, UploadedFile::fake()->createWithContent('broken.docx', 'not a zip'))
            ->assertSessionHasErrors('file');

        $this->assertSame(0, Document::count());
    }

    /** Builds a minimal but real .docx (WordprocessingML in a zip). */
    private function fakeDocx(string $name): UploadedFile
    {
        $w = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"';
        $document = <<<XML
            <?xml version="1.0" encoding="UTF-8" standalone="yes"?>
            <w:document {$w}><w:body>
              <w:p><w:pPr><w:pStyle w:val="Heading1"/></w:pPr><w:r><w:t>Quarterly report</w:t></w:r></w:p>
              <w:p>
                <w:r><w:rPr><w:b/></w:rPr><w:t>Bold</w:t></w:r>
                <w:r><w:t xml:space="preserve"> </w:t></w:r>
                <w:r><w:rPr><w:i/></w:rPr><w:t>italic</w:t></w:r>
                <w:r><w:t xml:space="preserve"> </w:t></w:r>
                <w:r><w:rPr><w:u w:val="single"/></w:rPr><w:t>underlined</w:t></w:r>
              </w:p>
              <w:p><w:pPr><w:numPr><w:ilvl w:val="0"/><w:numId w:val="1"/></w:numPr></w:pPr><w:r><w:t>Bullet A</w:t></w:r></w:p>
              <w:p><w:pPr><w:numPr><w:ilvl w:val="0"/><w:numId w:val="1"/></w:numPr></w:pPr><w:r><w:t>Bullet B</w:t></w:r></w:p>
              <w:p><w:pPr><w:numPr><w:ilvl w:val="0"/><w:numId w:val="2"/></w:numPr></w:pPr><w:r><w:t>Step 1</w:t></w:r></w:p>
              <w:p/>
            </w:body></w:document>
            XML;
        $numbering = <<<XML
            <?xml version="1.0" encoding="UTF-8" standalone="yes"?>
            <w:numbering {$w}>
              <w:abstractNum w:abstractNumId="10"><w:lvl w:ilvl="0"><w:numFmt w:val="bullet"/></w:lvl></w:abstractNum>
              <w:abstractNum w:abstractNumId="20"><w:lvl w:ilvl="0"><w:numFmt w:val="decimal"/></w:lvl></w:abstractNum>
              <w:num w:numId="1"><w:abstractNumId w:val="10"/></w:num>
              <w:num w:numId="2"><w:abstractNumId w:val="20"/></w:num>
            </w:numbering>
            XML;

        $path = tempnam(sys_get_temp_dir(), 'docx');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('word/document.xml', $document);
        $zip->addFromString('word/numbering.xml', $numbering);
        $zip->close();

        return new UploadedFile($path, $name, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true);
    }
}
