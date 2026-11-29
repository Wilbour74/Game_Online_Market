<?php

namespace Tests\Feature;

use App\Enums\SellerStatus;
use App\Enums\SellerType;
use App\Enums\UserRole;
use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\KeyReport;
use App\Models\SellerProfile;
use App\Models\User;
use App\Rules\Iban;
use App\Rules\Siren;
use Database\Factories\SellerProfileFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsSales;
use Tests\TestCase;

/**
 * Inscription vendeur vérifiée : parcours en 4 étapes, dossier côté admin,
 * pièce d'identité privée, affichage public, effacement, blocage des clés.
 */
class SellerOnboardingTest extends TestCase
{
    use BuildsSales, RefreshDatabase;

    private const IBAN = SellerProfileFactory::IBAN;

    private const SIREN = SellerProfileFactory::SIREN;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(SellerProfile::DISK);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function identity(array $overrides = []): array
    {
        return [
            'firstname' => 'Camille',
            'lastname' => 'Durand',
            'birth_date' => '1990-05-17',
            'address_line' => '12 rue des Lilas',
            'postal_code' => '75011',
            'city' => 'Paris',
            'phone' => '06 12 34 56 78',
            'pseudo' => 'CamKeys',
            'identity_document' => UploadedFile::fake()->create('identite.pdf', 200, 'application/pdf'),
            ...$overrides,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function professionalIdentity(array $overrides = []): array
    {
        return $this->identity([
            'pseudo' => null,
            'company_name' => 'NeoKeys',
            'siren' => '732 829 320',
            'contact_email' => 'contact@neokeys.test',
            ...$overrides,
        ]);
    }

    private function step(User $user, int $step, array $data): TestResponse
    {
        return $this->actingAs($user)->post("/profile/seller-request/etapes/{$step}", $data);
    }

    private function fillProfile(User $user, SellerType $type = SellerType::INDIVIDUAL): void
    {
        $this->step($user, 1, ['type' => $type->value])->assertSessionHasNoErrors();
        $this->step($user, 2, $type === SellerType::PROFESSIONAL ? $this->professionalIdentity() : $this->identity())
            ->assertSessionHasNoErrors();
        $this->step($user, 3, ['iban' => self::IBAN])->assertSessionHasNoErrors();
    }

    private function commit(User $user): TestResponse
    {
        return $this->actingAs($user)->post('/profile/seller-request', ['legal_keys' => '1', 'seller_terms' => '1']);
    }

    // ---------------------------------------------------------------- règles

    public function test_the_siren_and_iban_check_digits_are_verified(): void
    {
        $this->assertTrue(Siren::isValid(self::SIREN));
        $this->assertFalse(Siren::isValid('732829321'));
        $this->assertFalse(Siren::isValid('73282932A'));

        $this->assertTrue(Iban::isValid(self::IBAN));
        $this->assertTrue(Iban::isValid('DE89370400440532013000'));
        $this->assertFalse(Iban::isValid('FR1420041010050500013M02607'));
        $this->assertFalse(Iban::isValid('pas un iban'));
    }

    // ---------------------------------------------------------------- parcours

    public function test_the_wizard_is_for_buyers_and_each_step_is_saved_then_resumed(): void
    {
        $this->get('/profile/seller-request')->assertRedirect('/login');
        $this->actingAs(User::factory()->seller()->create())->get('/profile/seller-request')->assertForbidden();

        $user = User::factory()->create();
        $props = $this->props($this->actingAs($user)->get('/profile/seller-request')->assertOk());
        $this->assertSame(1, $props['step']);
        $this->assertNull($props['profile']['iban_masked']);

        // Une étape ne peut pas être sautée.
        $this->step($user, 3, ['iban' => self::IBAN])->assertRedirect('/profile/seller-request?etape=1')->assertSessionHas('error');

        $this->step($user, 1, ['type' => 'individual'])->assertRedirect('/profile/seller-request?etape=2');
        $this->step($user, 2, $this->identity())->assertRedirect('/profile/seller-request?etape=3');

        $resume = $this->props($this->actingAs($user)->get('/profile/seller-request?etape=4'));
        $this->assertSame(3, $resume['step']);
        $this->assertTrue($resume['profile']['has_document']);

        $this->step($user, 3, ['iban' => 'fr14 2004 1010 0505 0001 3m02 606'])->assertRedirect('/profile/seller-request?etape=4');

        $profile = $user->refresh()->sellerProfile;
        $this->assertSame('CamKeys', $profile->pseudo);
        $this->assertSame(self::IBAN, $profile->iban);
        $this->assertSame([4], $profile->missingSteps());
    }

    public function test_the_steps_are_validated(): void
    {
        $user = User::factory()->create();

        $this->step($user, 1, ['type' => 'admin'])->assertSessionHasErrors('type');
        $this->step($user, 1, ['type' => 'professional']);

        $this->step($user, 2, [])->assertSessionHasErrors(['firstname', 'birth_date', 'siren', 'identity_document']);
        $this->step($user, 2, $this->professionalIdentity([
            'birth_date' => now()->subYears(17)->toDateString(),
            'siren' => '732829321',
            'contact_email' => 'pas-un-mail',
            'company_name' => '',
        ]))->assertSessionHasErrors(['birth_date', 'siren', 'contact_email', 'company_name']);
        $this->step($user, 2, $this->professionalIdentity(['identity_document' => UploadedFile::fake()->create('lourd.pdf', 5121, 'application/pdf')]))
            ->assertSessionHasErrors('identity_document');
        $this->step($user, 2, $this->professionalIdentity(['identity_document' => UploadedFile::fake()->create('script.exe', 10, 'application/x-msdownload')]))
            ->assertSessionHasErrors('identity_document');

        $this->step($user, 2, $this->professionalIdentity())->assertSessionHasNoErrors();
        $this->assertSame(self::SIREN, $user->refresh()->sellerProfile->siren);

        $this->step($user, 3, ['iban' => 'FR1420041010050500013M02607'])->assertSessionHasErrors('iban');
        $this->step($user, 3, ['iban' => self::IBAN])->assertSessionHasNoErrors();
    }

    public function test_a_pseudo_is_unique_and_cannot_be_reserved_whatever_its_case(): void
    {
        SellerProfile::factory()->create(['pseudo' => 'CamKeys']);
        SellerProfile::factory()->professional()->create(['company_name' => 'OtherKeys']);
        $user = User::factory()->create();
        $this->step($user, 1, ['type' => 'individual']);

        $this->step($user, 2, $this->identity())->assertSessionHasErrors(['pseudo' => 'Ce nom est déjà pris.']);
        $this->step($user, 2, $this->identity(['pseudo' => 'camkeys']))->assertSessionHasErrors('pseudo');
        $this->step($user, 2, $this->identity(['pseudo' => 'otherkeys']))->assertSessionHasErrors('pseudo');
        foreach (['GGDeals', 'ADMIN', 'Support'] as $pseudo) {
            $this->step($user, 2, $this->identity(['pseudo' => $pseudo]))->assertSessionHasErrors('pseudo');
        }
        $this->assertNull($user->refresh()->sellerProfile->pseudo);

        $this->step($user, 2, $this->identity(['pseudo' => 'CamKeys2']))->assertSessionHasNoErrors();
    }

    public function test_the_identity_document_is_private_random_named_and_replaced(): void
    {
        $user = User::factory()->create();
        $this->step($user, 1, ['type' => 'individual']);
        $this->step($user, 2, $this->identity(['identity_document' => UploadedFile::fake()->create('mon-passeport.pdf', 10, 'application/pdf')]));

        $first = $user->refresh()->sellerProfile->identity_document_path;
        Storage::disk(SellerProfile::DISK)->assertExists($first);
        $this->assertStringNotContainsString('passeport', $first);
        $this->assertFalse(Storage::disk('public')->exists($first));
        $this->assertNull(config('filesystems.disks.seller_documents.url'));

        $this->step($user, 2, $this->identity(['identity_document' => null]))->assertSessionHasNoErrors();
        $this->assertSame($first, $user->refresh()->sellerProfile->identity_document_path);

        $this->step($user, 2, $this->identity())->assertSessionHasNoErrors();
        $second = $user->refresh()->sellerProfile->identity_document_path;
        $this->assertNotSame($first, $second);
        Storage::disk(SellerProfile::DISK)->assertMissing($first);
    }

    public function test_the_iban_is_encrypted_and_only_shown_masked(): void
    {
        $user = User::factory()->create();
        $this->fillProfile($user);

        $profile = $user->refresh()->sellerProfile;
        $stored = DB::table('seller_profiles')->where('id', $profile->id)->value('iban');
        $this->assertStringNotContainsString('2004', $stored);
        $this->assertSame('FR14 •••• •••• 2606', $profile->maskedIban());

        $response = $this->actingAs($user)->get('/profile/seller-request?etape=3')->assertOk();
        $this->assertSame('FR14 •••• •••• 2606', $this->props($response)['profile']['iban_masked']);
        $this->assertStringNotContainsString('20041010050500013', str_replace(' ', '', $response->getContent()));
    }

    public function test_the_request_needs_a_complete_draft_and_both_commitments_then_goes_pending(): void
    {
        $user = User::factory()->create();
        $this->step($user, 1, ['type' => 'individual']);
        $this->commit($user)->assertRedirect('/profile/seller-request?etape=2')->assertSessionHas('error');

        $this->fillProfile($user);
        $this->actingAs($user)->post('/profile/seller-request', ['legal_keys' => '1'])
            ->assertSessionHasErrors(['seller_terms' => 'Tu dois accepter les conditions vendeur.']);
        $this->assertNull($user->refresh()->seller_status);

        $this->commit($user)->assertRedirect('/profile')->assertSessionHas('success');

        $user->refresh();
        $this->assertSame(SellerStatus::PENDING, $user->seller_status);
        $this->assertSame(UserRole::USER, $user->role);

        $this->commit($user)->assertSessionHas('error');
        $this->step($user, 1, ['type' => 'professional'])->assertSessionHas('error');
        $this->assertSame(SellerType::INDIVIDUAL, $user->refresh()->sellerProfile->type);
    }

    // ---------------------------------------------------------------- admin

    public function test_the_admin_sees_the_full_dossier_only_for_a_pending_complete_request(): void
    {
        $admin = User::factory()->admin()->create();
        $applicant = User::factory()->create();
        $this->fillProfile($applicant, SellerType::PROFESSIONAL);
        $this->commit($applicant);
        $approved = User::factory()->professionalSeller()->create();
        $legacy = User::factory()->create(['seller_status' => SellerStatus::PENDING]);

        $response = $this->actingAs($admin)->get('/admin/users')->assertOk();
        $users = collect($this->props($response)['users']['data']);
        $row = $users->firstWhere('id', $applicant->id);

        $this->assertSame('professional', $row['seller_profile']['type']);
        $this->assertSame('Camille', $row['seller_profile']['firstname']);
        $this->assertSame(self::SIREN, $row['seller_profile']['siren']);
        $this->assertSame('FR14 •••• •••• 2606', $row['seller_profile']['iban_masked']);
        $this->assertSame(url("/admin/users/{$applicant->id}/identity-document"), $row['seller_profile']['document_url']);
        $this->assertStringNotContainsString('20041010050500013', str_replace(' ', '', $response->getContent()));
        $this->assertStringNotContainsString(basename($applicant->sellerProfile->identity_document_path), $response->getContent());

        $this->assertNull($users->firstWhere('id', $approved->id)['seller_profile']);
        $this->assertNull($users->firstWhere('id', $legacy->id)['seller_profile']);
        $this->actingAs($admin)->patch("/admin/users/{$legacy->id}/seller-request", ['decision' => 'approved'])->assertSessionHas('error');
        $this->assertSame(UserRole::USER, $legacy->refresh()->role);
    }

    public function test_approving_gives_the_role(): void
    {
        $applicant = User::factory()->pendingSeller()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->patch("/admin/users/{$applicant->id}/seller-request", ['decision' => 'approved'])
            ->assertSessionHas('success');

        $this->assertSame(UserRole::SELLER, $applicant->refresh()->role);
        $this->actingAs($applicant)->get('/seller/keys')->assertOk();
    }

    public function test_a_refusal_needs_a_reason_the_applicant_sees_and_can_send_again(): void
    {
        $admin = User::factory()->admin()->create();
        $applicant = User::factory()->pendingSeller()->create();

        $this->actingAs($admin)->patch("/admin/users/{$applicant->id}/seller-request", ['decision' => 'rejected'])
            ->assertSessionHasErrors('reason');
        $this->assertSame(SellerStatus::PENDING, $applicant->refresh()->seller_status);

        $this->actingAs($admin)->patch("/admin/users/{$applicant->id}/seller-request", [
            'decision' => 'rejected',
            'reason' => 'La pièce d\'identité est illisible.',
        ])->assertSessionHas('success');

        $applicant->refresh();
        $this->assertSame(SellerStatus::REJECTED, $applicant->seller_status);
        $this->assertSame(UserRole::USER, $applicant->role);
        $wizard = $this->props($this->actingAs($applicant)->get('/profile/seller-request'));
        $this->assertSame('La pièce d\'identité est illisible.', $wizard['rejection_reason']);
        $this->assertNull($applicant->sellerProfile->commitments_accepted_at);

        $this->commit($applicant)->assertRedirect('/profile');
        $applicant->refresh();
        $this->assertSame(SellerStatus::PENDING, $applicant->seller_status);
        $this->assertNull($applicant->sellerProfile->rejection_reason);
    }

    public function test_only_an_admin_can_open_the_identity_document(): void
    {
        $applicant = User::factory()->create();
        $this->fillProfile($applicant);
        $applicant->refresh();
        $url = "/admin/users/{$applicant->id}/identity-document";
        $content = Storage::disk(SellerProfile::DISK)->get($applicant->sellerProfile->identity_document_path);

        $response = $this->actingAs(User::factory()->admin()->create())->get($url)->assertOk();
        $this->assertSame($content, $response->streamedContent());
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
        $this->actingAs(User::factory()->seller()->create())->get($url)->assertForbidden();
        $this->actingAs($applicant)->get($url)->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->get($url)->assertRedirect('/login');

        $nobody = User::factory()->create();
        $this->actingAs(User::factory()->admin()->create())->get("/admin/users/{$nobody->id}/identity-document")->assertNotFound();
    }

    // ---------------------------------------------------------------- vendeurs existants

    public function test_a_seller_without_a_complete_profile_must_complete_it_before_adding_a_key(): void
    {
        $legacy = User::factory()->sellerWithoutProfile()->create();
        $payload = ['game_id' => Games::factory()->create()->id, 'code' => 'AAAA-BBBB-CCCC', 'launcher' => 'gog', 'price' => 19.99];

        $auth = $this->props($this->actingAs($legacy)->get('/seller/keys'))['auth']['user'];
        $this->assertTrue($auth['needs_seller_profile']);

        $this->actingAs($legacy)->post('/seller/keys', $payload)
            ->assertRedirect('/profile/seller-request')
            ->assertSessionHas('error');
        $this->assertSame(0, GamesKeys::query()->count());

        $this->fillProfile($legacy);
        $this->commit($legacy)->assertRedirect('/seller/keys')->assertSessionHas('success');

        $legacy->refresh();
        $this->assertSame(UserRole::SELLER, $legacy->role);
        $this->assertSame(SellerStatus::APPROVED, $legacy->seller_status);
        $this->actingAs($legacy)->post('/seller/keys', $payload)->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(1, $legacy->gameKeys()->count());
    }

    // ---------------------------------------------------------------- affichage public

    private function offerFor(User $seller, Games $game): GamesKeys
    {
        return GamesKeys::factory()->forSeller($seller)->create(['game_id' => $game->id]);
    }

    public function test_an_individual_offer_shows_the_pseudo_and_never_the_identity(): void
    {
        $game = Games::factory()->create();
        $seller = User::factory()->seller()->create(['name' => 'Camille Durand', 'firstname' => 'Camille', 'lastname' => 'Durand']);
        $seller->sellerProfile->update([
            'pseudo' => 'CamKeys',
            'firstname' => 'Camille',
            'lastname' => 'Durand',
            'birth_date' => '1990-05-17',
            'address_line' => '12 rue des Lilas',
            'phone' => '0612345678',
        ]);
        $offer = $this->offerFor($seller, $game);

        $response = $this->get("/games/{$game->id}")->assertOk();
        $props = $this->props($response);

        $this->assertSame('CamKeys', $props['offers'][0]['seller']);
        $this->assertNull($props['offers'][0]['seller_ref']);
        $this->assertSame([], $props['professional_sellers']);

        $html = $response->getContent();
        foreach (['Camille', 'Durand', '1990-05-17', 'rue des Lilas', '0612345678', '20041010050500013', self::SIREN, $seller->email] as $private) {
            $this->assertStringNotContainsString($private, $html, $private);
        }

        $cart = $this->postJson('/cart/items', ['offer_id' => $offer->id])->assertOk();
        $this->assertSame('CamKeys', $cart->json('items.0.seller'));
        $this->assertStringNotContainsString('Durand', $cart->getContent());

        $this->assertSame('CamKeys', $seller->sellerPublicName());
        $this->assertSame('Vendeur', User::factory()->sellerWithoutProfile()->create(['name' => 'Omar Ancien'])->sellerPublicName());
    }

    public function test_a_professional_offer_shows_the_who_sells_card_without_private_data(): void
    {
        $game = Games::factory()->create();
        $seller = User::factory()->professionalSeller()->create(['name' => 'Sonia Marchand', 'firstname' => 'Sonia', 'lastname' => 'Marchand']);
        $seller->sellerProfile->update([
            'firstname' => 'Sonia',
            'lastname' => 'Marchand',
            'birth_date' => '1987-09-02',
            'company_name' => 'NeoKeys',
            'contact_email' => 'contact@neokeys.test',
            'address_line' => '25 quai de la Fosse',
            'postal_code' => '44000',
            'city' => 'Nantes',
            'phone' => '0240112233',
        ]);
        $this->offerFor($seller, $game);
        $this->offerFor($seller, $game);

        $response = $this->get("/games/{$game->id}")->assertOk();
        $props = $this->props($response);

        $pro = collect($props['offers'])->where('seller', 'NeoKeys');
        $this->assertCount(2, $pro);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{12}$/', $pro->first()['seller_ref']);
        $this->assertCount(1, $props['professional_sellers']);
        $this->assertSame('25 quai de la Fosse, 44000 Nantes', $props['professional_sellers'][0]['address']);
        $this->assertSame(self::SIREN, $props['professional_sellers'][0]['siren']);

        $html = $response->getContent();
        foreach (['Sonia', 'Marchand', '1987-09-02', '0240112233', '20041010050500013', $seller->email] as $private) {
            $this->assertStringNotContainsString($private, $html, $private);
        }

        // Un brouillon (engagements non acceptés) n'a ni carte ni ancre.
        $seller->sellerProfile->update(['commitments_accepted_at' => null]);
        $props = $this->props($this->get("/games/{$game->id}")->assertOk());
        $this->assertSame([], $props['professional_sellers']);
        $this->assertNull($props['offers'][0]['seller_ref']);
    }

    public function test_the_order_and_the_report_show_the_pseudo_not_the_account_name(): void
    {
        $seller = User::factory()->seller()->create(['name' => 'Camille Durand', 'firstname' => 'Camille', 'lastname' => 'Durand']);
        $seller->sellerProfile->update(['pseudo' => 'CamKeys']);
        $buyer = User::factory()->create();
        $key = GamesKeys::factory()->sold()->forSeller($seller)->create();
        $order = $this->paidOrder([[$key, 10.0]], now()->subDays(10), $buyer);
        $report = KeyReport::factory()->create([
            'order_id' => $order->id, 'game_key_id' => $key->id, 'buyer_id' => $buyer->id, 'seller_id' => $seller->id,
        ]);

        $pages = [
            $this->actingAs($buyer)->get("/profile/orders/{$order->id}")->assertOk(),
            $this->actingAs($buyer)->get("/profile/reports/{$report->id}")->assertOk(),
            $this->actingAs($buyer)->get('/profile/reports')->assertOk(),
        ];

        $this->assertSame('CamKeys', $this->props($pages[0])['order']['lines'][0]['seller_name']);
        $this->assertSame('CamKeys', $this->props($pages[1])['report']['seller_name']);
        foreach ($pages as $page) {
            $this->assertStringNotContainsString('Durand', $page->getContent());
        }
    }

    // ---------------------------------------------------------------- données personnelles

    public function test_the_personal_fields_never_leave_the_model_or_the_flashed_session(): void
    {
        $profile = SellerProfile::factory()->professional()->create();
        foreach (['firstname', 'lastname', 'birth_date', 'address_line', 'phone', 'siren', 'iban', 'identity_document_path'] as $field) {
            $this->assertArrayNotHasKey($field, $profile->toArray(), $field);
        }
        $this->assertStringNotContainsString(self::IBAN, json_encode($profile->toArray()));

        $user = User::factory()->create();
        $this->step($user, 1, ['type' => 'individual']);
        $this->from('/profile/seller-request?etape=2')
            ->step($user, 2, $this->identity(['phone' => 'abc']))
            ->assertSessionHasErrors('phone');
        $old = session()->get('_old_input', []);
        foreach (['phone', 'birth_date', 'address_line', 'pseudo', 'firstname'] as $field) {
            $this->assertArrayNotHasKey($field, $old, $field);
        }
    }

    public function test_closing_an_account_erases_the_profile_and_the_document_unless_it_is_a_complete_pro(): void
    {
        // Particulier avec ventes : tout est effacé.
        $individual = User::factory()->seller()->create();
        $path = 'identity/individual.pdf';
        Storage::disk(SellerProfile::DISK)->put($path, 'pdf');
        $individual->sellerProfile->update(['identity_document_path' => $path]);
        $this->paidOrder([[GamesKeys::factory()->sold()->forSeller($individual)->create(), 25]]);

        $this->actingAs($individual)->delete('/profile', ['password' => 'password'])->assertSessionHasNoErrors();
        $this->assertNotNull(User::query()->findOrFail($individual->id)->anonymized_at);
        $this->assertDatabaseMissing('seller_profiles', ['user_id' => $individual->id]);
        Storage::disk(SellerProfile::DISK)->assertMissing($path);

        // Pro sans aucune vente ni achat (DSA art. 30 §5) : compte anonymisé, dossier gardé 6 mois.
        $newPro = User::factory()->professionalSeller()->create();
        $path = 'identity/pro-sans-vente.pdf';
        Storage::disk(SellerProfile::DISK)->put($path, 'pdf');
        $newPro->sellerProfile->update(['identity_document_path' => $path]);

        $this->actingAs($newPro)->delete('/profile', ['password' => 'password'])->assertSessionHasNoErrors();
        $this->assertNotNull(User::query()->findOrFail($newPro->id)->anonymized_at);
        $kept = SellerProfile::query()->where('user_id', $newPro->id)->sole();
        $this->assertTrue($kept->retained_until->isSameDay(now()->addMonths(6)));
        Storage::disk(SellerProfile::DISK)->assertExists($path);

        // Pro au dossier incomplet, sans historique : rien à garder, compte supprimé.
        $draft = User::factory()->professionalSeller()->create();
        $draft->sellerProfile->update(['siren' => null]);
        $this->actingAs($draft)->delete('/profile', ['password' => 'password'])->assertSessionHasNoErrors();
        $this->assertModelMissing($draft);
        $this->assertDatabaseMissing('seller_profiles', ['user_id' => $draft->id]);
    }

    public function test_a_professional_with_sales_keeps_only_the_legal_data_for_six_months_then_everything_goes(): void
    {
        $seller = User::factory()->professionalSeller()->create();
        $path = 'identity/pro.pdf';
        Storage::disk(SellerProfile::DISK)->put($path, 'pdf');
        $seller->sellerProfile->update(['identity_document_path' => $path, 'birth_date' => '1987-09-02', 'rejection_reason' => 'x']);
        $this->paidOrder([[GamesKeys::factory()->sold()->forSeller($seller)->create(), 25]]);

        $this->actingAs($seller)->delete('/profile', ['password' => 'password'])->assertSessionHasNoErrors();

        $kept = SellerProfile::query()->where('user_id', $seller->id)->sole();
        $this->assertNotNull($kept->company_name);
        $this->assertSame(self::SIREN, $kept->siren);
        $this->assertNotNull($kept->address_line);
        $this->assertSame(self::IBAN, $kept->iban);
        Storage::disk(SellerProfile::DISK)->assertExists($path);
        $this->assertTrue($kept->retained_until->isSameDay(now()->addMonths(6)));
        $this->assertNull($kept->birth_date);
        $this->assertNull($kept->pseudo);

        $row = collect($this->props($this->actingAs(User::factory()->admin()->create())->get('/admin/users'))['users']['data'])->firstWhere('id', $seller->id);
        $this->assertNull($row['seller_profile']);

        $this->artisan('seller-profiles:purge')->expectsOutput('0 profil(s) vendeur effacé(s).')->assertSuccessful();
        $this->assertDatabaseCount('seller_profiles', 1);

        $this->travelTo(now()->addMonths(6)->addDay());
        $this->artisan('seller-profiles:purge')->expectsOutput('1 profil(s) vendeur effacé(s).')->assertSuccessful();

        $this->assertDatabaseCount('seller_profiles', 0);
        Storage::disk(SellerProfile::DISK)->assertMissing($path);
    }
}
