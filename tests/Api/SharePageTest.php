<?php

declare(strict_types=1);

namespace WishVault\Tests\Api;

use WishVault\Db\Database;
use WishVault\Tests\TestCase;
use WishVault\Wishes\SharePage;

final class SharePageTest extends TestCase
{
    private const string HTML = "<!doctype html>\n<html lang=\"en\">\n  <head>\n    <meta charset=\"UTF-8\" />\n    <title>WishVault</title>\n  </head>\n  <body><div id=\"root\"></div></body>\n</html>\n";
    private const array ENV = [
        'GAMEVAULT_USERNAME' => 'bot',
        'GAMEVAULT_PASSWORD' => 'pw',
        'PUBLIC_URL' => 'https://wishes.example.com',
        'SITE_NAME' => 'LAN Wishes',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->gvLogin('bot', 'pw', 'bt');
    }

    private function insertWish(int $id, string $title, string $status, ?int $gvId = null, ?string $image = 'https://cdn.example.com/a.jpg', int $votes = 0): void
    {
        Database::run(
            $this->pdo,
            "INSERT INTO wishes (id, source, source_id, title, title_normalized, image_url, status, gv_game_id, created_at, updated_at)
             VALUES (:id, 'steam', :sid, :t, 'x', :img, :s, :gv, 'x', 'x')",
            ['id' => $id, 'sid' => (string) $id, 't' => $title, 'img' => $image, 's' => $status, 'gv' => $gvId],
        );
        for ($i = 0; $i < $votes; $i++) {
            Database::run($this->pdo, 'INSERT INTO voters (id, token_hash, created_at, last_seen_at) VALUES (:v, :h, :c, :c) ON CONFLICT DO NOTHING', ['v' => 100 + $i, 'h' => 'h' . $i, 'c' => 'x']);
            Database::run($this->pdo, 'INSERT INTO votes (wish_id, voter_id, created_at) VALUES (:w, :v, :c)', ['w' => $id, 'v' => 100 + $i, 'c' => 'x']);
        }
    }

    /**
     * @param array<string, string> $env
     * @return array{int, string}
     */
    private function render(int $id, array $env = []): array
    {
        return $this->app($env + self::ENV)->sharePage()->render($id, self::HTML);
    }

    public function testAvailableWishUsesTheGameVaultDescription(): void
    {
        $this->insertWish(1, 'Portal 2', 'available', 42, votes: 2);
        $this->http->json('#/api/games/42$#', ['id' => 42, 'metadata' => ['description' => str_repeat('Think with portals. ', 20)]]);
        [$status, $html] = $this->render(1);
        self::assertSame(200, $status);
        self::assertStringContainsString('<title>Portal 2 · LAN Wishes</title>', $html);
        self::assertSame(1, substr_count($html, '<title>'));
        self::assertStringContainsString('<meta property="og:title" content="Portal 2" />', $html);
        self::assertStringContainsString('<meta property="og:url" content="https://wishes.example.com/share/1" />', $html);
        self::assertStringContainsString('<meta property="og:image" content="https://cdn.example.com/a.jpg" />', $html);
        self::assertStringContainsString('<meta property="og:site_name" content="LAN Wishes" />', $html);
        self::assertStringContainsString('<meta name="twitter:card" content="summary_large_image" />', $html);
        self::assertMatchesRegularExpression('#<meta property="og:description" content="Think with portals\. [^"]{100,200}…" />#u', $html);
        // short timeout for link-preview crawlers
        $last = $this->http->requests[count($this->http->requests) - 1];
        self::assertSame(SharePage::GAMEVAULT_TIMEOUT, $last['options']->timeout);
    }

    public function testNotAvailableWishGetsGenericText(): void
    {
        $this->insertWish(1, 'Half-Life 3', 'rejected', votes: 1);
        $this->insertWish(2, 'Portal 3', 'queued', votes: 3);
        [, $html] = $this->render(1);
        self::assertStringContainsString('<meta property="og:description" content="Wished for on LAN Wishes · 1 vote" />', $html);
        [, $html] = $this->render(2, ['DEFAULT_LOCALE' => 'de']);
        self::assertStringContainsString('content="Gewünscht auf LAN Wishes · 3 Stimmen"', $html);
        [, $html] = $this->render(2, ['DEFAULT_LOCALE' => 'xx']);
        self::assertStringContainsString('content="Wished for on LAN Wishes · 3 votes"', $html);
        self::assertSame([], $this->http->requests);
    }

    public function testAvailableWithoutDescriptionWhileGameVaultIsDown(): void
    {
        $this->insertWish(1, 'Portal 2', 'available', 42);
        $this->http->fail('#/api/games/42$#');
        [$status, $html] = $this->render(1);
        self::assertSame(200, $status);
        self::assertStringContainsString('content="Now available on LAN Wishes · 0 votes"', $html);
    }

    public function testEscaping(): void
    {
        $this->insertWish(1, '"><script>alert(1)</script> & Co', 'new', image: 'https://cdn.example.com/a.jpg"><x');
        [, $html] = $this->render(1, ['SITE_NAME' => "Tom's <Wishes>"]);
        self::assertStringNotContainsString('<script>', $html);
        self::assertStringNotContainsString('<x', $html);
        self::assertStringNotContainsString('<Wishes>', $html);
        self::assertStringContainsString('content="&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt; &amp; Co"', $html);
        self::assertStringContainsString('content="Tom&apos;s &lt;Wishes&gt;"', $html);
        // the broken image URL is left out
        self::assertStringNotContainsString('og:image', $html);
        self::assertStringContainsString('content="summary"', $html);
    }

    public function testMissingOrInsecureImageAndNoPublicUrl(): void
    {
        $this->insertWish(1, 'A', 'new', image: null);
        $this->insertWish(2, 'B', 'new', image: 'http://cdn.example.com/b.jpg');
        $env = ['PUBLIC_URL' => ''];
        foreach ([1, 2] as $id) {
            [, $html] = $this->render($id, $env);
            self::assertStringNotContainsString('og:image', $html);
            self::assertStringNotContainsString('og:url', $html);
        }
    }

    public function testUnknownWishIsA404WithThePlainPage(): void
    {
        self::assertSame([404, self::HTML], $this->render(9));
    }

    public function testInjectWithoutTitle(): void
    {
        $html = SharePage::inject("<html><head><meta charset=\"UTF-8\" /></head><body></body></html>", '<title>X</title>');
        self::assertStringContainsString('<title>X</title>', $html);
        self::assertLessThan(strpos($html, '</head>'), strpos($html, '<title>X'));
        self::assertSame('<p>no head</p>', SharePage::inject('<p>no head</p>', '<title>X</title>'));
    }
}
