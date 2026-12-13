<?php

namespace App\Services;

use App\Models\Games;
use App\Models\GameType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class RawgGameImporter
{
    private const FREE_TO_PLAY_GAME_SLUGS = [
        'apex-legends',
        'counter-strike-2',
        'destiny-2',
        'dota-2',
        'fall-guys',
        'fortnite',
        'genshin-impact',
        'league-of-legends',
        'overwatch-2',
        'path-of-exile',
        'pubg-battlegrounds',
        'roblox',
        'team-fortress-2',
        'the-sims-4',
        'valorant',
        'warframe',
        'world-of-tanks',
        'world-of-warships',
    ];

    /**
     * Import only RAWG games with a unique, exact match in the Steam Store.
     *
     * @param  array<int, mixed>  $games
     */
    public function importPage(array $games, int $limit, SteamAppIdResolver $steamAppIdResolver): int
    {
        $now = now()->toDateTimeString();
        $gameRows = [];
        $gameTypeNames = [];
        $typeRows = [];

        foreach ($games as $game) {
            if (! is_array($game)
                || ! isset($game['id'], $game['name'])
                || ! is_numeric($game['id'])
                || ! is_string($game['name'])
                || $this->hasFreeToPlayTag($game)) {
                continue;
            }

            $steamId = $steamAppIdResolver->resolve($game['name']);
            if ($steamId === null) {
                Log::info('RAWG game skipped because no unique exact Steam match was found.', [
                    'rawg_id' => $game['id'],
                    'name' => $game['name'],
                ]);

                continue;
            }

            $licence = 'RAWG-'.$game['id'];
            $gameRows[$licence] = [
                'licence' => $licence,
                'name' => $game['name'],
                'image' => is_string($game['background_image'] ?? null) ? $game['background_image'] : null,
                'steam_id' => $steamId,
                'tags' => $this->encodedTags($game),
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $gameTypeNames[$licence] = [];

            foreach (($game['genres'] ?? []) as $genre) {
                if (! is_array($genre) || ! is_string($genre['name'] ?? null) || trim($genre['name']) === '') {
                    continue;
                }

                $genreName = trim($genre['name']);
                $genreSlug = is_string($genre['slug'] ?? null) && trim($genre['slug']) !== ''
                    ? Str::slug($genre['slug'])
                    : Str::slug($genreName);
                if ($genreSlug === '') {
                    continue;
                }

                $typeRows[$genreName] = [
                    'name' => $genreName,
                    'slug' => $genreSlug,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                $gameTypeNames[$licence][$genreName] = true;
            }

            if (count($gameRows) >= $limit) {
                break;
            }
        }

        if ($gameRows === []) {
            return 0;
        }

        $usedTypeNames = [];
        foreach ($gameTypeNames as $names) {
            foreach (array_keys($names) as $name) {
                $usedTypeNames[$name] = true;
            }
        }
        $typeRows = array_intersect_key($typeRows, $usedTypeNames);

        return DB::transaction(function () use ($gameRows, $gameTypeNames, $typeRows, $now): int {
            Games::query()->upsert(
                array_values($gameRows),
                ['licence'],
                ['name', 'image', 'steam_id', 'tags', 'updated_at'],
            );

            if ($typeRows !== []) {
                GameType::query()->upsert(
                    array_values($typeRows),
                    ['name'],
                    ['slug', 'updated_at'],
                );
            }

            $gameIds = Games::query()
                ->whereIn('licence', array_keys($gameRows))
                ->pluck('id', 'licence');
            $typeIds = $typeRows === []
                ? collect()
                : GameType::query()->whereIn('name', array_keys($typeRows))->pluck('id', 'name');

            DB::table('game_game_type')->whereIn('game_id', $gameIds->values()->all())->delete();

            $pivotRows = [];
            foreach ($gameTypeNames as $licence => $names) {
                $gameId = $gameIds->get($licence);
                foreach (array_keys($names) as $name) {
                    $typeId = $typeIds->get($name);
                    if ($gameId !== null && $typeId !== null) {
                        $pivotRows[] = [
                            'game_id' => $gameId,
                            'game_type_id' => $typeId,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }
                }
            }

            if ($pivotRows !== []) {
                DB::table('game_game_type')->insert($pivotRows);
            }

            return count($gameRows);
        });
    }

    /**
     * Slugs des tags anglais d'un jeu RAWG (« zombies », « co-op »…), sans
     * doublon. RAWG renvoie aussi des tags russes : ils sont ignorés. Null
     * quand la réponse ne contient pas de tags.
     *
     * @param  array<string, mixed>  $game
     * @return list<string>|null
     */
    public function tagSlugs(array $game): ?array
    {
        if (! is_array($game['tags'] ?? null)) {
            return null;
        }

        $slugs = [];

        foreach ($game['tags'] as $tag) {
            if (! is_array($tag) || ($tag['language'] ?? 'eng') !== 'eng' || ! is_string($tag['slug'] ?? null)) {
                continue;
            }

            $slug = Str::slug($tag['slug']);

            if ($slug !== '') {
                $slugs[$slug] = true;
            }
        }

        return array_keys($slugs);
    }

    /**
     * @param  array<string, mixed>  $game
     */
    private function encodedTags(array $game): ?string
    {
        $slugs = $this->tagSlugs($game);

        return $slugs === null ? null : json_encode($slugs, JSON_THROW_ON_ERROR);
    }

    /**
     * RAWG may identify free games with a tag, but some known free games are untagged.
     *
     * @param  array<string, mixed>  $game
     */
    private function hasFreeToPlayTag(array $game): bool
    {
        if (is_string($game['name'] ?? null)
            && in_array(Str::slug($game['name']), self::FREE_TO_PLAY_GAME_SLUGS, true)) {
            return true;
        }

        foreach (($game['tags'] ?? []) as $tag) {
            if (! is_array($tag)) {
                continue;
            }

            $slug = is_string($tag['slug'] ?? null) ? Str::slug($tag['slug']) : '';
            $name = is_string($tag['name'] ?? null) ? Str::slug($tag['name']) : '';

            if ($slug === 'free-to-play' || $name === 'free-to-play') {
                return true;
            }
        }

        return false;
    }
}
