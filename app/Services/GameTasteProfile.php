<?php

namespace App\Services;

use App\Enums\StatusEnum;
use App\Models\GameActivity;
use App\Models\Games;
use App\Models\GameType;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Activité d'un utilisateur connecté (fiches ouvertes, genres filtrés, jeux
 * achetés) et jeux du catalogue qui s'en rapprochent, pour la recommandation
 * intelligente.
 */
class GameTasteProfile
{
    /** Une même action répétée dans ce délai (rechargement, pagination) ne compte qu'une fois. */
    private const DEDUPLICATION_MINUTES = 30;

    /** Seule l'activité récente décrit les goûts actuels. */
    private const ACTIVITY_DAYS = 90;

    private const VIEWED_GAMES = 10;

    private const TOP_GENRES = 5;

    private const PURCHASED_GAMES = 20;

    /** Un achat en dit plus qu'une visite. */
    private const PURCHASE_WEIGHT = 3;

    /** Un jeu de la même série qu'un jeu vu ou acheté (« Resident Evil 2 » après « Resident Evil 4 »). */
    private const SERIES_BONUS = 5;

    public function __construct(private readonly OllamaGameAdvisor $advisor) {}

    public function recordGameView(User $user, Games $game): void
    {
        $this->record($user, GameActivity::GAME_VIEW, ['game_id' => $game->id]);
    }

    /**
     * @param  list<string>  $slugs
     */
    public function recordGenreViews(User $user, array $slugs): void
    {
        GameType::query()
            ->whereIn('slug', $slugs)
            ->pluck('id')
            ->each(fn (int $id) => $this->record($user, GameActivity::GENRE_VIEW, ['game_type_id' => $id]));
    }

    /**
     * Profil récent : jeux les plus consultés, genres les plus visités (genres
     * filtrés, et genres des jeux consultés et achetés) et jeux achetés. Null
     * sans aucune activité.
     *
     * @return array{viewed: Collection<int, Games>, genres: array<string, int>, purchased: Collection<int, Games>}|null
     */
    public function profile(User $user): ?array
    {
        $since = now()->subDays(self::ACTIVITY_DAYS);

        $viewCounts = GameActivity::query()
            ->where('user_id', $user->id)
            ->where('type', GameActivity::GAME_VIEW)
            ->where('created_at', '>=', $since)
            ->selectRaw('game_id, COUNT(*) as views')
            ->groupBy('game_id')
            ->orderByDesc('views')
            ->limit(self::VIEWED_GAMES)
            ->pluck('views', 'game_id');

        $viewed = Games::query()
            ->with('types:id,name')
            ->whereIn('id', $viewCounts->keys())
            ->get(['id', 'name'])
            ->sortByDesc(fn (Games $game): int => (int) $viewCounts[$game->id])
            ->values();

        $purchased = Games::query()
            ->with('types:id,name')
            ->whereHas('keys.orders', fn (Builder $orders) => $orders
                ->where('user_id', $user->id)
                ->where('status', StatusEnum::PAID))
            ->orderBy('name')
            ->limit(self::PURCHASED_GAMES)
            ->get(['id', 'name']);

        $genres = GameActivity::query()
            ->where('game_activities.user_id', $user->id)
            ->where('type', GameActivity::GENRE_VIEW)
            ->where('game_activities.created_at', '>=', $since)
            ->join('game_types', 'game_types.id', '=', 'game_activities.game_type_id')
            ->selectRaw('game_types.name as name, COUNT(*) as visits')
            ->groupBy('game_types.name')
            ->pluck('visits', 'name')
            ->map(fn (mixed $visits): int => (int) $visits)
            ->all();

        $add = function (Games $game, int $weight) use (&$genres): void {
            foreach ($game->types as $type) {
                $genres[$type->name] = ($genres[$type->name] ?? 0) + $weight;
            }
        };

        $viewed->each(fn (Games $game) => $add($game, (int) $viewCounts[$game->id]));
        $purchased->each(fn (Games $game) => $add($game, self::PURCHASE_WEIGHT));

        if ($viewed->isEmpty() && $purchased->isEmpty() && $genres === []) {
            return null;
        }

        arsort($genres);

        return [
            'viewed' => new Collection($viewed->all()),
            'genres' => array_slice($genres, 0, self::TOP_GENRES, true),
            'purchased' => $purchased,
        ];
    }

    /**
     * Jeux à découvrir les plus proches du profil, jeux déjà vus ou achetés
     * exclus : la somme des scores de leurs genres, plus un bonus pour un jeu de
     * la même série qu'un jeu vu ou acheté.
     *
     * @param  array{viewed: Collection<int, Games>, genres: array<string, int>, purchased: Collection<int, Games>}  $profile
     * @return Collection<int, Games>
     */
    public function candidates(array $profile, int $limit): Collection
    {
        $known = $profile['viewed']->concat($profile['purchased']);
        $series = $known
            ->map(fn (Games $game): string => $this->series($game->name))
            ->filter()
            ->unique()
            ->values();

        $scored = Games::query()
            ->with('types:id,name')
            ->whereNotIn('id', $known->pluck('id'))
            ->get(['id', 'name'])
            ->map(function (Games $game) use ($profile, $series): array {
                $score = $game->types->sum(fn (GameType $type): int => $profile['genres'][$type->name] ?? 0);

                if ($series->contains($this->series($game->name))) {
                    $score += self::SERIES_BONUS;
                }

                return [$game, $score];
            })
            ->filter(fn (array $scored): bool => $scored[1] > 0)
            ->sortByDesc(fn (array $scored): int => $scored[1])
            ->take($limit)
            ->map(fn (array $scored): Games => $scored[0]);

        return new Collection($scored->values()->all());
    }

    /**
     * Les deux premiers mots du nom, assez longs pour désigner une série
     * (« resident evil »), ou une chaîne vide.
     */
    private function series(string $name): string
    {
        $words = explode(' ', $this->advisor->normalize($name));

        return count($words) >= 2 && strlen($words[0].$words[1]) >= 6 ? $words[0].' '.$words[1] : '';
    }

    /**
     * @param  array<string, int>  $target
     */
    private function record(User $user, string $type, array $target): void
    {
        $recent = GameActivity::query()
            ->where('user_id', $user->id)
            ->where('type', $type)
            ->where($target)
            ->where('created_at', '>=', now()->subMinutes(self::DEDUPLICATION_MINUTES))
            ->exists();

        if (! $recent) {
            GameActivity::query()->create(['user_id' => $user->id, 'type' => $type, ...$target]);
        }
    }
}
