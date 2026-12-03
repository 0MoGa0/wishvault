<?php

declare(strict_types=1);

namespace WishVault\Tests\Api;

use WishVault\App;
use WishVault\Db\Database;
use WishVault\Tests\TestCase;
use WishVault\Wishes\Share;

final class ShareTest extends TestCase
{
    private const array ENV = [
        'GAMEVAULT_USERNAME' => 'bot',
        'GAMEVAULT_PASSWORD' => 'pw',
        'GAMEVAULT_PUBLIC_URL' => 'https://games.example.com',
        'PUBLIC_URL' => 'https://wishes.example.com/',
    ];
    private const string GAME = '#/api/games/42$#';

    protected function setUp(): void
    {
        parent::setUp();
        $this->standardUsers();
        $this->gvLogin('bot', 'pw', 'bt');
    }

    private function shareApp(): App
    {
        return $this->app(self::ENV);
    }

    private function insertWish(int $id, string $status, ?int $gvId = null, int $votes = 0, ?string $reason = null): void
    {
        Database::run($this->pdo, "INSERT INTO users (id, username, role, first_seen_at, last_seen_at) VALUES (:id, :n, 1, 'x', 'x')
            ON CONFLICT DO NOTHING", ['id' => 11, 'n' => 'alice']);
        Database::run(
            $this->pdo,
            "INSERT INTO wishes (id, source, source_id, title, title_normalized, image_url, store_url, status, reason, note, gv_game_id, created_by_user, created_at, updated_at)
             VALUES (:id, 'steam', :sid, :t, 'x', :img, :store, :s, :r, 'secret note', :gv, 11, '2026-01-01T00:00:00Z', '2026-01-01T00:00:00Z')",
            [
                'id' => $id,
                'sid' => (string) (1000 + $id),
                't' => "Game $id",
                'img' => "https://cdn.example.com/$id.jpg",
                'store' => "https://store.steampowered.com/app/$id/",
                's' => $status,
                'r' => $reason,
                'gv' => $gvId,
            ],
        );
        for ($i = 0; $i < $votes; $i++) {
            Database::run($this->pdo, 'INSERT INTO voters (id, token_hash, created_at, last_seen_at) VALUES (:v, :h, :c, :c) ON CONFLICT DO NOTHING', ['v' => 100 + $i, 'h' => 'h' . $i, 'c' => 'x']);
            Database::run($this->pdo, 'INSERT INTO votes (wish_id, voter_id, created_at) VALUES (:w, :v, :c)', ['w' => $id, 'v' => 100 + $i, 'c' => 'x']);
        }
    }

    private function gvGame(): void
    {
        $this->http->json(self::GAME, [
            'id' => 42,
            'title' => 'Game 1',
            'release_date' => '2011-04-19T00:00:00.000Z',
            'metadata' => [
                'description' => '<p>A <b>great</b> game &amp; more.</p><p>Second&nbsp;part.</p>',
                'release_date' => '2011-04-18T00:00:00.000Z',
                'genres' => array_map(static fn (string $n): array => ['name' => $n], ['Puzzle', 'Action', 'Puzzle', 'A', 'B', 'C', 'D']),
                'developers' => [['name' => 'Valve'], ['name' => ''], ['id' => 3]],
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function share(App $app, int $id): array
    {
        $res = self::call($app, 'GET', "/api/v1/wishes/$id/share");
        self::assertSame(200, $res->status);
        return self::body($res);
    }

    public function testAvailableWishWithGameVaultFacts(): void
    {
        $this->insertWish(1, 'available', 42, votes: 3);
        $this->gvGame();
        self::assertSame([
            'id' => 1,
            'title' => 'Game 1',
            'image_url' => 'https://cdn.example.com/1.jpg',
            'store_url' => 'https://store.steampowered.com/app/1/',
            'votes' => 3,
            'available' => true,
            'share_url' => 'https://wishes.example.com/share/1',
            'description' => 'A great game & more. Second part.',
            'genres' => ['Puzzle', 'Action', 'A', 'B', 'C'],
            'developers' => ['Valve'],
            'release_date' => '2011-04-18',
            'gamevault_url' => 'https://games.example.com/library/42',
        ], $this->share($this->shareApp(), 1));
    }

    public function testSecondCallUsesTheCache(): void
    {
        $this->insertWish(1, 'available', 42);
        $this->gvGame();
        $app = $this->shareApp();
        $first = $this->share($app, 1);
        $second = $this->share($app, 1);
        self::assertSame($first, $second);
        self::assertSame(1, $this->http->count(self::GAME));

        // expired after 6 hours
        $this->clock->advance('+' . (Share::GAMEVAULT_TTL + 1) . ' seconds');
        $this->share($this->shareApp(), 1);
        self::assertSame(2, $this->http->count(self::GAME));
    }

    public function testAvailableWishWhileGameVaultIsDown(): void
    {
        $this->insertWish(1, 'available', 42, votes: 1);
        $this->http->fail(self::GAME);
        $app = $this->shareApp();
        $view = $this->share($app, 1);
        self::assertTrue($view['available']);
        self::assertNull($view['description']);
        self::assertSame([], $view['genres']);
        self::assertSame('https://games.example.com/library/42', $view['gamevault_url']);

        // failures are not cached
        $this->gvGame();
        self::assertSame(['Valve'], $this->share($app, 1)['developers']);
    }

    public function testAvailableWithoutBotAccount(): void
    {
        $this->insertWish(1, 'available', 42);
        $res = self::call($this->app(['PUBLIC_URL' => 'https://wishes.example.com']), 'GET', '/api/v1/wishes/1/share');
        self::assertSame(200, $res->status);
        self::assertNull(self::body($res)['description']);
        self::assertSame(0, $this->http->count(self::GAME));
    }

    public function testDeletedGameHasNoLink(): void
    {
        $this->insertWish(1, 'available', 42);
        $this->http->status(self::GAME, 404);
        $app = $this->shareApp();
        self::assertNull($this->share($app, 1)['gamevault_url']);
        self::assertNull($this->share($app, 1)['gamevault_url']);
        self::assertSame(1, $this->http->count(self::GAME));
    }

    public function testNotAvailableWishOnlyShowsBasics(): void
    {
        $this->insertWish(1, 'queued', votes: 2);
        $this->insertWish(2, 'available'); // available by hand, not matched: nothing to link
        $app = $this->app();
        $view = $this->share($app, 1);
        self::assertFalse($view['available']);
        self::assertSame(2, $view['votes']);
        self::assertNull($view['share_url']);
        self::assertNull($view['description']);
        self::assertNull($view['gamevault_url']);
        self::assertFalse($this->share($app, 2)['available']);
        self::assertSame([], $this->http->requests);
    }

    public function testRejectedWishRevealsNoStatusOrReason(): void
    {
        $this->insertWish(1, 'rejected', reason: 'Not a LAN game');
        $res = self::call($this->shareApp(), 'GET', '/api/v1/wishes/1/share');
        self::assertSame(200, $res->status);
        self::assertFalse(self::body($res)['available']);
        foreach (['rejected', 'Not a LAN game', 'secret note', 'alice', 'status', 'reason'] as $secret) {
            self::assertStringNotContainsString($secret, $res->body);
        }
        // guests cannot see the wish itself
        self::assertSame(404, self::call($this->shareApp(), 'GET', '/api/v1/wishes/1')->status);
    }

    public function testSameViewForEveryCaller(): void
    {
        $this->insertWish(1, 'queued');
        $guest = self::call($this->app(), 'GET', '/api/v1/wishes/1/share')->body;
        $admin = self::send($this->app(), 'GET', '/api/v1/wishes/1/share', null, $this->bearer('a1'))->body;
        self::assertSame($guest, $admin);
    }

    public function testUnknownWish(): void
    {
        $res = self::call($this->shareApp(), 'GET', '/api/v1/wishes/9/share');
        self::assertSame(404, $res->status);
        self::assertSame('not_found', self::errorCode($res));
    }
}
