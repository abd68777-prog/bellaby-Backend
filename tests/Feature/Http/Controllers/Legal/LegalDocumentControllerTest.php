<?php

namespace Tests\Feature\Http\Controllers\Legal;

use App\Actions\SaveLegalDocument;
use App\Enums\AuditAction;
use App\Enums\LegalDocumentCategory;
use App\Enums\SettingGroup;
use App\Enums\SystemRole;
use App\Enums\UploadPurpose;
use App\Models\AuditLog;
use App\Models\Delegation;
use App\Models\LegalDocument;
use App\Models\LegalDocumentVersion;
use App\Models\Setting;
use App\Models\Upload;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Once;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class LegalDocumentControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/legal-documents';

    private User $legal;

    private User $executive;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-03-10 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->legal = User::factory()->withRole(SystemRole::Legal)->create(['name' => 'رنا']);
        $this->executive = User::factory()->withRole(SystemRole::Executive)->create();
        $this->signIn($this->legal);
    }

    // Who may do what

    /**
     * @param  list<SystemRole>  $allowed
     */
    #[DataProvider('operations')]
    public function test_each_operation_is_for_its_own_role(string $method, string $path, array $allowed): void
    {
        $url = self::URL.str_replace('{id}', (string) $this->document()->id, $path);

        Auth::forgetGuards();
        $this->json($method, $url)->assertUnauthorized();

        foreach ([SystemRole::Legal, SystemRole::Executive, SystemRole::Monitoring, SystemRole::It] as $role) {
            $this->signIn(User::factory()->withRole($role)->create());
            $status = $this->json($method, $url)->status();

            in_array($role, $allowed, true) ? $this->assertNotSame(403, $status, $role->value) : $this->assertSame(403, $status, $role->value);
        }
    }

    /**
     * @return array<string, array{string, string, list<SystemRole>}>
     */
    public static function operations(): array
    {
        $both = [SystemRole::Legal, SystemRole::Executive];

        return [
            'list' => ['GET', '', $both],
            'add' => ['POST', '', [SystemRole::Legal]],
            'read' => ['GET', '/{id}', $both],
            'change' => ['PATCH', '/{id}', [SystemRole::Legal]],
            'add a version' => ['POST', '/{id}/versions', [SystemRole::Legal]],
            'leave to expire' => ['POST', '/{id}/intentional-expiry', [SystemRole::Legal]],
        ];
    }

    public function test_the_executives_delegate_does_not_see_the_documents(): void
    {
        $delegate = User::factory()->withRole(SystemRole::SalesManager)->create();
        Delegation::factory()->create(['delegator_id' => $this->executive->id, 'delegate_id' => $delegate->id, 'starts_on' => '2027-03-01', 'ends_on' => '2027-03-31']);
        $this->signIn($delegate);

        $this->getJson(self::URL)->assertForbidden();
    }

    public function test_a_document_that_does_not_exist_receives_a_404(): void
    {
        $this->getJson(self::URL.'/999')->assertNotFound();
        $this->patchJson(self::URL.'/999', ['title' => 'x'])->assertNotFound();
        $this->postJson(self::URL.'/999/versions', $this->version())->assertNotFound();
        $this->postJson(self::URL.'/999/intentional-expiry', ['reason' => 'x'])->assertNotFound();
    }

    // Adding

    public function test_legal_adds_a_document(): void
    {
        $file = $this->file();

        $response = $this->postJson(self::URL, [
            'title' => 'عقد تصنيع', 'category' => 'MANUFACTURING_CONTRACT', 'parties' => ['مصنع الشام', 'Bellaby'],
            'starts_on' => '2026-04-01', 'expires_on' => '2027-03-31', 'alert_days' => 10, 'file_upload_id' => $file->id,
        ]);

        $id = LegalDocument::query()->sole()->id;
        $response->assertCreated()
            ->assertJsonPath('data.versions.0.file.upload_id', $file->id)
            ->assertJsonPath('data.versions.0.version', 1)
            ->assertJsonPath('data.versions.0.kind', 'INITIAL')
            ->assertJsonPath('data.versions.0.reason', 'النسخة الأولى')
            ->assertJsonPath('data.versions.0.by', ['id' => $this->legal->id, 'name' => 'رنا'])
            ->assertJsonPath('data.versions.0.created_at', '2027-03-10T09:00:00Z');
        $this->assertSame([
            'id' => $id, 'title' => 'عقد تصنيع', 'category' => 'MANUFACTURING_CONTRACT', 'parties' => ['مصنع الشام', 'Bellaby'], 'version' => 1,
            'starts_on' => '2026-04-01', 'expires_on' => '2027-03-31', 'alert_days' => 10, 'status' => 'ACTIVE', 'intentional_expiry_reason' => null,
        ], Arr::except($response->json('data'), 'versions'));
        $this->assertAudited(AuditAction::LegalDocumentCreate, $id, [], [
            'status' => 'ACTIVE', 'version' => 1, 'category' => 'MANUFACTURING_CONTRACT', 'starts_on' => '2026-04-01', 'alert_days' => 10, 'expires_on' => '2027-03-31',
        ]);
    }

    public function test_the_least_a_document_takes(): void
    {
        $this->postJson(self::URL, ['title' => 'علامة', 'category' => 'TRADEMARK', 'file_upload_id' => $this->file()->id, 'parties' => null, 'expires_on' => null, 'alert_days' => null])
            ->assertCreated()
            ->assertJsonPath('data.parties', [])
            ->assertJsonPath('data.expires_on', null)
            ->assertJsonPath('data.alert_days', 30)
            ->assertJsonPath('data.status', 'ACTIVE');
        $this->postJson(self::URL, ['title' => 'قديم', 'category' => 'LICENSE', 'file_upload_id' => $this->file()->id, 'expires_on' => '2020-01-01'])
            ->assertCreated()->assertJsonPath('data.status', 'EXPIRED');
    }

    /**
     * @param  array<string, mixed>  $body
     */
    #[DataProvider('invalidDocuments')]
    public function test_an_invalid_document_receives_a_422(array $body, string $field): void
    {
        $this->postJson(self::URL, ['title' => 'أ', 'category' => 'LICENSE', 'file_upload_id' => $this->file()->id, ...$body])
            ->assertUnprocessable()->assertJsonValidationErrors([$field]);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidDocuments(): array
    {
        return [
            'no title' => [['title' => ''], 'title'],
            'a long title' => [['title' => str_repeat('أ', 201)], 'title'],
            'an unknown category' => [['category' => 'OTHER'], 'category'],
            'too many parties' => [['parties' => array_fill(0, 21, 'x')], 'parties'],
            'a party without a name' => [['parties' => ['']], 'parties.0'],
            'over before it starts' => [['starts_on' => '2027-02-02', 'expires_on' => '2027-02-01'], 'expires_on'],
            'no such day' => [['expires_on' => '2027-02-30'], 'expires_on'],
            'no alert days' => [['alert_days' => 0], 'alert_days'],
            'too many alert days' => [['alert_days' => 366], 'alert_days'],
            'no file' => [['file_upload_id' => null], 'file_upload_id'],
        ];
    }

    public function test_only_the_users_own_new_files_are_taken(): void
    {
        $document = $this->document();
        $refused = [
            'used' => LegalDocumentVersion::query()->firstOrFail()->file,
            'of someone else' => $this->file($this->executive),
            'for something else' => $this->file(purpose: UploadPurpose::Contract),
        ];
        $refused['used']->forceFill(['user_id' => $this->legal->id])->save();

        foreach ($refused as $why => $file) {
            $this->assertSame(422, $this->postJson(self::URL, ['title' => 'أ', 'category' => 'LICENSE', 'file_upload_id' => $file->id])->status(), $why);
            $this->assertSame(422, $this->addVersion($document, ['file_upload_id' => $file->id])->status(), $why);
        }
    }

    // Status

    #[DataProvider('days')]
    public function test_the_status_follows_the_days_in_damascus(string $now, ?string $expiresOn, ?int $alertDays, string $status): void
    {
        $this->travelTo($now);
        $document = $this->document(['expires_on' => $expiresOn, 'alert_days' => $alertDays]);

        $this->getJson(self::URL."/{$document->id}")->assertOk()->assertJsonPath('data.status', $status);

        foreach (['ACTIVE', 'EXPIRING', 'EXPIRED', 'INTENTIONALLY_EXPIRED'] as $filter) {
            $this->getJson(self::URL."?status={$filter}")->assertOk()->assertJsonCount($filter === $status ? 1 : 0, 'data');
        }
    }

    /**
     * @return array<string, array{string, ?string, ?int, string}>
     */
    public static function days(): array
    {
        return [
            'before the alert days' => ['2027-03-10 09:00:00', '2027-04-10', null, 'ACTIVE'],
            'the first alert day' => ['2027-03-10 09:00:00', '2027-04-09', null, 'EXPIRING'],
            'before its own alert days' => ['2027-03-10 09:00:00', '2027-03-16', 5, 'ACTIVE'],
            'its own first alert day' => ['2027-03-10 09:00:00', '2027-03-15', 5, 'EXPIRING'],
            'the last moment of the last day' => ['2027-03-10 20:59:59', '2027-03-10', null, 'EXPIRING'],
            'the moment after it' => ['2027-03-10 21:00:00', '2027-03-10', null, 'EXPIRED'],
            'without a last day' => ['2027-03-10 09:00:00', null, null, 'ACTIVE'],
        ];
    }

    public function test_a_document_without_its_own_alert_days_follows_the_setting(): void
    {
        $own = $this->document(['expires_on' => '2027-04-20', 'alert_days' => 10]);
        $none = $this->document(['expires_on' => '2027-04-20']);
        Setting::query()->create(['group' => SettingGroup::General, 'values' => ['contract_alert_days' => 60]]);

        $this->getJson(self::URL."/{$own->id}")->assertOk()->assertJsonPath('data.alert_days', 10)->assertJsonPath('data.status', 'ACTIVE');
        $this->getJson(self::URL."/{$none->id}")->assertOk()->assertJsonPath('data.alert_days', 60)->assertJsonPath('data.status', 'EXPIRING');

        $this->patchJson(self::URL."/{$own->id}", ['alert_days' => null])->assertOk()->assertJsonPath('data.alert_days', 60)->assertJsonPath('data.status', 'EXPIRING');
    }

    // Reading

    public function test_opening_a_document_is_logged_and_the_list_is_not(): void
    {
        $document = $this->document(['title' => 'ترخيص']);

        $this->getJson(self::URL)->assertOk();
        $this->assertDatabaseEmpty('access_logs');

        $this->getJson(self::URL."/{$document->id}")->assertOk();
        $this->assertDatabaseHas('access_logs', ['user_id' => $this->legal->id, 'entity_type' => 'legal_document', 'entity_id' => $document->id, 'entity_title' => 'ترخيص']);
    }

    /**
     * @param  list<string>  $expected
     */
    #[DataProvider('filters')]
    public function test_the_list_is_sorted_and_filtered(string $query, array $expected): void
    {
        $documents = [
            'left' => LegalDocument::factory()->intentionallyExpired()->create(['title' => 'ب متروك', 'expires_on' => '2027-03-12', 'created_at' => now()->subDays(5)]),
            'open' => $this->document(['title' => 'ج علامة', 'category' => LegalDocumentCategory::Trademark, 'created_at' => now()->subDays(4)]),
            'later' => $this->document(['title' => 'د 100%', 'expires_on' => '2027-12-31', 'parties' => ['مصنع النور', 'Bellaby'], 'created_at' => now()->subDays(3)]),
            'soon' => $this->document(['title' => 'هـ عقد', 'expires_on' => '2027-03-20', 'parties' => ['أحمد "الشامي"'], 'created_at' => now()->subDays(2)]),
            'lapsed' => $this->document(['title' => 'أ منته', 'expires_on' => '2027-03-01', 'created_at' => now()->subDay()]),
        ];

        $this->getJson(self::URL.'?'.$query)->assertOk()
            ->assertJsonPath('data.*.id', array_map(fn (string $name): int => $documents[$name]->id, $expected));
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function filters(): array
    {
        return [
            'by the last day' => ['', ['lapsed', 'soon', 'later', 'open', 'left']],
            'by the last day, asked for' => ['sort=expires_on', ['lapsed', 'soon', 'later', 'open', 'left']],
            'newest first' => ['sort=-created_at', ['lapsed', 'soon', 'later', 'open', 'left']],
            'title' => ['sort=title', ['lapsed', 'left', 'open', 'later', 'soon']],
            'category' => ['category=TRADEMARK', ['open']],
            'status' => ['status=INTENTIONALLY_EXPIRED', ['left']],
            'within the days' => ['expiring_within_days=10', ['soon']],
            'a day short' => ['expiring_within_days=9', []],
            'q in the title' => ['q='.rawurlencode('علامة'), ['open']],
            'q in a party' => ['q='.rawurlencode('النور'), ['later']],
            'q in a party in another case' => ['q=bellABY', ['later']],
            'q with quotes' => ['q='.rawurlencode('"الشامي"'), ['soon']],
            'q of how the parties are stored' => ['q='.rawurlencode('["'), []],
            'q with a wildcard' => ['q='.rawurlencode('0%'), ['later']],
            'q within a status' => ['status=EXPIRED&q='.rawurlencode('النور'), []],
        ];
    }

    public function test_an_invalid_filter_receives_a_422(): void
    {
        $this->getJson(self::URL.'?status=OPEN&category=x&expiring_within_days=-1&sort=-expires_on')
            ->assertUnprocessable()->assertJsonValidationErrors(['status', 'category', 'expiring_within_days', 'sort']);
    }

    public function test_the_list_takes_as_many_queries_however_long_it_is(): void
    {
        $count = function (): int {
            $this->signIn(User::query()->findOrFail($this->legal->id));
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(self::URL)->assertOk();

            return count(DB::getQueryLog());
        };
        $this->document();
        $count();
        $short = $count();

        $this->document();
        $this->document();

        $this->assertSame($short, $count());
    }

    // Changing

    public function test_a_change_is_logged_without_the_title_and_the_parties(): void
    {
        $document = $this->document(['title' => 'سر-قديم', 'parties' => ['سر-طرف'], 'category' => LegalDocumentCategory::License]);

        $this->patchJson(self::URL."/{$document->id}", ['title' => 'سر-جديد', 'category' => 'WARNING', 'parties' => null])->assertOk()
            ->assertJsonPath('data.title', 'سر-جديد')
            ->assertJsonPath('data.category', 'WARNING')
            ->assertJsonPath('data.parties', [])
            ->assertJsonPath('data.version', 1);

        $log = AuditLog::query()->where('action', AuditAction::LegalDocumentUpdate)->sole();
        $this->assertSame(['category' => 'LICENSE'], (array) $log->before);
        $this->assertEquals(['category' => 'WARNING', 'changed_fields' => ['title', 'category', 'parties']], (array) $log->after);
        $this->assertStringNotContainsString('سر-', (string) json_encode($log->toArray(), JSON_UNESCAPED_UNICODE));

        // Neither the same values nor the dates change anything.
        $this->patchJson(self::URL."/{$document->id}", ['title' => 'سر-جديد', 'expires_on' => '2030-01-01'])->assertOk()->assertJsonPath('data.expires_on', null);
        $this->assertSame(1, AuditLog::query()->count());
    }

    public function test_an_invalid_change_receives_a_422(): void
    {
        $this->patchJson(self::URL."/{$this->document()->id}", ['title' => null, 'category' => 'x', 'parties' => ['a' => 'x'], 'alert_days' => 0])
            ->assertUnprocessable()->assertJsonValidationErrors(['title', 'category', 'parties', 'alert_days']);
    }

    // Versions

    public function test_a_document_is_amended_and_renewed(): void
    {
        $document = $this->document(['starts_on' => '2026-03-01', 'expires_on' => '2027-03-01']);

        $this->addVersion($document, ['reason' => 'ملحق'])->assertOk()
            ->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.versions.1.kind', 'AMENDMENT')
            ->assertJsonPath('data.versions.1.reason', 'ملحق')
            ->assertJsonPath('data.expires_on', '2027-03-01')
            ->assertJsonPath('data.status', 'EXPIRED');
        $this->addVersion($document, ['expires_on' => '2028-03-01'])->assertOk()
            ->assertJsonPath('data.versions.*.kind', ['INITIAL', 'AMENDMENT', 'RENEWAL'])
            ->assertJsonPath('data.starts_on', '2026-03-01')
            ->assertJsonPath('data.expires_on', '2028-03-01')
            ->assertJsonPath('data.status', 'ACTIVE');
        $this->assertSame(['2027-03-01', '2027-03-01', '2028-03-01'], $document->versions()->get()->map(fn (LegalDocumentVersion $version): ?string => $version->expires_on?->toDateString())->all());

        // A wrong day is corrected by an earlier one.
        $this->addVersion($document, ['kind' => 'RENEWAL', 'starts_on' => '2027-03-02', 'expires_on' => '2027-12-31'])->assertOk()
            ->assertJsonPath('data.starts_on', '2027-03-02')
            ->assertJsonPath('data.expires_on', '2027-12-31');

        $log = AuditLog::query()->where('action', AuditAction::LegalDocumentAddVersion)->orderByDesc('id')->firstOrFail();
        $this->assertEquals(['version' => 3, 'starts_on' => '2026-03-01', 'expires_on' => '2028-03-01'], (array) $log->before);
        $this->assertEquals(['version' => 4, 'starts_on' => '2027-03-02', 'expires_on' => '2027-12-31'], (array) $log->after);
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  list<string>  $fields
     */
    #[DataProvider('invalidVersions')]
    public function test_an_invalid_version_receives_a_422(array $body, array $fields): void
    {
        $document = $this->document(['starts_on' => '2026-03-01', 'expires_on' => '2027-03-31']);

        $this->addVersion($document, $body)->assertUnprocessable()->assertJsonValidationErrors($fields);

        $this->assertSame(1, $document->refresh()->version);
    }

    /**
     * @return array<string, array{array<string, mixed>, list<string>}>
     */
    public static function invalidVersions(): array
    {
        return [
            'no reason and no file' => [['reason' => '', 'file_upload_id' => null], ['reason', 'file_upload_id']],
            'a first version' => [['kind' => 'INITIAL'], ['kind']],
            'an amendment with dates' => [['kind' => 'AMENDMENT', 'starts_on' => '2027-01-01', 'expires_on' => '2028-01-01'], ['starts_on', 'expires_on']],
            'a renewal without a last day' => [['kind' => 'RENEWAL'], ['expires_on']],
            'a first day alone' => [['starts_on' => '2027-04-01'], ['expires_on']],
            'the same last day' => [['expires_on' => '2027-03-31'], ['expires_on']],
            'over before its new start' => [['starts_on' => '2027-05-01', 'expires_on' => '2027-04-30'], ['expires_on']],
            'over before the start it keeps' => [['expires_on' => '2026-02-28'], ['expires_on']],
        ];
    }

    public function test_two_versions_that_found_the_same_document_take_two_numbers(): void
    {
        $documents = app(SaveLegalDocument::class);
        $document = $this->document();

        // The model still says that it has one version.
        $documents->addVersion($this->legal, $document, $this->version());
        $documents->addVersion($this->legal, $document, $this->version());

        $this->assertSame([1, 2, 3], $document->versions()->pluck('version')->all());
        $this->assertSame(3, $document->refresh()->version);
    }

    // Leaving it to expire

    public function test_a_document_is_left_to_expire(): void
    {
        foreach (['2027-03-10', '2027-12-31', null] as $lastDay) {
            $document = $this->document(['expires_on' => $lastDay]);
            $before = $document->currentStatus()->value;

            $this->postJson(self::URL."/{$document->id}/intentional-expiry", ['reason' => 'سر-سبب'])->assertOk()
                ->assertJsonPath('data.status', 'INTENTIONALLY_EXPIRED')
                ->assertJsonPath('data.intentional_expiry_reason', 'سر-سبب')
                ->assertJsonPath('data.expires_on', $lastDay);
            $this->assertAudited(AuditAction::LegalDocumentMarkIntentionalExpiry, $document->id, ['status' => $before], ['status' => 'INTENTIONALLY_EXPIRED']);
        }

        $this->postJson(self::URL."/{$document->id}/intentional-expiry", ['reason' => 'x'])->assertConflict()->assertJsonPath('code', 'invalid_status');
        $this->addVersion($document, ['expires_on' => '2029-01-01'])->assertConflict()->assertJsonPath('code', 'invalid_status');
        $this->patchJson(self::URL."/{$document->id}", ['title' => 'أرشيف'])->assertOk()->assertJsonPath('data.title', 'أرشيف');
    }

    public function test_an_expired_document_is_not_left_to_expire(): void
    {
        $document = $this->document(['expires_on' => '2027-03-09']);

        $this->postJson(self::URL."/{$document->id}/intentional-expiry", ['reason' => 'x'])->assertConflict()->assertJsonPath('code', 'already_expired');
        $this->postJson(self::URL."/{$document->id}/intentional-expiry", [])->assertUnprocessable()->assertJsonValidationErrors(['reason']);
        $this->assertNull($document->refresh()->intentionally_expired_at);
    }

    private function signIn(User $user): void
    {
        Auth::forgetGuards();
        Once::flush();
        $this->actingAs($user, 'clerk');
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function document(array $state = []): LegalDocument
    {
        return LegalDocument::factory()->create($state);
    }

    private function file(?User $owner = null, UploadPurpose $purpose = UploadPurpose::LegalDocument): Upload
    {
        return Upload::factory()->create(['user_id' => ($owner ?? $this->legal)->id, 'purpose' => $purpose]);
    }

    /**
     * @return array{reason: string, file_upload_id: string}
     */
    private function version(): array
    {
        return ['reason' => 'x', 'file_upload_id' => $this->file()->id];
    }

    /**
     * @param  array<string, mixed>  $body
     * @return TestResponse<Response>
     */
    private function addVersion(LegalDocument $document, array $body): TestResponse
    {
        return $this->postJson(self::URL."/{$document->id}/versions", [...$this->version(), ...$body]);
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    private function assertAudited(AuditAction $action, int $id, array $before, array $after): void
    {
        $log = AuditLog::query()->where(['action' => $action, 'entity_id' => $id])->sole();

        $this->assertEquals([$before, $after], [(array) $log->before, (array) $log->after]);
    }
}
