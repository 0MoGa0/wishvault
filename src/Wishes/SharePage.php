<?php

declare(strict_types=1);

namespace WishVault\Wishes;

use WishVault\Config;
use WishVault\Http\ApiError;
use WishVault\Support\Text;

/**
 * Server side of `/share/{id}`: the web UI's index.html with link-preview
 * tags (Open Graph, Twitter) in its head. Messengers do not run JavaScript,
 * so the tags have to be in the HTML; the page itself is rendered by the
 * web UI from the API.
 *
 * @phpstan-import-type ShareView from Share
 */
final readonly class SharePage
{
    /**
     * GameVault timeout on a cache miss. Link-preview crawlers give up after
     * a few seconds; when GameVault is slower the tags use the wish only.
     */
    public const int GAMEVAULT_TIMEOUT = 4;
    public const int DESCRIPTION_MAX = 200;

    /** Server-side texts (the web UI has its own locale files). Fallback: en. */
    private const array TEXTS = [
        'en' => [
            'wished' => 'Wished for on {site} · {votes}',
            'available' => 'Now available on {site} · {votes}',
            'vote' => '1 vote',
            'votes' => '{n} votes',
        ],
        'de' => [
            'wished' => 'Gewünscht auf {site} · {votes}',
            'available' => 'Jetzt verfügbar auf {site} · {votes}',
            'vote' => '1 Stimme',
            'votes' => '{n} Stimmen',
        ],
    ];

    public function __construct(
        private Config $config,
        private Share $share,
    ) {
    }

    /**
     * @return array{int, string} HTTP status and the HTML; unknown wish: 404 with the plain page
     */
    public function render(int $id, string $html): array
    {
        try {
            $view = $this->share->get($id, self::GAMEVAULT_TIMEOUT);
        } catch (ApiError $e) {
            return [$e->status === 404 ? 404 : 200, $html];
        }
        return [200, self::inject($html, $this->tags($view))];
    }

    /**
     * @param ShareView $view
     */
    public function tags(array $view): string
    {
        $site = $this->config->siteName;
        $description = $view['description'] !== null
            ? Text::truncate($view['description'], self::DESCRIPTION_MAX)
            : $this->text($view['available'] ? 'available' : 'wished', [
                '{site}' => $site,
                '{votes}' => $this->text($view['votes'] === 1 ? 'vote' : 'votes', ['{n}' => (string) $view['votes']]),
            ]);
        $tags = [
            '<title>' . self::e($view['title'] . ' · ' . $site) . '</title>',
            self::meta('description', $description),
            self::property('og:type', 'website'),
            self::property('og:site_name', $site),
            self::property('og:title', $view['title']),
            self::property('og:description', $description),
        ];
        if ($view['share_url'] !== null) {
            $tags[] = self::property('og:url', $view['share_url']);
        }
        $image = $view['image_url'];
        if ($image !== null && preg_match('#^https://[^\s"<>]+$#i', $image) === 1) {
            $tags[] = self::property('og:image', $image);
            $tags[] = self::meta('twitter:card', 'summary_large_image');
        } else {
            $tags[] = self::meta('twitter:card', 'summary');
        }
        return implode("\n    ", $tags);
    }

    /** Replaces the page's <title> with the tags (or adds them before </head>). */
    public static function inject(string $html, string $tags): string
    {
        $count = 0;
        $out = preg_replace_callback('#<title>.*?</title>#is', static fn (): string => $tags, $html, 1, $count);
        if (is_string($out) && $count === 1) {
            return $out;
        }
        $pos = stripos($html, '</head>');
        return $pos === false ? $html : substr($html, 0, $pos) . '    ' . $tags . "\n  " . substr($html, $pos);
    }

    /**
     * @param array<string, string> $vars
     */
    private function text(string $key, array $vars): string
    {
        $lang = strtolower(substr($this->config->defaultLocale, 0, 2));
        $texts = self::TEXTS[$lang] ?? self::TEXTS['en'];
        return strtr($texts[$key], $vars);
    }

    private static function meta(string $name, string $content): string
    {
        return '<meta name="' . self::e($name) . '" content="' . self::e($content) . '" />';
    }

    private static function property(string $property, string $content): string
    {
        return '<meta property="' . self::e($property) . '" content="' . self::e($content) . '" />';
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
