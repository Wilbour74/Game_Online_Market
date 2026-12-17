<?php

namespace App\Services;

use App\Models\Games;
use Illuminate\Database\Eloquent\Collection;

/**
 * Présélection, sans appel au modèle, des jeux qui correspondent à une
 * demande : les mots de la question (« zombies », « à deux », « stratégie »)
 * sont comparés aux tags RAWG et aux genres de chaque jeu.
 *
 * Le modèle de prod (llama3.2:1b) ne sait pas trier un catalogue de 50 jeux :
 * il recopie des lignes voisines ou invente des titres, même avec les tags.
 * Quand la question cite un thème ou un genre, la réponse est donc construite
 * avec ces jeux, sans appel au modèle.
 */
class GameRequestMatcher
{
    /** Jeux présélectionnés au plus. */
    public const MAX_SHORTLIST = 8;

    /**
     * Thèmes : libellé, mots de la question (minuscules, sans accents), tags RAWG.
     * Un thème vaut plus qu'un genre : « zombies » départage mieux qu'« action ».
     */
    private const THEMES = [
        ['zombies', ['zombie', 'zombies', 'mort vivant', 'morts vivants'], ['zombies']],
        ['horreur', ['horreur', 'horror', 'peur', 'flippant', 'flippants', 'effrayant', 'effrayants', 'epouvante'], ['horror', 'survival-horror', 'psychological-horror']],
        ['coop', ['coop', 'co op', 'cooperation', 'cooperatif', 'a deux', 'entre amis', 'entre potes', 'avec un ami', 'avec des amis', 'avec un pote', 'avec mon pote', 'deux joueurs', '2 joueurs', 'ecran partage'], ['co-op', 'online-co-op', 'local-co-op', 'cooperative', 'co-op-campaign', 'split-screen']],
        ['multijoueur', ['multijoueur', 'multi', 'en ligne', 'online', 'pvp', 'jcj'], ['multiplayer', 'online-multiplayer', 'online-pvp', 'pvp', 'local-multiplayer']],
        ['survie', ['survie', 'survival'], ['survival']],
        ['monde ouvert', ['monde ouvert', 'open world'], ['open-world']],
        ['science-fiction', ['science fiction', 'sci fi', 'scifi', 'futuriste', 'espace', 'spatial', 'cyberpunk'], ['sci-fi', 'space', 'cyberpunk', 'futuristic']],
        ['fantasy', ['fantasy', 'fantastique', 'medieval', 'dragon', 'dragons', 'magie', 'chevalier', 'chevaliers'], ['fantasy', 'dark-fantasy', 'medieval', 'magic', 'dragons']],
        ['post-apocalyptique', ['post apocalyptique', 'post apo', 'apocalypse', 'apocalyptique'], ['post-apocalyptic']],
        ['guerre', ['guerre', 'militaire', 'soldat', 'soldats'], ['war', 'world-war-ii', 'military']],
        ['infiltration', ['infiltration', 'furtif', 'discretion', 'stealth'], ['stealth']],
        ['histoire', ['histoire', 'scenario', 'narratif', 'choix'], ['story-rich', 'choices-matter', 'multiple-endings']],
        ['relaxant', ['relaxant', 'calme', 'detente', 'chill', 'reposant', 'cosy', 'mignon'], ['relaxing', 'cute', 'family-friendly']],
        ['difficile', ['difficile', 'dur', 'exigeant', 'soulslike', 'souls like'], ['difficult', 'souls-like']],
        ['roguelike', ['roguelike', 'roguelite', 'rogue like', 'rogue lite'], ['roguelike', 'roguelite']],
        ['humour', ['drole', 'humour', 'marrant', 'rigolo'], ['funny', 'comedy']],
        ['vampires', ['vampire', 'vampires'], ['vampire']],
        ['monstres', ['monstre', 'monstres', 'demon', 'demons'], ['monsters', 'demons']],
        ['crime', ['mafia', 'crime', 'gangster', 'gangsters', 'braquage'], ['mafia', 'crime', 'heist']],
        ['gore', ['gore', 'sanglant', 'violent'], ['gore', 'blood', 'violent']],
    ];

    /** Genres : libellé, mots de la question, slug du genre RAWG. */
    private const GENRES = [
        ['action', ['action'], 'action'],
        ['aventure', ['aventure', 'adventure'], 'adventure'],
        ['RPG', ['rpg', 'jeu de role', 'jeux de role'], 'role-playing-games-rpg'],
        ['stratégie', ['strategie', 'strategy', 'tactique', 'tactiques'], 'strategy'],
        ['tir', ['tir', 'shooter', 'fps', 'tps'], 'shooter'],
        ['course', ['course', 'courses', 'voiture', 'voitures', 'racing', 'pilotage'], 'racing'],
        ['plateforme', ['plateforme', 'plateformes', 'platformer'], 'platformer'],
        ['combat', ['combat', 'combats', 'baston', 'fighting'], 'fighting'],
        ['réflexion', ['reflexion', 'puzzle', 'puzzles', 'enigme', 'enigmes', 'casse tete'], 'puzzle'],
        ['simulation', ['simulation', 'gestion'], 'simulation'],
        ['indépendant', ['inde', 'independant', 'indie'], 'indie'],
        ['cartes', ['carte', 'cartes', 'deckbuilding'], 'card'],
        ['arcade', ['arcade'], 'arcade'],
    ];

    public function __construct(private readonly OllamaGameAdvisor $advisor) {}

    /**
     * Jeux qui partagent le plus de thèmes et de genres avec la question, du
     * plus pertinent au moins pertinent (à égalité, l'ordre du catalogue), et
     * libellés français des thèmes et genres reconnus. Aucun jeu quand la
     * question ne cite aucun thème ni genre connu, ou cite un thème qu'aucun
     * jeu n'a (« pêche » n'est pas reconnu, « relaxant » l'est).
     *
     * @param  Collection<int, Games>  $games
     * @return array{games: Collection<int, Games>, labels: list<string>}
     */
    public function match(Collection $games, string $question): array
    {
        $text = ' '.$this->advisor->normalize($question).' ';
        // Le mot ou son pluriel en « s » : « horreurs », « chevalier » → « chevaliers ».
        $asked = fn (array $words): bool => collect($words)->contains(fn (string $word): bool => str_contains($text, ' '.$word.' ') || str_contains($text, ' '.$word.'s '));

        $themes = array_values(array_filter(self::THEMES, fn (array $theme): bool => $asked($theme[1])));
        $genres = array_values(array_filter(self::GENRES, fn (array $genre): bool => $asked($genre[1])));
        $labels = [...array_column($themes, 0), ...array_column($genres, 0)];

        if ($labels === []) {
            return ['games' => new Collection, 'labels' => []];
        }

        $scored = $games
            ->map(function (Games $game) use ($themes, $genres): array {
                $tags = is_array($game->tags) ? $game->tags : [];
                $slugs = $game->types->pluck('slug')->all();
                $themeHits = count(array_filter($themes, fn (array $theme): bool => array_intersect($theme[2], $tags) !== []));
                $genreHits = count(array_filter($genres, fn (array $genre): bool => in_array($genre[2], $slugs, true)));

                return [$game, $themeHits * 2 + $genreHits];
            })
            ->filter(fn (array $item): bool => $item[1] > 0);

        // Un thème demandé que personne n'a : pas de jeux pris sur le seul genre.
        $best = (int) $scored->max(fn (array $item): int => $item[1]);
        if ($themes !== [] && $best < 2) {
            return ['games' => new Collection, 'labels' => $labels];
        }

        $ranked = $scored
            ->filter(fn (array $item): bool => $item[1] === $best || $item[1] >= 2)
            ->sortBy([fn (array $a, array $b): int => $b[1] <=> $a[1]])
            ->take(self::MAX_SHORTLIST)
            ->map(fn (array $item): Games => $item[0])
            ->values()
            ->all();

        return ['games' => new Collection($ranked), 'labels' => $labels];
    }
}
