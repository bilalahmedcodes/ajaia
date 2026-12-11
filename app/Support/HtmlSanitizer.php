<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Allow-list sanitiser for document HTML.
 *
 * The editor only ever produces a small set of tags, so anything outside that
 * set is unwrapped (its text is kept) and every attribute is dropped. This keeps
 * stored content safe even if a client bypasses the editor and posts raw HTML.
 */
class HtmlSanitizer
{
    private const ALLOWED = [
        'p', 'br', 'h1', 'h2', 'h3', 'strong', 'em', 'u', 's',
        'ul', 'ol', 'li', 'blockquote', 'code', 'pre', 'hr',
    ];

    /** Tags whose whole subtree is removed, not unwrapped. */
    private const DROP = ['script', 'style', 'iframe', 'object', 'embed', 'head', 'title', 'meta', 'link', 'template'];

    /** Legacy/equivalent tags mapped onto the allowed set. */
    private const ALIASES = ['b' => 'strong', 'i' => 'em', 'strike' => 's', 'del' => 's', 'h4' => 'h3', 'h5' => 'h3', 'h6' => 'h3'];

    public static function clean(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML(
            '<?xml encoding="UTF-8"><div id="__root">'.$html.'</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $dom->getElementById('__root');
        if (! $root) {
            return '';
        }

        self::walk($root, $dom);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $dom->saveHTML($child);
        }

        return trim($out);
    }

    private static function walk(DOMNode $node, DOMDocument $dom): void
    {
        // Copy first: we mutate the child list while iterating.
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child->nodeType === XML_COMMENT_NODE || $child->nodeType === XML_PI_NODE) {
                $node->removeChild($child);

                continue;
            }

            if (! $child instanceof DOMElement) {
                continue; // text nodes are fine
            }

            $tag = strtolower($child->tagName);

            if (in_array($tag, self::DROP, true)) {
                $node->removeChild($child);

                continue;
            }

            if (isset(self::ALIASES[$tag])) {
                $child = self::rename($child, self::ALIASES[$tag], $dom);
                $tag = self::ALIASES[$tag];
            }

            self::walk($child, $dom);

            if (! in_array($tag, self::ALLOWED, true)) {
                // Unwrap: keep the (already cleaned) children, drop the element.
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);

                continue;
            }

            while ($child->attributes->length > 0) {
                $child->removeAttribute($child->attributes->item(0)->nodeName);
            }
        }
    }

    private static function rename(DOMElement $el, string $tag, DOMDocument $dom): DOMElement
    {
        $new = $dom->createElement($tag);
        while ($el->firstChild) {
            $new->appendChild($el->firstChild);
        }
        $el->parentNode->replaceChild($new, $el);

        return $new;
    }
}
