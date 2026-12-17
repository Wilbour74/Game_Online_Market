<?php

namespace App\Services;

use App\Http\Requests\CatalogRequest;
use App\Models\Games;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use JsonException;

/**
 * Appels à Ollama et vérification des recommandations contre le catalogue,
 * partagés par le chat du conseiller et la recommandation intelligente.
 */
class OllamaGameAdvisor
{
    public const NOTHING_FOUND = "Je n'ai pas trouvé de jeu correspondant dans le catalogue. Peux-tu préciser ta demande (genre, ambiance, jeu que tu as aimé) ?";

    /**
     * Plafond de tokens générés par défaut. Sur CPU le modèle écrit ~6 tokens/s :
     * sans plafond il peut écrire 300 tokens et plus, soit près d'une minute.
     */
    public const MAX_TOKENS = 220;

    /** Thèmes montrés au modèle par jeu, au plus : chaque mot allonge le prompt. */
    private const MAX_THEMES = 6;

    /**
     * Tags RAWG utiles pour conseiller un jeu, par priorité, avec leur libellé
     * français. Les autres tags (« steam-achievements », « great-soundtrack »…)
     * ne disent rien du jeu et ne sont pas envoyés.
     */
    private const THEMES = [
        'zombies' => 'zombies',
        'survival-horror' => 'survival horror',
        'horror' => 'horreur',
        'psychological-horror' => 'horreur psychologique',
        'post-apocalyptic' => 'post-apocalyptique',
        'survival' => 'survie',
        'co-op' => 'coop',
        'online-co-op' => 'coop en ligne',
        'local-co-op' => 'coop locale',
        'split-screen' => 'écran partagé',
        'pvp' => 'JcJ',
        'battle-royale' => 'battle royale',
        'open-world' => 'monde ouvert',
        'sci-fi' => 'science-fiction',
        'space' => 'espace',
        'aliens' => 'extraterrestres',
        'cyberpunk' => 'cyberpunk',
        'dark-fantasy' => 'dark fantasy',
        'fantasy' => 'fantasy',
        'medieval' => 'médiéval',
        'vampire' => 'vampires',
        'demons' => 'démons',
        'dragons' => 'dragons',
        'magic' => 'magie',
        'superhero' => 'super-héros',
        'war' => 'guerre',
        'world-war-ii' => 'Seconde Guerre mondiale',
        'military' => 'militaire',
        'historical' => 'historique',
        'western' => 'western',
        'pirates' => 'pirates',
        'stealth' => 'infiltration',
        'souls-like' => 'soulslike',
        'roguelike' => 'roguelike',
        'roguelite' => 'roguelite',
        'metroidvania' => 'metroidvania',
        'hack-and-slash' => 'hack and slash',
        'fps' => 'FPS',
        'third-person-shooter' => 'TPS',
        'turn-based' => 'tour par tour',
        'crafting' => 'artisanat',
        'base-building' => 'construction de base',
        'sandbox' => 'bac à sable',
        'exploration' => 'exploration',
        'story-rich' => 'riche en histoire',
        'choices-matter' => 'choix importants',
        'mystery' => 'mystère',
        'detective' => 'enquête',
        'gore' => 'gore',
        'funny' => 'humour',
        'cute' => 'mignon',
        'relaxing' => 'relaxant',
        'family-friendly' => 'familial',
        'anime' => 'anime',
        'multiplayer' => 'multijoueur',
        'singleplayer' => 'solo',
    ];

    /**
     * @param  list<array{role: string, content: string}>  $messages
     * @param  array<string, mixed>|null  $format
     *
     * @throws ConnectionException
     */
    public function chat(array $messages, ?array $format = null, ?int $maxTokens = null): Response
    {
        $url = rtrim((string) config('services.ollama.url'), '/');
        $request = Http::timeout((int) config('services.ollama.timeout', 120));

        if (! $this->usesOpenAiApi()) {
            return $request->post($url.'/api/chat', array_filter([
                'model' => config('services.ollama.model'),
                'stream' => false,
                'messages' => $messages,
                'format' => $format,
                'options' => ['num_predict' => $maxTokens ?? self::MAX_TOKENS],
            ], fn (mixed $value): bool => $value !== null));
        }

        // API compatible OpenAI (NVIDIA NIM) : la sortie JSON imposée passe par
        // response_format (json_schema), l'équivalent du « format » d'Ollama.
        // NVIDIA refuse nvext.guided_json pour Nemotron (erreur 400). Réflexion
        // désactivée (Nemotron) : elle consommerait le plafond de tokens et la
        // réponse arriverait vide.
        return $request->withToken((string) config('services.ollama.key'))
            ->acceptJson()
            ->post($url.'/chat/completions', array_filter([
                'model' => config('services.ollama.model'),
                'stream' => false,
                'messages' => $messages,
                'max_tokens' => $maxTokens ?? self::MAX_TOKENS,
                'temperature' => 0.2,
                'chat_template_kwargs' => ['enable_thinking' => false],
                'response_format' => $format === null ? null : [
                    'type' => 'json_schema',
                    'json_schema' => ['name' => 'answer', 'schema' => $format],
                ],
            ], fn (mixed $value): bool => $value !== null));
    }

    /**
     * Texte de la réponse du modèle, quel que soit le format de l'API :
     * « message.content » pour Ollama, « choices.0.message.content » pour OpenAI.
     */
    public function content(Response $response): mixed
    {
        return $response->json($this->usesOpenAiApi() ? 'choices.0.message.content' : 'message.content');
    }

    private function usesOpenAiApi(): bool
    {
        return config('services.ollama.api') === 'openai';
    }

    /**
     * Thèmes d'un jeu tirés de ses tags RAWG, en français et par priorité :
     * « zombies, survival horror, horreur ». Les genres RAWG (Action,
     * Adventure) ne disent pas qu'un jeu parle de zombies ; sans ces thèmes,
     * le modèle devrait le savoir de mémoire.
     *
     * @return list<string>
     */
    public function themes(Games $game): array
    {
        $tags = is_array($game->tags) ? $game->tags : [];
        $themes = [];

        foreach (self::THEMES as $slug => $label) {
            if (in_array($slug, $tags, true)) {
                $themes[] = $label;
            }

            if (count($themes) === self::MAX_THEMES) {
                break;
            }
        }

        return $themes;
    }

    /**
     * Les jeux envoyés au modèle, triés par nom, avec leurs genres.
     *
     * @param  Collection<int, Games>  $games
     *
     * @throws JsonException
     */
    public function catalogJson(Collection $games): string
    {
        return json_encode(
            $games->sortBy(fn (Games $game): string => mb_strtolower($game->name))
                ->map(fn (Games $game): array => [
                    'name' => $game->name,
                    'genres' => $game->types->pluck('name')->all(),
                ])
                ->values()
                ->all(),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        );
    }

    /**
     * Seconde demande, quand aucun jeu recommandé n'est dans le catalogue on lui redemande de ne recommander que des jeux du catalogue.
     *
     * @param  list<array{role: string, content: string}>  $messages
     * @param  list<string>  $unknown
     * @param  list<string>  $names
     * @return array{answer: string, recommendations: list<string>, unknown: list<string>}
     */
    public function retryWithCatalogGames(array $messages, string $answer, array $unknown, array $names, bool $listOnly = false, ?int $maxTokens = null): array
    {
        $review = ['answer' => self::NOTHING_FOUND, 'recommendations' => [], 'unknown' => $unknown];

        try {
            $response = $this->chat([
                ...$messages,
                ['role' => 'assistant', 'content' => $answer],
                ['role' => 'user', 'content' => 'Ces jeux ne sont pas dans le catalogue du site : '.implode(', ', $unknown)
                    .'. Recommande uniquement des jeux de la liste du catalogue, avec leur nom exact.'],
            ], maxTokens: $maxTokens);
        } catch (ConnectionException) {
            return $review;
        }

        $retried = $response->successful() ? $this->content($response) : null;

        if (is_string($retried) && trim($retried) !== '') {
            $retriedReview = $this->review(trim($retried), $names, $listOnly);

            if ($retriedReview['recommendations'] !== []) {
                return $retriedReview;
            }
        }

        return $review;
    }

    /**
     * Réponse vérifiée et triée. Les jeux cités font forcément partie du catalogue et sont trié par ordre alphabétique.
     * Avec `$listOnly`, seuls les jeux des lignes de liste comptent : un jeu
     * seulement cité dans le texte (« la suite de Dying Light ») n'est pas recommandé.
     *
     * @param  list<string>  $names
     * @return array{answer: string, recommendations: list<string>, unknown: list<string>}
     */
    public function review(string $answer, array $names, bool $listOnly = false): array
    {
        $kept = [];
        $found = [];
        $unknown = [];

        foreach (preg_split('/\R/u', $answer) ?: [] as $line) {
            $listed = $this->listedName($line);
            $match = $listed === null ? null : $this->closestName($listed, $names);

            if ($listed !== null && $match === null) {
                $unknown[] = $listed;

                continue;
            }

            if ($match !== null) {
                $found[] = $match;
            }

            $kept[] = $line;
        }

        $answer = trim((string) preg_replace("/\n{3,}/", "\n\n", implode("\n", $kept)));
        $found = array_values(array_unique([...($listOnly ? [] : $this->exactNamesInText($answer, $names)), ...$found]));
        usort($found, fn (string $a, string $b): int => strcasecmp(Str::ascii($a), Str::ascii($b)));

        return [
            'answer' => $answer,
            'recommendations' => array_slice($found, 0, CatalogRequest::MAX_NAMES),
            'unknown' => $unknown,
        ];
    }

    /** Minuscules sans accents, mots séparés par une seule espace. */
    public function normalize(string $text): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower(Str::ascii($text))));
    }

    /**
     * Noms exacts du catalogue cités dans un texte. La comparaison ignore la
     * casse, les accents et la ponctuation, et porte sur des mots entiers :
     * « Portal » ne correspond pas à « Portals ». Les noms les plus longs sont
     * cherchés d'abord puis retirés du texte : « Portal 2 » ne cite pas aussi
     * « Portal ».
     *
     * @param  list<string>  $names
     * @return list<string>
     */
    private function exactNamesInText(string $content, array $names): array
    {
        $text = ' '.$this->normalize($content).' ';
        $normalized = array_map(fn (string $name): string => $this->normalize($name), $names);
        $found = [];

        uasort($normalized, fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        foreach ($normalized as $index => $needle) {
            if ($needle !== '' && str_contains($text, ' '.$needle.' ')) {
                $found[] = $names[$index];
                $text = str_replace(' '.$needle.' ', '  ', $text);
            }
        }

        return $found;
    }

    /**
     * Récupération des noms comportant des ":" ou des tirets dans une liste. Sans ça on s'arrête avant d'avoir le nom complet.
     */
    private function listedName(string $line): ?string
    {
        if (preg_match('/^\s*(?:[-*•]|\d+[.)])\s+(.+)$/u', $line, $matches) !== 1) {
            return null;
        }

        $item = str_replace(['*', '_', '"', '«', '»', '“', '”'], '', $matches[1]);
        $parts = preg_split('/\s:(?:\s|$)|\s[-–—]\s/u', $item, 2) ?: [$item];

        if (count($parts) === 1) {
            $parts = preg_split('/:(?:\s|$)/u', $item, 2) ?: [$item];
        }

        $name = trim($parts[0]);

        return $name === '' ? null : $name;
    }

    /**
     * Récupération du nom le plus proche dans la liste. Ex: écrire "The Witcher 3" permet de retrouver "The Witcher 3: Wild Hunt". Permet aussi de retrouver un jeu malgré une faute.
     *
     * @param  list<string>  $names
     */
    public function closestName(string $written, array $names): ?string
    {
        $candidates = array_unique(array_filter([
            $this->normalize($written),
            $this->normalize((string) preg_replace('/\s*\([^)]*\)\s*$/u', '', $written)),
        ], fn (string $candidate): bool => strlen($candidate) >= 3 && strlen($candidate) <= 255));

        foreach ($candidates as $candidate) {
            $prefixed = [];
            $closest = null;
            $closestScore = 0.0;

            foreach ($names as $name) {
                $normalized = $this->normalize($name);

                if ($normalized === $candidate) {
                    return $name;
                }

                if (str_starts_with($normalized, $candidate.' ')) {
                    $prefixed[] = $name;
                }

                $longest = max(strlen($normalized), strlen($candidate));
                $score = $longest > 255 ? 0.0 : 1 - levenshtein($normalized, $candidate) / $longest;

                if ($score > $closestScore) {
                    [$closest, $closestScore] = [$name, $score];
                }
            }

            if (count($prefixed) === 1) {
                return $prefixed[0];
            }

            if ($closestScore >= 0.8) {
                return $closest;
            }
        }

        return null;
    }
}
