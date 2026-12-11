<?php

namespace App\Services;

use App\Support\HtmlSanitizer;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Http\UploadedFile;
use League\CommonMark\CommonMarkConverter;
use RuntimeException;
use ZipArchive;

/**
 * Turns an uploaded .txt / .md / .docx file into editor-ready HTML.
 *
 * Supported formatting on import:
 *  - .txt  : paragraphs (blank-line separated), line breaks
 *  - .md   : headings, bold/italic, lists, quotes, code (CommonMark)
 *  - .docx : Heading 1-3 styles, bold/italic/underline runs, bulleted + numbered lists
 * Images, tables and other rich objects are intentionally dropped.
 */
class DocumentImporter
{
    public const EXTENSIONS = ['txt', 'md', 'markdown', 'docx'];

    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    /** @return array{title: string, content: string} */
    public function import(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $path = $file->getRealPath();

        $html = match ($extension) {
            'txt' => $this->fromText($this->readUtf8($path)),
            'md', 'markdown' => $this->fromMarkdown($this->readUtf8($path)),
            'docx' => $this->fromDocx($path),
            default => throw new RuntimeException("Unsupported file type: .{$extension}"),
        };

        $title = trim(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'Imported document';

        return [
            'title' => mb_substr($title, 0, 255),
            'content' => HtmlSanitizer::clean($html),
        ];
    }

    public function fromText(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $blocks = preg_split("/\n{2,}/", trim($text)) ?: [];

        return collect($blocks)
            ->filter(fn ($b) => trim($b) !== '')
            ->map(fn ($b) => '<p>'.str_replace("\n", '<br>', e(trim($b))).'</p>')
            ->implode('');
    }

    public function fromMarkdown(string $markdown): string
    {
        $converter = new CommonMarkConverter([
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);

        return (string) $converter->convert($markdown);
    }

    public function fromDocx(string $path): string
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('The .docx file could not be opened. Is it a valid Word document?');
        }

        $documentXml = $zip->getFromName('word/document.xml');
        $numberingXml = $zip->getFromName('word/numbering.xml') ?: null;
        $zip->close();

        if ($documentXml === false) {
            throw new RuntimeException('The .docx file is missing its main document part.');
        }

        $dom = new DOMDocument;
        if (! @$dom->loadXML($documentXml, LIBXML_NONET)) {
            throw new RuntimeException('The .docx file is corrupted.');
        }

        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', self::W);
        $orderedNumIds = $this->orderedNumberingIds($numberingXml);

        $html = '';
        $openList = null; // 'ul' | 'ol' | null

        foreach ($xpath->query('/w:document/w:body/w:p') as $p) {
            /** @var DOMElement $p */
            $style = $xpath->evaluate('string(w:pPr/w:pStyle/@w:val)', $p);
            $numId = $xpath->evaluate('string(w:pPr/w:numPr/w:numId/@w:val)', $p);
            $inner = $this->runsToHtml($xpath, $p);

            $listType = null;
            if ($numId !== '' && $numId !== '0') {
                $listType = in_array($numId, $orderedNumIds, true) ? 'ol' : 'ul';
            } elseif (preg_match('/^List(Bullet|Number)/i', $style, $m)) {
                $listType = strtolower($m[1]) === 'number' ? 'ol' : 'ul';
            }

            if ($openList && $openList !== $listType) {
                $html .= "</{$openList}>";
                $openList = null;
            }

            if ($listType) {
                if (! $openList) {
                    $html .= "<{$listType}>";
                    $openList = $listType;
                }
                $html .= "<li><p>{$inner}</p></li>";

                continue;
            }

            if ($inner === '') {
                continue; // skip empty spacer paragraphs
            }

            $tag = match (true) {
                (bool) preg_match('/^(Heading1|Title)$/i', $style) => 'h1',
                (bool) preg_match('/^(Heading2|Subtitle)$/i', $style) => 'h2',
                (bool) preg_match('/^Heading[3-9]$/i', $style) => 'h3',
                default => 'p',
            };
            $html .= "<{$tag}>{$inner}</{$tag}>";
        }

        if ($openList) {
            $html .= "</{$openList}>";
        }

        return $html;
    }

    private function runsToHtml(DOMXPath $xpath, DOMElement $p): string
    {
        $out = '';
        foreach ($xpath->query('.//w:r', $p) as $run) {
            $text = '';
            foreach ($run->childNodes as $node) {
                if (! $node instanceof DOMElement) {
                    continue;
                }
                $text .= match ($node->localName) {
                    't' => e($node->textContent),
                    'tab' => ' ',
                    'br' => '<br>',
                    default => '',
                };
            }
            if ($text === '') {
                continue;
            }

            if ($this->isOn($xpath, $run, 'w:rPr/w:u', true)) {
                $text = "<u>{$text}</u>";
            }
            if ($this->isOn($xpath, $run, 'w:rPr/w:i')) {
                $text = "<em>{$text}</em>";
            }
            if ($this->isOn($xpath, $run, 'w:rPr/w:b')) {
                $text = "<strong>{$text}</strong>";
            }
            $out .= $text;
        }

        return $out;
    }

    /** A toggle property is on if present and its w:val is not false/0/none. */
    private function isOn(DOMXPath $xpath, DOMElement $run, string $query, bool $underline = false): bool
    {
        $node = $xpath->query($query, $run)->item(0);
        if (! $node instanceof DOMElement) {
            return false;
        }
        $val = strtolower($node->getAttributeNS(self::W, 'val'));

        return ! in_array($val, $underline ? ['none', '0', 'false'] : ['0', 'false'], true);
    }

    /**
     * numIds whose first level is a numbered (non-bullet) format.
     *
     * @return list<string>
     */
    private function orderedNumberingIds(?string $numberingXml): array
    {
        if (! $numberingXml) {
            return [];
        }
        $dom = new DOMDocument;
        if (! @$dom->loadXML($numberingXml, LIBXML_NONET)) {
            return [];
        }
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', self::W);

        $orderedAbstract = [];
        foreach ($xpath->query('//w:abstractNum') as $abstract) {
            /** @var DOMElement $abstract */
            $fmt = $xpath->evaluate('string(w:lvl[@w:ilvl="0"]/w:numFmt/@w:val)', $abstract);
            if ($fmt !== '' && $fmt !== 'bullet' && $fmt !== 'none') {
                $orderedAbstract[] = $abstract->getAttributeNS(self::W, 'abstractNumId');
            }
        }

        $ids = [];
        foreach ($xpath->query('//w:num') as $num) {
            /** @var DOMElement $num */
            $abstractId = $xpath->evaluate('string(w:abstractNumId/@w:val)', $num);
            if (in_array($abstractId, $orderedAbstract, true)) {
                $ids[] = $num->getAttributeNS(self::W, 'numId');
            }
        }

        return $ids;
    }

    private function readUtf8(string $path): string
    {
        $content = (string) file_get_contents($path);
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content); // strip BOM

        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        return $content;
    }
}
