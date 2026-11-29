<?php

namespace Tests\Feature;

use App\Models\Games;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Sentry\Event;
use Sentry\ExceptionDataBag;
use Sentry\Frame;
use Sentry\Stacktrace;
use Tests\TestCase;

class SensitiveDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_sentry_events_lose_the_key_code_the_frame_vars_and_the_sql_values(): void
    {
        $this->assertSame('never', config('sentry.max_request_body_size'));

        $frame = new Frame('store', 'KeyController.php', 10, null, null, ['attributes' => ['code' => 'SECRET']]);
        $event = Event::createEvent();
        $event->setRequest(['url' => '/seller/keys', 'headers' => ['x-xsrf-token' => ['jeton']], 'data' => ['code' => 'SECRET', 'price' => 5, 'nested' => ['code_hash' => 'x']]]);
        $event->setExtra(['input' => ['code' => 'SECRET'], 'route' => 'seller.keys.store']);
        $event->setExceptions([new ExceptionDataBag(
            new RuntimeException('panne (Connection: mysql, SQL: insert into game_key (code) values (SECRET))'),
            new Stacktrace([$frame]),
        )]);

        $scrubbed = config('sentry.before_send')($event, null);

        $this->assertSame(['url' => '/seller/keys', 'headers' => [], 'data' => ['price' => 5, 'nested' => []]], $scrubbed->getRequest());
        $this->assertSame(['input' => [], 'route' => 'seller.keys.store'], $scrubbed->getExtra());
        $this->assertSame([], $frame->getVars());
        $this->assertStringNotContainsString('SECRET', $scrubbed->getExceptions()[0]->getValue());
    }

    public function test_a_refused_code_is_not_flashed_in_the_session(): void
    {
        $this->actingAs(User::factory()->seller()->create())
            ->from('/seller/keys')
            ->post('/seller/keys', [
                'game_id' => Games::factory()->create()->id,
                'code' => 'SECRET-EN-CLAIR',
                'price' => -1,
            ])
            ->assertSessionHasErrors('price');

        $this->assertNull(session()->getOldInput('code'));
    }
}
