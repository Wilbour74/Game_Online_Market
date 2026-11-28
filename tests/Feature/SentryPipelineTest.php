<?php

namespace Tests\Feature;

use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Sentry\ClientBuilder;
use Sentry\Event;
use Sentry\Options;
use Sentry\SentrySdk;
use Sentry\Serializer\PayloadSerializer;
use Sentry\State\Hub;
use Sentry\Transport\Result;
use Sentry\Transport\ResultStatus;
use Sentry\Transport\TransportInterface;
use Tests\TestCase;

/**
 * Passe une vraie panne SQL à travers le vrai SDK, jusqu'au contenu envoyé.
 */
class SentryPipelineTest extends TestCase
{
    use RefreshDatabase;

    private const CODE = 'CODE-EN-CLAIR-SENTRY';

    /** @var list<Event> */
    public array $events = [];

    private Options $options;

    protected function tearDown(): void
    {
        SentrySdk::setCurrentHub(new Hub);
        GamesKeys::flushEventListeners();

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function bindSdk(array $options): Options
    {
        $test = $this;

        $transport = new class($test) implements TransportInterface
        {
            public function __construct(private SentryPipelineTest $test) {}

            public function send(Event $event): Result
            {
                $this->test->events[] = $event;

                return new Result(ResultStatus::success(), $event);
            }

            public function close(?int $timeout = null): Result
            {
                return new Result(ResultStatus::success());
            }
        };

        $client = ClientBuilder::create(['dsn' => 'http://cle@127.0.0.1/1', ...$options])
            ->setTransport($transport)
            ->getClient();

        SentrySdk::getCurrentHub()->bindClient($client);

        return $client->getOptions();
    }

    /**
     * Le jeu existe à la validation, puis disparaît de l'insert : l'erreur vient
     * de la base, avec le code, le chiffré et le hash dans ses bindings.
     */
    private function postKeyThatFailsInDatabase(): string
    {
        GamesKeys::creating(fn (GamesKeys $key) => $key->game_id = 999999);

        $this->actingAs(User::factory()->seller()->create())
            ->post('/seller/keys', [
                'game_id' => Games::factory()->create()->id,
                'code' => self::CODE,
                'launcher' => 'steam',
                'price' => 12.5,
            ])
            ->assertServerError();

        $this->assertNotEmpty($this->events);

        return implode("\n", array_map(
            fn (Event $event): string => (new PayloadSerializer($this->options))->serialize($event),
            $this->events,
        ));
    }

    public function test_without_the_scrubber_the_scenario_really_leaks(): void
    {
        $this->options = $this->bindSdk([]);

        $payload = $this->postKeyThatFailsInDatabase();

        $this->assertStringContainsString(self::CODE, $payload);
        $this->assertStringContainsString(GamesKeys::hashCode(self::CODE), $payload);
    }

    public function test_a_real_sql_failure_sends_neither_the_code_nor_its_hash(): void
    {
        $this->options = $this->bindSdk([
            'before_send' => config('sentry.before_send'),
            'max_request_body_size' => config('sentry.max_request_body_size'),
        ]);

        $payload = $this->postKeyThatFailsInDatabase();

        $this->assertStringNotContainsString(self::CODE, $payload);
        $this->assertStringNotContainsString(GamesKeys::hashCode(self::CODE), $payload);
        // Découpé : le contexte source de cette frame part aussi dans l'événement.
        $this->assertStringNotContainsString('eyJpdi'.'I6', $payload);
        $this->assertStringNotContainsString('"vars"', $payload);
    }

    public function test_the_sql_keeps_its_placeholders_for_the_diagnosis(): void
    {
        $this->options = $this->bindSdk(['before_send' => config('sentry.before_send')]);

        $payload = $this->postKeyThatFailsInDatabase();

        $this->assertStringContainsString('insert into', $payload);
        $this->assertStringContainsString('?', $payload);
    }

    public function test_a_duplicate_entry_message_loses_its_value(): void
    {
        $this->options = $this->bindSdk(['before_send' => config('sentry.before_send')]);
        $hash = GamesKeys::hashCode(self::CODE);
        $previous = new \PDOException("SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '{$hash}' for key 'game_key.game_key_code_hash_unique'");

        SentrySdk::getCurrentHub()->captureException(new QueryException('mysql', 'insert into game_key (code_hash) values (?)', [$hash], $previous));

        $this->assertStringNotContainsString($hash, (new PayloadSerializer($this->options))->serialize($this->events[0]));
    }
}
