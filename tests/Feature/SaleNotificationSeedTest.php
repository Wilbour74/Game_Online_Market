<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\SaleNotification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakesSeedApis;
use Tests\TestCase;

class SaleNotificationSeedTest extends TestCase
{
    use FakesSeedApis, RefreshDatabase;

    public function test_the_seed_gives_vendeur_read_and_unread_sales_without_sending_anything(): void
    {
        Notification::fake();
        Queue::fake();
        Mail::fake();
        $this->fakeSeedApis();

        $this->seed(DatabaseSeeder::class);

        $seller = User::query()->where('email', 'vendeur@ggdeals.test')->sole();

        $this->assertSame(6, $seller->notifications()->count());
        $this->assertSame(3, $seller->unreadNotifications()->count());
        $this->assertSame(3, $seller->readNotifications()->count());
        $this->assertSame(6, $seller->notifications->pluck('order_id')->unique()->count());
        $this->assertSame([SaleNotification::class], $seller->notifications->pluck('type')->unique()->values()->all());
        $this->assertSame(6, DB::table('notifications')->count());

        $keys = $seller->notifications->first()->data;
        $this->assertSame(['order_id', 'count', 'earnings', 'lines'], array_keys($keys));
        $this->assertNotEmpty($keys['lines']);

        Notification::assertNothingSent();
        Queue::assertNothingPushed();
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }
}
