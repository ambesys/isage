<?php

use Illuminate\Auth\Events\Verified;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Modules\Identity\Models\User;
use Modules\Leads\Models\Lead;
use Modules\Leads\Models\LeadImport;
use Modules\Leads\Services\LeadsPersonalData;
use Modules\Leads\Services\MailDomains;
use Modules\Platform\Models\AuditLog;
use Modules\Verification\Models\BlockedDomain;

beforeEach(function () {
    $this->super = staff('super_admin');
    $this->add = fn (array $data) => $this->actingAs($this->super)->from('/admin/leads/import')->post('/admin/leads/import', $data + ['label' => 'Test contacts', 'confirmed' => true]);
    $this->csv = fn (string $csv, array $more = []) => ($this->add)($more + ['method' => 'file', 'file' => UploadedFile::fake()->createWithContent('contacts.csv', $csv)]);
});

it('is for Super Administrators only', function () {
    foreach (['platform_admin', 'membership_admin'] as $role) {
        $this->actingAs(staff($role))->get('/admin/leads')->assertForbidden();
        $this->post('/admin/leads/import', [])->assertForbidden();
    }
    $this->actingAs(member())->get('/admin/leads')->assertNotFound();
    $this->actingAs($this->super)->get('/admin/leads')->assertOk();
    $this->get('/admin/leads/import')->assertOk();
});

it('imports a file, leaves out everyone it should, and sends nothing', function () {
    Mail::fake();
    Notification::fake();
    $member = member(['email' => 'already.member@example.org']);
    BlockedDomain::query()->firstOrCreate(['domain' => 'throwaway.example'], ['kind' => 'disposable']);
    $csv = "\xEF\xBB\xBFEmail,Name,Affiliation,Country,Journal,Active,Source\r\n"
        ."One@Example.org,\"Rao, Test\",=cmd University,IND,All,yes,website\r\n"
        ."one@example.org,Again,,IN,All,yes,website\r\n"
        ."two@example.org,,,xx,All,yes,import\r\n"
        ."left@example.org,Left,,IN,All,no,website\r\n"
        ."found@example.org,Found,,IN,All,yes,scraper\r\n"
        ."{$member->email},Member,,IN,All,yes,website\r\n"
        ."x@throwaway.example,,,,All,yes,import\r\nname@gmial.com,,,,All,yes,import\r\neditor@example.org,,,,All,yes,import\r\nnot-an-address,,,,All,yes,import\r\n";

    ($this->csv)($csv)->assertRedirect('/admin/leads/import')->assertSessionHas('success');

    $import = LeadImport::query()->sole();
    expect($import->counts)->toEqual(['added' => 2, 'repeated' => 1, 'inactive' => 1, 'collected' => 1, 'member' => 1, 'throwaway' => 1, 'typo' => 1, 'shared' => 1, 'invalid' => 1])
        ->and($import->added_by)->toBe($this->super->id);
    $lead = Lead::query()->where('email', 'one@example.org')->sole();
    expect($lead->only(['name', 'affiliation', 'country_code', 'status', 'added_by', 'referrer_id', 'email_domain']))
        ->toBe(['name' => 'Rao, Test', 'affiliation' => 'cmd University', 'country_code' => 'IN', 'status' => 'new', 'added_by' => $this->super->id, 'referrer_id' => null, 'email_domain' => 'example.org'])
        ->and(json_encode(AuditLog::query()->where('action', 'leads.imported')->sole()->changes))->not->toContain('@')
        ->and(User::query()->where('email', 'one@example.org')->exists())->toBeFalse();
    Mail::assertNothingOutgoing();
    Notification::assertNothingSent();

    ($this->csv)("email;name\none@example.org;Someone\nthree@example.org;Three\n")->assertSessionHas('success', '1 added, 1 already in the list.');
    expect($lead->fresh()->name)->toBe('Rao, Test');
});

it('picks addresses and names out of text', function () {
    ($this->add)(['method' => 'text', 'text' => "Dr. Asha Test Rao <asha@example.org>; Ben Sample, ben@example.org\nWrite to carla [at] example [dot] org today.\n3rachana@example.org\n"])
        ->assertSessionHas('success', '3 added, 1 starts with a number.');
    expect(Lead::query()->orderBy('email')->pluck('name', 'email')->all())->toBe(['asha@example.org' => 'Dr. Asha Test Rao', 'ben@example.org' => 'Ben Sample', 'carla@example.org' => null]);
});

it('needs the confirmation, and works without a source', function () {
    $this->actingAs($this->super)->post('/admin/leads/import', ['method' => 'single', 'email' => 'a@example.org'])->assertSessionHasErrors(['confirmed'])->assertSessionDoesntHaveErrors(['label']);
    ($this->csv)("name,phone\nA,1\n")->assertSessionHasErrors('file');
    ($this->add)(['method' => 'file', 'file' => fakePng()])->assertSessionHasErrors('file');
    expect(Lead::query()->count())->toBe(0)->and(LeadImport::query()->count())->toBe(0);

    ($this->add)(['method' => 'single', 'email' => 'a@example.org', 'label' => ''])->assertSessionHasNoErrors();
    expect(LeadImport::query()->sole()->only(['label', 'basis', 'reason']))->toBe(['label' => 'Source not noted', 'basis' => 'asked', 'reason' => null]);
});

it('accepts only people who asked', function (array $data, string $field) {
    ($this->add)($data + ['method' => 'single', 'email' => 'a@example.org'])->assertSessionHasErrors($field);
    expect(Lead::query()->count())->toBe(0);
})->with([
    'no confirmation' => [['confirmed' => false], 'confirmed'],
    'a scraper' => [['label' => 'Scraper'], 'label'],
    'a bought list' => [['label' => 'Purchased list'], 'label'],
]);

it('removes people for good', function () {
    ($this->add)(['method' => 'single', 'email' => 'gone@example.org']);
    $this->post('/admin/leads/remove', ['leads' => [Lead::query()->sole()->ulid]])->assertSessionHas('success');
    expect(Lead::query()->count())->toBe(0)->and(json_encode(DB::table('lead_suppressions')->get()))->not->toContain('gone');

    ($this->add)(['method' => 'single', 'email' => 'Gone@Example.org'])->assertSessionHas('warning', '0 added, 1 must not be contacted.');
    expect(Lead::query()->count())->toBe(0);
});

it('undoes an import but keeps people who joined', function () {
    ($this->csv)("email\nnew@example.org\njoined@example.org\n");
    $user = member(['email' => 'joined@example.org', 'email_verified_at' => null]);
    expect(Lead::query()->where('status', 'joined')->exists())->toBeFalse(); // typing an address is not proof
    event(new Verified($user));

    $this->actingAs($this->super)->delete('/admin/leads/imports/'.LeadImport::query()->sole()->ulid)->assertSessionHas('success');
    expect(Lead::query()->sole())->email->toBe('joined@example.org')->status->toBe('joined')->joined_at->not->toBeNull();
});

it('marks domains that cannot receive e-mail and looks again after a week', function () {
    ($this->csv)("email\na@good.example.org\nb@bad.example.org\nc@bad.example.org\n");
    $asked = [];
    $works = false;
    $this->mock(MailDomains::class)->shouldReceive('receivesMail')->andReturnUsing(function (string $d) use (&$asked, &$works) {
        $asked[] = $d;

        return $works || $d === 'good.example.org';
    });
    $this->artisan('leads:check-domains');
    $this->artisan('leads:check-domains');
    expect($asked)->toBe(['bad.example.org', 'good.example.org'])->and(Lead::query()->where('domain_check', 'no_mail')->count())->toBe(2);
    $this->actingAs($this->super)->get('/admin/leads?show=no_mail')->assertInertia(fn ($p) => $p->has('leads.data', 2));

    $works = true;
    $this->travel(8)->days();
    $this->artisan('leads:check-domains');
    expect(Lead::query()->where('domain_check', 'ok')->count())->toBe(3);
});

it('deletes leads after twelve months', function () {
    ($this->csv)("email\nold@example.org\n");
    $this->travel(13)->months();
    ($this->csv)("email\nrecent@example.org\n");
    $this->artisan('leads:purge');
    expect(Lead::query()->sole()->email)->toBe('recent@example.org')->and(LeadImport::query()->count())->toBe(1);
});

it('gives a member what we held, and never invites them again after they leave', function () {
    ($this->csv)("email,name\njoined@example.org,Test Joined\nfriend@example.org,Test Friend\n");
    $user = member(['email' => 'joined@example.org']);
    Lead::query()->where('email', 'friend@example.org')->update(['referrer_id' => $user->id]);
    $data = app(LeadsPersonalData::class);
    expect($data->export($user->id))->toMatchArray(['email' => 'joined@example.org', 'came_from' => 'Test contacts'])->and(json_encode($data->export($user->id)))->not->toContain('friend');

    $data->anonymise($user->id);
    $user->forceFill(['email' => 'deleted@example.invalid'])->save();
    expect(Lead::query()->sole())->email->toBe('friend@example.org')->referrer_id->toBeNull();
    ($this->csv)("email\njoined@example.org\n")->assertSessionHas('warning', '0 added, 1 must not be contacted.');
});

it('searches and filters the list', function () {
    ($this->csv)("email,name\nasha@one.example.org,Asha Test\nben@two.example.org,Ben Test\n");
    foreach (['q=asha' => 1, 'q=two.example' => 1, 'q=Test' => 2, 'q=%25' => 0, 'show=new' => 2, 'show=joined' => 0, 'import='.LeadImport::query()->sole()->ulid => 2] as $query => $count) {
        $this->get('/admin/leads?'.$query)->assertInertia(fn ($p) => $p->has('leads.data', $count));
    }
});

it('imports contacts of a business with the same founder, but nobody whose country or address is European', function () {
    $file = tempnam(sys_get_temp_dir(), 'leads');
    file_put_contents($file, "email,name,country,source\nasha@example.org,Asha,IN,user\nberlin@example.org,B,DE,user\nunknown@example.org,U,,user\nx@uni.example.fr,X,IN,user\nweb@example.org,W,IN,scraper\n");
    $run = fn (string $source = 'Test Press members', ?string $staff = null) => $this->artisan('leads:import-related', ['file' => $file, 'source' => $source, 'staff' => $staff ?? $this->super->email]);

    $run()->assertFailed(); // the privacy policy would not name the business
    settings()->set(['policy.founder_businesses' => 'Test Press']);
    $run('Scraped list')->assertFailed();
    $run(staff: staff('platform_admin')->email)->assertFailed();
    expect(Lead::query()->count())->toBe(0);

    $run()->assertSuccessful();
    expect(Lead::query()->orderBy('email')->pluck('country_code', 'email')->all())->toBe(['asha@example.org' => 'IN', 'unknown@example.org' => null])
        ->and(LeadImport::query()->sole()->only(['label', 'basis', 'counts']))->toEqual(['label' => 'Test Press members', 'basis' => 'related', 'counts' => ['added' => 2, 'europe' => 2, 'collected' => 1]]);
    $this->get('/privacy')->assertSee('one of our partner journals or publishers')->assertSee('/conflict-of-interest', false);
    $this->get('/conflict-of-interest')->assertSee('Test Press');
    unlink($file);
});

it('shows as many leads on a page as staff choose', function () {
    $import = LeadImport::query()->create(['label' => 'Many', 'method' => 'file', 'basis' => 'asked', 'counts' => []]);
    Lead::query()->insert(array_map(fn (int $i) => ['ulid' => (string) Str::ulid(), 'email' => "p{$i}@example.org", 'email_domain' => 'example.org', 'lead_import_id' => $import->id, 'status' => 'new', 'created_at' => now(), 'updated_at' => now()], range(1, 120)));
    $this->actingAs($this->super);

    $this->get('/admin/leads')->assertInertia(fn ($p) => $p->has('leads.data', 50)->where('sizes', [50, 100, 250, 500, 1000]));
    $this->get('/admin/leads?per_page=100')->assertInertia(fn ($p) => $p->has('leads.data', 100)->where('leads.next_page_url', fn (string $url) => str_contains($url, 'per_page=100')));
    $this->get('/admin/leads?per_page=1000')->assertInertia(fn ($p) => $p->has('leads.data', 120));
    $this->from('/admin/leads')->get('/admin/leads?per_page=5000')->assertSessionHasErrors('per_page');

    // Everyone on a long page can be chosen at once.
    $this->post('/admin/leads/remove', ['leads' => Lead::query()->pluck('ulid')->all()])->assertSessionHasNoErrors();
    expect(Lead::query()->count())->toBe(0);
});
