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
use PHPUnit\Framework\Attributes\DataProvider;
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

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function sirens(): array
    {
        return [
            'valide' => [self::SIREN, true],
            'autre valide' => ['356000000', true],
            'clé de Luhn fausse' => ['732829321', false],
            'trop court' => ['73282932', false],
            'trop long' => ['7328293200', false],
            'lettres' => ['73282932A', false],
            'vide' => ['', false],
        ];
    }

    #[DataProvider('sirens')]
    public function test_the_siren_needs_nine_digits_and_a_valid_luhn_key(string $siren, bool $valid): void
    {
        $this->assertSame($valid, Siren::isValid($siren));
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function ibans(): array
    {
        return [
            'français' => [self::IBAN, true],
            'français 2' => ['FR7630006000011234567890189', true],
            'allemand' => ['DE89370400440532013000', true],
            'britannique' => ['GB82WEST12345698765432', true],
            'clé fausse' => ['FR1420041010050500013M02607', false],
            'longueur française fausse' => ['FR14200410100505000', false],
            'pays absent' => ['1420041010050500013M02606', false],
            'texte' => ['pas un iban', false],
            'vide' => ['', false],
        ];
    }

    #[DataProvider('ibans')]
    public function test_the_iban_format_and_check_digits_are_verified(string $iban, bool $valid): void
    {
        $this->assertSame($valid, Iban::isValid($iban));
    }

    // ---------------------------------------------------------------- parcours

    public function test_the_wizard_starts_at_the_first_step_for_a_buyer(): void
    {
        $response = $this->actingAs(User::factory()->create())->get('/profile/seller-request')->assertOk();

        $this->assertSame('Profile/SellerRequest', $this->pageName($response));
        $props = $this->props($response);
        $this->assertSame(1, $props['step']);
        $this->assertSame(1, $props['furthest']);
        $this->assertNull($props['profile']['iban_masked']);
    }

    public function test_a_guest_must_sign_in_and_a_complete_seller_has_nothing_to_complete(): void
    {
        $this->get('/profile/seller-request')->assertRedirect('/login');
        $this->actingAs(User::factory()->seller()->create())->get('/profile/seller-request')->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->get('/profile/seller-request')->assertForbidden();
    }

    public function test_each_step_is_saved_and_leads_to_the_next(): void
    {
        $user = User::factory()->create();

        $this->step($user, 1, ['type' => 'individual'])->assertRedirect('/profile/seller-request?etape=2');
        $this->step($user, 2, $this->identity())->assertRedirect('/profile/seller-request?etape=3');
        $this->step($user, 3, ['iban' => 'fr14 2004 1010 0505 0001 3m02 606'])->assertRedirect('/profile/seller-request?etape=4');

        $profile = $user->refresh()->sellerProfile;
        $this->assertSame(SellerType::INDIVIDUAL, $profile->type);
        $this->assertSame('Camille', $profile->firstname);
        $this->assertSame('CamKeys', $profile->pseudo);
        $this->assertSame(self::IBAN, $profile->iban);
        $this->assertSame([4], $profile->missingSteps());
        $this->assertNull($user->seller_status);
    }

    public function test_the_draft_is_resumed_where_the_buyer_stopped_and_going_back_is_possible(): void
    {
        $user = User::factory()->create();
        $this->step($user, 1, ['type' => 'professional']);
        $this->step($user, 2, $this->professionalIdentity());

        $resume = $this->props($this->actingAs($user)->get('/profile/seller-request'));
        $this->assertSame(3, $resume['step']);
        $this->assertSame('NeoKeys', $resume['profile']['company_name']);
        $this->assertTrue($resume['profile']['has_document']);

        $back = $this->props($this->actingAs($user)->get('/profile/seller-request?etape=1'));
        $this->assertSame(1, $back['step']);
        $this->assertSame('professional', $back['profile']['type']);
        $this->assertSame(3, $back['furthest']);

        // Une étape que le brouillon n'a pas atteinte se ramène à la dernière permise.
        $this->assertSame(3, $this->props($this->actingAs($user)->get('/profile/seller-request?etape=4'))['step']);
    }

    public function test_a_step_cannot_be_saved_before_the_previous_ones(): void
    {
        $user = User::factory()->create();

        $this->step($user, 3, ['iban' => self::IBAN])
            ->assertRedirect('/profile/seller-request?etape=1')
            ->assertSessionHas('error');

        $this->assertNull($user->refresh()->sellerProfile?->iban);
    }

    public function test_the_type_is_required_and_must_be_known(): void
    {
        $user = User::factory()->create();

        $this->step($user, 1, [])->assertSessionHasErrors(['type' => 'Choisis un type de compte.']);
        $this->step($user, 1, ['type' => 'admin'])->assertSessionHasErrors('type');
    }

    public function test_the_identity_is_validated(): void
    {
        $user = User::factory()->create();
        $this->step($user, 1, ['type' => 'individual']);

        $this->step($user, 2, [])->assertSessionHasErrors([
            'firstname', 'lastname', 'birth_date', 'address_line', 'postal_code', 'city', 'phone', 'pseudo', 'identity_document',
        ]);

        $this->step($user, 2, $this->identity([
            'birth_date' => now()->subYears(17)->toDateString(),
            'postal_code' => '7501',
            'phone' => 'abc',
            'pseudo' => 'a b',
        ]))->assertSessionHasErrors(['birth_date', 'postal_code', 'phone', 'pseudo'])
            ->assertSessionDoesntHaveErrors(['firstname', 'identity_document']);
    }

    public function test_a_professional_needs_a_company_a_valid_siren_and_a_contact(): void
    {
        $user = User::factory()->create();
        $this->step($user, 1, ['type' => 'professional']);

        $this->step($user, 2, $this->professionalIdentity(['company_name' => '', 'siren' => '', 'contact_email' => '']))
            ->assertSessionHasErrors(['company_name', 'siren', 'contact_email']);

        $this->step($user, 2, $this->professionalIdentity(['siren' => '732829321', 'contact_email' => 'pas-un-mail']))
            ->assertSessionHasErrors(['siren' => 'Le SIREN doit contenir 9 chiffres et être valide.', 'contact_email']);

        $this->step($user, 2, $this->professionalIdentity(['siren' => '12345']))->assertSessionHasErrors('siren');

        $this->step($user, 2, $this->professionalIdentity())->assertSessionHasNoErrors();
        $this->assertSame(self::SIREN, $user->refresh()->sellerProfile->siren);
    }

    public function test_a_pseudo_is_unique_between_sellers(): void
    {
        SellerProfile::factory()->create(['pseudo' => 'CamKeys']);
        $user = User::factory()->create();
        $this->step($user, 1, ['type' => 'individual']);

        $this->step($user, 2, $this->identity())->assertSessionHasErrors(['pseudo' => 'Ce nom est déjà pris.']);
    }

    public function test_a_pseudo_taken_with_another_case_gives_the_same_message(): void
    {
        SellerProfile::factory()->create(['pseudo' => 'CamKeys']);
        $user = User::factory()->create();
        $this->step($user, 1, ['type' => 'individual']);

        $this->step($user, 2, $this->identity(['pseudo' => 'camkeys']))->assertSessionHasErrors(['pseudo' => 'Ce nom est déjà pris.']);
    }

    public function test_an_identity_document_rejected_by_php_for_its_size_says_so(): void
    {
        $user = User::factory()->create();
        $this->step($user, 1, ['type' => 'individual']);
        $tooBig = new UploadedFile('', 'id.pdf', 'application/pdf', UPLOAD_ERR_INI_SIZE, true);

        $this->step($user, 2, $this->identity(['identity_document' => $tooBig]))
            ->assertSessionHasErrors(['identity_document' => 'La pièce d\'identité ne doit pas dépasser 5 Mo.']);

        $this->step($user, 2, $this->identity(['identity_document' => null]))
            ->assertSessionHasErrors(['identity_document' => 'Ajoute ta pièce d\'identité.']);
    }

    public function test_a_pseudo_cannot_be_reserved_whatever_its_case(): void
    {
        $user = User::factory()->create();
        $this->step($user, 1, ['type' => 'individual']);

        foreach (['ggdeals', 'GGDeals', 'ADMIN', 'Support', 'Moderateur'] as $pseudo) {
            $this->step($user, 2, $this->identity(['pseudo' => $pseudo]))->assertSessionHasErrors('pseudo');
        }
        $this->assertNull($user->refresh()->sellerProfile->pseudo);
    }

    public function test_a_pseudo_cannot_be_the_company_name_of_another_seller_whatever_its_case(): void
    {
        SellerProfile::factory()->professional()->create(['company_name' => 'NeoKeys']);
        $user = User::factory()->create();
        $this->step($user, 1, ['type' => 'individual']);

        $this->step($user, 2, $this->identity(['pseudo' => 'neokeys']))->assertSessionHasErrors('pseudo');
        $this->step($user, 2, $this->identity(['pseudo' => 'NeoKeys2']))->assertSessionHasNoErrors();
    }

    public function test_the_identity_document_is_a_small_pdf_or_image(): void
    {
        $user = User::factory()->create();
        $this->step($user, 1, ['type' => 'individual']);

        $this->step($user, 2, $this->identity(['identity_document' => UploadedFile::fake()->create('lourd.pdf', 5121, 'application/pdf')]))
            ->assertSessionHasErrors(['identity_document' => 'La pièce d\'identité ne doit pas dépasser 5 Mo.']);

        $this->step($user, 2, $this->identity(['identity_document' => UploadedFile::fake()->create('script.exe', 10, 'application/x-msdownload')]))
            ->assertSessionHasErrors('identity_document');

        $this->step($user, 2, $this->identity(['identity_document' => UploadedFile::fake()->create('notes.txt', 10, 'text/plain')]))
            ->assertSessionHasErrors('identity_document');

        $this->assertNull($user->refresh()->sellerProfile->identity_document_path);

        foreach (['limite.pdf' => 'application/pdf', 'photo.jpg' => 'image/jpeg', 'scan.png' => 'image/png'] as $name => $mime) {
            $this->step($user, 2, $this->identity(['identity_document' => UploadedFile::fake()->create($name, 5120, $mime)]))
                ->assertSessionHasNoErrors();
        }
    }

    public function test_the_identity_document_lands_on_the_private_disk_under_a_random_name(): void
    {
        $user = User::factory()->create();
        $this->step($user, 1, ['type' => 'individual']);
        $this->step($user, 2, $this->identity(['identity_document' => UploadedFile::fake()->create('mon-passeport.pdf', 10, 'application/pdf')]));

        $path = $user->refresh()->sellerProfile->identity_document_path;

        Storage::disk(SellerProfile::DISK)->assertExists($path);
        $this->assertStringNotContainsString('passeport', $path);
        $this->assertFalse(Storage::disk('public')->exists($path));
        $this->assertFalse(file_exists(public_path($path)));
        $this->assertNull(config('filesystems.disks.seller_documents.url'));
        $this->assertStringNotContainsString('/public', str_replace('\\', '/', config('filesystems.disks.seller_documents.root')));
    }

    public function test_replacing_the_document_deletes_the_old_one_and_keeping_it_needs_no_new_file(): void
    {
        $user = User::factory()->create();
        $this->step($user, 1, ['type' => 'individual']);
        $this->step($user, 2, $this->identity());
        $first = $user->refresh()->sellerProfile->identity_document_path;

        $this->step($user, 2, $this->identity(['identity_document' => null]))->assertSessionHasNoErrors();
        $this->assertSame($first, $user->refresh()->sellerProfile->identity_document_path);

        $this->step($user, 2, $this->identity())->assertSessionHasNoErrors();
        $second = $user->refresh()->sellerProfile->identity_document_path;

        $this->assertNotSame($first, $second);
        Storage::disk(SellerProfile::DISK)->assertMissing($first);
        Storage::disk(SellerProfile::DISK)->assertExists($second);
    }

    public function test_the_iban_is_checked_encrypted_and_only_shown_masked(): void
    {
        $user = User::factory()->create();
        $this->step($user, 1, ['type' => 'individual']);
        $this->step($user, 2, $this->identity());

        $this->step($user, 3, ['iban' => ''])->assertSessionHasErrors('iban');
        $this->step($user, 3, ['iban' => 'FR1420041010050500013M02607'])->assertSessionHasErrors('iban');
        $this->step($user, 3, ['iban' => 'ceci n\'est pas un iban'])->assertSessionHasErrors('iban');

        $this->step($user, 3, ['iban' => 'FR14 2004 1010 0505 0001 3M02 606'])->assertSessionHasNoErrors();

        $profile = $user->refresh()->sellerProfile;
        $stored = DB::table('seller_profiles')->where('id', $profile->id)->value('iban');
        $this->assertStringNotContainsString('2004', $stored);
        $this->assertStringNotContainsString('FR14', $stored);
        $this->assertSame(self::IBAN, $profile->iban);
        $this->assertSame('FR14 •••• •••• 2606', $profile->maskedIban());

        $response = $this->actingAs($user)->get('/profile/seller-request?etape=3')->assertOk();
        $this->assertSame('FR14 •••• •••• 2606', $this->props($response)['profile']['iban_masked']);
        $this->assertStringNotContainsString('20041010050500013', str_replace(' ', '', $response->getContent()));
    }

    public function test_both_commitments_are_required_to_send_the_request(): void
    {
        $user = User::factory()->create();
        $this->fillProfile($user);

        $this->actingAs($user)->post('/profile/seller-request', [])
            ->assertSessionHasErrors(['legal_keys', 'seller_terms']);
        $this->actingAs($user)->post('/profile/seller-request', ['legal_keys' => '1'])
            ->assertSessionHasErrors(['seller_terms' => 'Tu dois accepter les conditions vendeur.']);

        $this->assertNull($user->refresh()->seller_status);
        $this->assertNull($user->sellerProfile->commitments_accepted_at);
    }

    public function test_an_incomplete_draft_cannot_be_sent(): void
    {
        $user = User::factory()->create();
        $this->step($user, 1, ['type' => 'individual']);

        $this->commit($user)->assertRedirect('/profile/seller-request?etape=2')->assertSessionHas('error');
        $this->assertNull($user->refresh()->seller_status);
    }

    public function test_a_complete_request_goes_pending_without_changing_the_role(): void
    {
        $user = User::factory()->create();
        $this->fillProfile($user);

        $this->commit($user)->assertRedirect('/profile')->assertSessionHas('success');

        $user->refresh();
        $this->assertSame(SellerStatus::PENDING, $user->seller_status);
        $this->assertNotNull($user->seller_requested_at);
        $this->assertSame(UserRole::USER, $user->role);
        $this->assertTrue($user->hasCompleteSellerProfile());

        $this->commit($user)->assertSessionHas('error');
        $this->step($user, 1, ['type' => 'professional'])->assertSessionHas('error');
        $this->assertSame(SellerType::INDIVIDUAL, $user->refresh()->sellerProfile->type);

        $page = $this->props($this->actingAs($user)->get('/profile/seller-request'));
        $this->assertSame('pending', $page['status']);
    }

    // ---------------------------------------------------------------- admin

    public function test_the_admin_sees_the_full_dossier_with_a_masked_iban_and_a_protected_document_link(): void
    {
        $admin = User::factory()->admin()->create();
        $applicant = User::factory()->create();
        $this->fillProfile($applicant, SellerType::PROFESSIONAL);
        $this->commit($applicant);

        $response = $this->actingAs($admin)->get('/admin/users')->assertOk();
        $row = collect($this->props($response)['users']['data'])->firstWhere('id', $applicant->id);

        $this->assertSame('pending', $row['seller_status']);
        $this->assertSame([
            'type' => 'professional',
            'type_label' => 'Vendeur pro',
            'firstname' => 'Camille',
            'lastname' => 'Durand',
            'birth_date' => '1990-05-17',
            'address' => '12 rue des Lilas, 75011 Paris',
            'phone' => '06 12 34 56 78',
            'pseudo' => null,
            'company_name' => 'NeoKeys',
            'siren' => self::SIREN,
            'contact_email' => 'contact@neokeys.test',
            'iban_masked' => 'FR14 •••• •••• 2606',
            'document_url' => url("/admin/users/{$applicant->id}/identity-document"),
            'rejection_reason' => null,
        ], $row['seller_profile']);
        $this->assertStringNotContainsString('20041010050500013', str_replace(' ', '', $response->getContent()));
        $this->assertStringNotContainsString(basename($applicant->sellerProfile->identity_document_path), $response->getContent());
    }

    public function test_the_full_dossier_is_only_sent_for_a_pending_request(): void
    {
        $admin = User::factory()->admin()->create();
        $approved = User::factory()->professionalSeller()->create();
        $rejected = User::factory()->pendingSeller()->create(['seller_status' => SellerStatus::REJECTED]);

        $users = collect($this->props($this->actingAs($admin)->get('/admin/users'))['users']['data']);

        $this->assertNull($users->firstWhere('id', $approved->id)['seller_profile']);
        $this->assertNull($users->firstWhere('id', $rejected->id)['seller_profile']);
    }

    public function test_an_incomplete_dossier_is_not_shown_and_cannot_be_approved(): void
    {
        $admin = User::factory()->admin()->create();
        $legacy = User::factory()->create(['seller_status' => SellerStatus::PENDING]);

        $row = collect($this->props($this->actingAs($admin)->get('/admin/users'))['users']['data'])->firstWhere('id', $legacy->id);
        $this->assertNull($row['seller_profile']);

        $this->actingAs($admin)->patch("/admin/users/{$legacy->id}/seller-request", ['decision' => 'approved'])
            ->assertSessionHas('error');
        $this->assertSame(UserRole::USER, $legacy->refresh()->role);
    }

    public function test_approving_a_complete_dossier_gives_the_role_and_clears_an_old_refusal(): void
    {
        $applicant = User::factory()->pendingSeller()->create();
        $applicant->sellerProfile->update(['rejection_reason' => 'Ancien motif']);

        $this->actingAs(User::factory()->admin()->create())
            ->patch("/admin/users/{$applicant->id}/seller-request", ['decision' => 'approved'])
            ->assertSessionHas('success');

        $applicant->refresh();
        $this->assertSame(UserRole::SELLER, $applicant->role);
        $this->assertNull($applicant->sellerProfile->rejection_reason);
        $this->actingAs($applicant)->get('/seller/keys')->assertOk();
    }

    public function test_a_refusal_needs_a_reason_that_the_applicant_then_sees(): void
    {
        $admin = User::factory()->admin()->create();
        $applicant = User::factory()->pendingSeller()->create();

        $this->actingAs($admin)->patch("/admin/users/{$applicant->id}/seller-request", ['decision' => 'rejected'])
            ->assertSessionHasErrors(['reason' => 'Indique le motif du refus : le demandeur le verra.']);
        $this->actingAs($admin)->patch("/admin/users/{$applicant->id}/seller-request", ['decision' => 'rejected', 'reason' => 'abc'])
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
        $this->assertSame('rejected', $wizard['status']);
        $this->assertSame('La pièce d\'identité est illisible.', $this->props($this->actingAs($applicant)->get('/profile'))['seller_rejection_reason']);
        $this->assertNull($this->props($this->actingAs(User::factory()->create())->get('/profile'))['seller_rejection_reason']);
        // Les engagements sont à accepter de nouveau.
        $this->assertSame(4, $wizard['furthest']);
        $this->assertNull($applicant->sellerProfile->commitments_accepted_at);
    }

    public function test_a_refused_applicant_can_send_a_new_request_and_the_reason_is_cleared(): void
    {
        $applicant = User::factory()->pendingSeller()->create();
        $this->actingAs(User::factory()->admin()->create())
            ->patch("/admin/users/{$applicant->id}/seller-request", ['decision' => 'rejected', 'reason' => 'Dossier à corriger.']);

        $this->commit($applicant->refresh())->assertRedirect('/profile');

        $applicant->refresh();
        $this->assertSame(SellerStatus::PENDING, $applicant->seller_status);
        $this->assertNull($applicant->sellerProfile->rejection_reason);
    }

    // ---------------------------------------------------------------- pièce d'identité

    private function applicantWithDocument(): User
    {
        $applicant = User::factory()->create();
        $this->fillProfile($applicant);

        return $applicant->refresh();
    }

    public function test_only_an_admin_can_open_the_identity_document(): void
    {
        $applicant = $this->applicantWithDocument();
        $url = "/admin/users/{$applicant->id}/identity-document";
        $path = $applicant->sellerProfile->identity_document_path;
        $content = Storage::disk(SellerProfile::DISK)->get($path);

        $response = $this->actingAs(User::factory()->admin()->create())->get($url)->assertOk();
        $this->assertSame($content, $response->streamedContent());
        $this->assertStringContainsString('inline', $response->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringNotContainsString($path, $response->headers->get('Content-Disposition'));
    }

    public function test_guests_go_to_login_and_the_others_get_a_403_on_the_identity_document(): void
    {
        $applicant = $this->applicantWithDocument();
        $url = "/admin/users/{$applicant->id}/identity-document";

        $this->app['auth']->forgetGuards();
        $this->get($url)->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
        $this->actingAs(User::factory()->seller()->create())->get($url)->assertForbidden();
        $this->actingAs($applicant)->get($url)->assertForbidden();
    }

    public function test_a_missing_document_is_a_404_for_the_admin(): void
    {
        $admin = User::factory()->admin()->create();
        $nobody = User::factory()->create();
        $legacy = User::factory()->sellerWithoutProfile()->create();
        $lost = User::factory()->seller()->create();
        $lost->sellerProfile->update(['identity_document_path' => 'identity/absent.pdf']);

        $this->actingAs($admin)->get("/admin/users/{$nobody->id}/identity-document")->assertNotFound();
        $this->actingAs($admin)->get("/admin/users/{$legacy->id}/identity-document")->assertNotFound();
        $this->actingAs($admin)->get("/admin/users/{$lost->id}/identity-document")->assertNotFound();
    }

    // ---------------------------------------------------------------- vendeurs existants

    public function test_an_approved_seller_without_profile_keeps_the_role_but_is_told_to_complete_it(): void
    {
        $legacy = User::factory()->sellerWithoutProfile()->create();

        $this->actingAs($legacy)->get('/seller/keys')->assertOk();
        $auth = $this->props($this->actingAs($legacy)->get('/seller/keys'))['auth']['user'];
        $this->assertSame('seller', $auth['role']);
        $this->assertTrue($auth['needs_seller_profile']);

        $this->assertFalse($this->props($this->actingAs(User::factory()->seller()->create())->get('/seller/keys'))['auth']['user']['needs_seller_profile']);
        $this->assertFalse($this->props($this->actingAs(User::factory()->create())->get('/profile'))['auth']['user']['needs_seller_profile']);
        $this->assertFalse($this->props($this->actingAs(User::factory()->admin()->create())->get('/profile'))['auth']['user']['needs_seller_profile']);
    }

    public function test_a_seller_without_a_complete_profile_cannot_add_a_key(): void
    {
        $game = Games::factory()->create();
        $payload = ['game_id' => $game->id, 'code' => 'AAAA-BBBB-CCCC', 'launcher' => 'gog', 'price' => 19.99];

        $legacy = User::factory()->sellerWithoutProfile()->create();
        $draft = User::factory()->sellerWithoutProfile()->create();
        SellerProfile::factory()->draft()->for($draft)->create();

        foreach ([$legacy, $draft] as $seller) {
            $this->actingAs($seller)->post('/seller/keys', $payload)
                ->assertRedirect('/profile/seller-request')
                ->assertSessionHas('error', 'Complète ton profil vendeur avant d\'ajouter une clé.');
        }

        $this->assertSame(0, GamesKeys::query()->count());

        // Retirer ou modifier une clé existante reste possible : seul l'ajout est bloqué.
        $key = GamesKeys::factory()->forSeller($legacy)->create();
        $this->actingAs($legacy)->delete("/seller/keys/{$key->id}")->assertSessionHas('success');
    }

    public function test_an_incomplete_seller_completes_the_profile_then_adds_a_key(): void
    {
        $legacy = User::factory()->sellerWithoutProfile()->create();
        $this->fillProfile($legacy);

        $wizard = $this->props($this->actingAs($legacy)->get('/profile/seller-request'));
        $this->assertTrue($wizard['completing']);
        $this->assertSame(4, $wizard['step']);

        $this->commit($legacy)->assertRedirect('/seller/keys')->assertSessionHas('success');

        $legacy->refresh();
        $this->assertSame(UserRole::SELLER, $legacy->role);
        $this->assertSame(SellerStatus::APPROVED, $legacy->seller_status);

        $this->actingAs($legacy)->post('/seller/keys', [
            'game_id' => Games::factory()->create()->id,
            'code' => 'AAAA-BBBB-CCCC',
            'launcher' => 'gog',
            'price' => 19.99,
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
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
        $this->offerFor($seller, $game);

        $response = $this->get("/games/{$game->id}")->assertOk();
        $props = $this->props($response);

        $this->assertSame('CamKeys', $props['offers'][0]['seller']);
        $this->assertSame('Particulier', $props['offers'][0]['seller_type']);
        $this->assertNull($props['offers'][0]['seller_ref']);
        $this->assertSame([], $props['professional_sellers']);

        $html = $response->getContent();
        foreach (['Camille', 'Durand', '1990-05-17', 'rue des Lilas', '0612345678', '20041010050500013', self::SIREN, $seller->email] as $private) {
            $this->assertStringNotContainsString($private, $html, $private);
        }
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
        $individual = User::factory()->seller()->create();
        $this->offerFor($individual, $game);

        $response = $this->get("/games/{$game->id}")->assertOk();
        $props = $this->props($response);

        $pro = collect($props['offers'])->where('seller', 'NeoKeys');
        $this->assertCount(2, $pro);
        $this->assertSame('Vendeur pro', $pro->first()['seller_type']);
        $this->assertSame($seller->sellerProfile->publicRef(), $pro->first()['seller_ref']);
        $this->assertNotSame((string) $seller->sellerProfile->id, $pro->first()['seller_ref']);

        // Une seule carte par vendeur pro, même avec deux offres ; aucune pour un particulier.
        $this->assertSame([[
            'ref' => $seller->sellerProfile->publicRef(),
            'company_name' => 'NeoKeys',
            'address' => '25 quai de la Fosse, 44000 Nantes',
            'siren' => self::SIREN,
            'contact_email' => 'contact@neokeys.test',
            'commitment' => 'Ce vendeur s\'est engagé à ne vendre que des clés obtenues légalement.',
        ]], $props['professional_sellers']);

        $html = $response->getContent();
        foreach (['Sonia', 'Marchand', '1987-09-02', '0240112233', '20041010050500013', $seller->email] as $private) {
            $this->assertStringNotContainsString($private, $html, $private);
        }
    }

    public function test_a_draft_professional_has_no_who_sells_card_and_no_anchor(): void
    {
        $game = Games::factory()->create();
        $seller = User::factory()->professionalSeller()->create();
        // Un brouillon : le profil n'est pas validé (engagements non acceptés).
        $seller->sellerProfile->update(['commitments_accepted_at' => null]);
        $this->offerFor($seller, $game);

        $props = $this->props($this->get("/games/{$game->id}")->assertOk());

        $this->assertSame([], $props['professional_sellers']);
        $this->assertNull($props['offers'][0]['seller_ref']);
    }

    public function test_the_who_sells_anchor_is_not_a_sequential_id(): void
    {
        $game = Games::factory()->create();
        $seller = User::factory()->professionalSeller()->create();
        $this->offerFor($seller, $game);

        $props = $this->props($this->get("/games/{$game->id}")->assertOk());

        $this->assertMatchesRegularExpression('/^[0-9a-f]{12}$/', $props['offers'][0]['seller_ref']);
        $this->assertSame($props['offers'][0]['seller_ref'], $props['professional_sellers'][0]['ref']);
    }

    public function test_the_order_rating_and_the_report_show_the_pseudo_not_the_account_name(): void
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

        $props = $this->props($pages[0]);
        $this->assertSame('CamKeys', $props['order']['seller_ratings'][0]['seller_name']);
        $this->assertSame('CamKeys', $props['order']['lines'][0]['seller_name']);
        $this->assertSame('CamKeys', $this->props($pages[1])['report']['seller_name']);
        $this->assertSame('CamKeys', $this->props($pages[2])['reports']['data'][0]['seller_name']);

        foreach ($pages as $page) {
            $this->assertStringNotContainsString('Durand', $page->getContent());
        }
    }

    public function test_the_public_name_of_a_seller_is_never_the_account_name(): void
    {
        $seller = User::factory()->seller()->create(['name' => 'Camille Durand']);
        $seller->sellerProfile->update(['pseudo' => 'CamKeys']);
        $legacy = User::factory()->sellerWithoutProfile()->create(['name' => 'Omar Ancien']);
        $pro = User::factory()->professionalSeller()->create(['name' => 'Sonia Marchand']);
        $pro->sellerProfile->update(['company_name' => 'NeoKeys']);

        $this->assertSame('CamKeys', $seller->sellerPublicName());
        $this->assertSame('NeoKeys', $pro->sellerPublicName());
        // Sans profil : un repli neutre, sans l'identifiant interne du compte.
        $this->assertSame('Vendeur', $legacy->sellerPublicName());
    }

    public function test_the_cart_shows_the_pseudo_of_the_seller(): void
    {
        $seller = User::factory()->seller()->create(['name' => 'Camille Durand']);
        $seller->sellerProfile->update(['pseudo' => 'CamKeys']);
        $offer = $this->offerFor($seller, Games::factory()->create());

        $response = $this->postJson('/cart/items', ['offer_id' => $offer->id])->assertOk();

        $this->assertSame('CamKeys', $response->json('items.0.seller'));
        $this->assertStringNotContainsString('Durand', $response->getContent());
    }

    // ---------------------------------------------------------------- données personnelles

    public function test_the_personal_fields_never_leave_the_model_through_arrays_or_json(): void
    {
        $profile = SellerProfile::factory()->professional()->create();

        $exported = json_encode($profile->toArray());

        foreach (['firstname', 'lastname', 'birth_date', 'address_line', 'phone', 'siren', 'iban', 'identity_document_path', 'contact_email'] as $field) {
            $this->assertArrayNotHasKey($field, $profile->toArray(), $field);
        }
        $this->assertStringNotContainsString(self::IBAN, $exported);
    }

    public function test_a_failed_validation_does_not_flash_personal_fields_into_the_session(): void
    {
        $user = User::factory()->create();
        $this->step($user, 1, ['type' => 'individual']);

        $this->from('/profile/seller-request?etape=2')
            ->step($user, 2, $this->identity(['phone' => 'abc', 'identity_document' => null]))
            ->assertSessionHasErrors('phone');

        $old = session()->get('_old_input', []);
        foreach (['phone', 'birth_date', 'address_line', 'postal_code', 'city', 'pseudo', 'firstname', 'lastname', 'iban', 'siren'] as $field) {
            $this->assertArrayNotHasKey($field, $old, $field);
        }
    }

    public function test_closing_an_individual_account_with_sales_erases_the_whole_profile_and_the_document(): void
    {
        $seller = User::factory()->seller()->create();
        $path = 'identity/individual.pdf';
        Storage::disk(SellerProfile::DISK)->put($path, 'pdf');
        $seller->sellerProfile->update(['identity_document_path' => $path]);
        $sold = GamesKeys::factory()->sold()->forSeller($seller)->create();
        $this->paidOrder([[$sold, 25]]);

        $this->actingAs($seller)->delete('/profile', ['password' => 'password'])->assertSessionHasNoErrors();

        $this->assertNotNull(User::query()->findOrFail($seller->id)->anonymized_at);
        $this->assertDatabaseMissing('seller_profiles', ['user_id' => $seller->id]);
        Storage::disk(SellerProfile::DISK)->assertMissing($path);
    }

    public function test_closing_an_account_without_history_deletes_the_profile_and_the_document(): void
    {
        $seller = User::factory()->professionalSeller()->create();
        $path = 'identity/pro-sans-vente.pdf';
        Storage::disk(SellerProfile::DISK)->put($path, 'pdf');
        $seller->sellerProfile->update(['identity_document_path' => $path]);

        $this->actingAs($seller)->delete('/profile', ['password' => 'password'])->assertSessionHasNoErrors();

        $this->assertModelMissing($seller);
        $this->assertDatabaseCount('seller_profiles', 0);
        Storage::disk(SellerProfile::DISK)->assertMissing($path);
    }

    public function test_a_professional_with_sales_keeps_only_the_legal_data_for_six_months_then_everything_goes(): void
    {
        $seller = User::factory()->professionalSeller()->create();
        $path = 'identity/pro.pdf';
        Storage::disk(SellerProfile::DISK)->put($path, 'pdf');
        $seller->sellerProfile->update(['identity_document_path' => $path, 'birth_date' => '1987-09-02', 'rejection_reason' => 'x']);
        $sold = GamesKeys::factory()->sold()->forSeller($seller)->create();
        $this->paidOrder([[$sold, 25]]);

        $this->actingAs($seller)->delete('/profile', ['password' => 'password'])->assertSessionHasNoErrors();

        $kept = SellerProfile::query()->where('user_id', $seller->id)->sole();
        // Gardé : ce que l'article 30 du DSA impose pour un vendeur pro.
        $this->assertNotNull($kept->company_name);
        $this->assertSame(self::SIREN, $kept->siren);
        $this->assertNotNull($kept->address_line);
        $this->assertNotNull($kept->contact_email);
        $this->assertNotNull($kept->phone);
        $this->assertSame(self::IBAN, $kept->iban);
        Storage::disk(SellerProfile::DISK)->assertExists($path);
        $this->assertTrue($kept->retained_until->isSameDay(now()->addMonths(6)));
        // Effacé tout de suite : ce que la loi n'impose pas.
        $this->assertNull($kept->birth_date);
        $this->assertNull($kept->pseudo);
        $this->assertNull($kept->rejection_reason);

        $this->artisan('seller-profiles:purge')->expectsOutput('0 profil(s) vendeur effacé(s).')->assertSuccessful();
        $this->assertDatabaseCount('seller_profiles', 1);

        $this->travelTo(now()->addMonths(6)->addDay());
        $this->artisan('seller-profiles:purge')->expectsOutput('1 profil(s) vendeur effacé(s).')->assertSuccessful();

        $this->assertDatabaseCount('seller_profiles', 0);
        Storage::disk(SellerProfile::DISK)->assertMissing($path);
    }

    public function test_a_professional_who_never_sold_is_erased_at_once_even_with_purchases(): void
    {
        $seller = User::factory()->professionalSeller()->create();
        $path = 'identity/pro-acheteur.pdf';
        Storage::disk(SellerProfile::DISK)->put($path, 'pdf');
        $seller->sellerProfile->update(['identity_document_path' => $path]);
        // Un historique d'acheteur suffit à anonymiser le compte, pas à garder le profil.
        $this->paidOrder([[GamesKeys::factory()->sold()->create(), 25]], buyer: $seller);

        $this->actingAs($seller)->delete('/profile', ['password' => 'password'])->assertSessionHasNoErrors();

        $this->assertNotNull(User::query()->findOrFail($seller->id)->anonymized_at);
        $this->assertDatabaseMissing('seller_profiles', ['user_id' => $seller->id]);
        Storage::disk(SellerProfile::DISK)->assertMissing($path);
    }

    public function test_the_closed_profile_is_hidden_from_the_admin_list(): void
    {
        $seller = User::factory()->professionalSeller()->create();
        $this->paidOrder([[GamesKeys::factory()->sold()->forSeller($seller)->create(), 25]]);
        $this->actingAs($seller)->delete('/profile', ['password' => 'password']);

        $row = collect($this->props($this->actingAs(User::factory()->admin()->create())->get('/admin/users'))['users']['data'])
            ->firstWhere('id', $seller->id);

        $this->assertTrue($row['anonymized']);
        $this->assertNull($row['seller_profile']);
    }
}
