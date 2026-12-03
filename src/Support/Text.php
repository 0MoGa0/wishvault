<?php

declare(strict_types=1);

namespace WishVault\Support;

/**
 * Plain text from upstream descriptions (HTML or Markdown) for previews.
 * Deliberately rough: the result is only shown as text and always escaped.
 */
final class Text
{
    /** HTML and Markdown removed, entities decoded, whitespace collapsed. */
    public static function plain(string $text): string
    {
        // block-level HTML becomes whitespace, so words do not run together
        $t = (string) preg_replace('#<\s*(br|/p|/div|/li|/h[1-6]|/tr)\b[^>]*>#i', "\n", $text);
        $t = (string) preg_replace('#<(script|style)\b[^>]*>.*?</\1\s*>#is', ' ', $t);
        $t = strip_tags($t);
        $t = html_entity_decode($t, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // Markdown: images, links, line markers, emphasis
        $t = (string) preg_replace('/!\[([^\]]*)\]\([^)]*\)/u', '', $t);
        $t = (string) preg_replace('/\[([^\]]*)\]\([^)]*\)/u', '$1', $t);
        $t = (string) preg_replace('/^[ \t]*(#{1,6}|>|[-*+]|\d+\.)[ \t]+/mu', '', $t);
        $t = (string) preg_replace('/^[ \t]*([-*_][ \t]*){3,}$/mu', '', $t);
        $t = (string) preg_replace('/(\*\*|__|~~|`+|\*)/u', '', $t);
        $t = (string) preg_replace('/\s+/u', ' ', $t);
        return trim($t);
    }

    /** At most `$max` characters, cut at a word boundary with "…". */
    public static function truncate(string $text, int $max): string
    {
        if (mb_strlen($text, 'UTF-8') <= $max) {
            return $text;
        }
        $cut = mb_substr($text, 0, max(1, $max - 1), 'UTF-8');
        $space = mb_strrpos($cut, ' ', 0, 'UTF-8');
        if ($space !== false && $space >= (int) ($max / 2)) {
            $cut = mb_substr($cut, 0, $space, 'UTF-8');
        }
        return rtrim($cut, " \t\n,.;:!?-–—") . '…';
    }
}
