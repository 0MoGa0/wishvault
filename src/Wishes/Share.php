<?php

declare(strict_types=1);

namespace WishVault\Wishes;

use WishVault\Config;
use WishVault\Db\Cache;
use WishVault\Db\Database;
use WishVault\Http\ApiError;
use WishVault\Support\Data;
use WishVault\Support\Text;
use WishVault\Upstream\GameVault;

/**
 * Public share view of one wish. Exists for every wish (rejected ones too),
 * so it only contains what guests may see anyway: no status, reason, note
 * or names. Available wishes get a few facts from GameVault (bot, cached).
 *
 * @phpstan-type ShareView array{id: int, title: string, image_url: ?string, store_url: ?string, votes: int, available: bool, share_url: ?string, description: ?string, genres: list<string>, developers: list<string>, release_date: ?string, gamevault_url: ?string}
 */
final readonly class Share
{
    public const int GAMEVAULT_TTL = 6 * 3600;
    public const int DESCRIPTION_MAX = 600;
    public const int MAX_GENRES = 5;
    public const int MAX_DEVELOPERS = 3;

    public function __construct(
        private Config $config,
        private \PDO $pdo,
        private GameVault $gameVault,
        private Cache $cache,
    ) {
    }

    /**
     * @param bool $fetch false: use cached GameVault facts only, never ask GameVault
     * @return ShareView
     * @throws ApiError not_found
     */
    public function get(int $id, bool $fetch = true): array
    {
        $row = Database::run(
            $this->pdo,
            'SELECT w.id, w.title, w.image_url, w.store_url, w.status, w.gv_game_id,
                (SELECT COUNT(*) FROM votes v WHERE v.wish_id = w.id) AS vote_count
             FROM wishes w WHERE w.id = :id',
            ['id' => $id],
        )->fetch();
        if (!is_array($row)) {
            throw ApiError::notFound();
        }
        $gvId = Data::int($row, 'gv_game_id');
        $available = Data::str($row, 'status') === 'available' && $gvId !== null;
        $facts = $available ? $this->facts($gvId, $fetch) : null;
        $view = [
            'id' => $id,
            'title' => (string) Data::str($row, 'title'),
            'image_url' => Data::str($row, 'image_url'),
            'store_url' => Data::str($row, 'store_url'),
            'votes' => (int) Data::int($row, 'vote_count'),
            'available' => $available,
            'share_url' => $this->config->publicUrl === null ? null : rtrim($this->config->publicUrl, '/') . '/share/' . $id,
            'description' => null,
            'genres' => [],
            'developers' => [],
            'release_date' => null,
            'gamevault_url' => null,
        ];
        if ($available && $facts !== false) {
            $view['gamevault_url'] = $this->config->gamevaultPublicUrl === ''
                ? null
                : $this->config->gamevaultPublicUrl . '/library/' . $gvId;
            if ($facts !== null) {
                $view = array_merge($view, $facts);
            }
        }
        return $view;
    }

    /**
     * Cached facts of a GameVault game.
     *
     * @return array{description: ?string, genres: list<string>, developers: list<string>, release_date: ?string}|false|null
     *         false: the game no longer exists; null: unknown (GameVault unreachable or not fetched)
     */
    private function facts(int $gvId, bool $fetch): array|false|null
    {
        $key = 'share:gv:' . $gvId;
        $cached = $this->cache->get($key);
        if (is_array($cached)) {
            return $cached === [] ? false : self::parseFacts($cached);
        }
        if (!$fetch) {
            return null;
        }
        try {
            $game = $this->gameVault->game($gvId);
        } catch (ApiError) {
            // GameVault down or bot not configured: the page works without the facts (not cached, retried next time)
            return null;
        }
        if ($game === null) {
            $this->cache->set($key, [], self::GAMEVAULT_TTL);
            return false;
        }
        $facts = self::extract($game);
        $this->cache->set($key, $facts, self::GAMEVAULT_TTL);
        return $facts;
    }

    /**
     * @param array<array-key, mixed> $game
     * @return array{description: ?string, genres: list<string>, developers: list<string>, release_date: ?string}
     */
    public static function extract(array $game): array
    {
        $meta = Data::arr($game, 'metadata') ?? [];
        $description = Text::plain(Data::str($meta, 'description') ?? '');
        $date = Data::str($meta, 'release_date') ?? Data::str($game, 'release_date');
        return [
            'description' => $description === '' ? null : Text::truncate($description, self::DESCRIPTION_MAX),
            'genres' => self::names($meta, 'genres', self::MAX_GENRES),
            'developers' => self::names($meta, 'developers', self::MAX_DEVELOPERS),
            'release_date' => $date !== null && preg_match('/^\d{4}-\d{2}-\d{2}/', $date, $m) === 1 ? $m[0] : null,
        ];
    }

    /**
     * @param array<array-key, mixed> $cached
     * @return array{description: ?string, genres: list<string>, developers: list<string>, release_date: ?string}
     */
    private static function parseFacts(array $cached): array
    {
        $list = static fn (string $key): array => array_values(array_filter(Data::arr($cached, $key) ?? [], 'is_string'));
        return [
            'description' => Data::str($cached, 'description'),
            'genres' => $list('genres'),
            'developers' => $list('developers'),
            'release_date' => Data::str($cached, 'release_date'),
        ];
    }

    /**
     * @param array<array-key, mixed> $meta
     * @return list<string>
     */
    private static function names(array $meta, string $key, int $max): array
    {
        $out = [];
        foreach (Data::rows($meta, $key) as $item) {
            $name = trim(Data::str($item, 'name') ?? '');
            if ($name !== '' && !in_array($name, $out, true)) {
                $out[] = $name;
            }
        }
        return array_slice($out, 0, $max);
    }
}
