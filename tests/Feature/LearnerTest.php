<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Holiday;
use App\Models\ScanLog;
use App\Models\Student;
use App\Models\StudentScan;
use App\Models\User;
use App\Notifications\Channels\WebPushChannel;
use App\Notifications\LearnerScanned;
use App\Support\StudentQr;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

class LearnerTest extends TestCase
{
    use RefreshDatabase;

    private static int $nextLrn = 100000000001;

    protected function setUp(): void
    {
        parent::setUp();
        // A Wednesday.
        Carbon::setTestNow('2030-04-10 07:10:00');
        Notification::fake();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeStudent(array $attributes = []): Student
    {
        $student = new Student;
        $student->forceFill(array_merge([
            'lrn' => (string) self::$nextLrn++,
            'firstname' => 'Ana',
            'lastname' => 'Reyes',
            'sex' => 'F',
            'grade_level' => 8,
            'section' => 'Rizal',
            'guardian_email' => 'parent@example.com',
        ], $attributes));
        $student->save();

        return $student;
    }

    private function makeParent(string $email = 'parent@example.com', array $attributes = []): User
    {
        $user = new User;
        $user->forceFill(array_merge([
            'username' => 'parent' . Str::random(6),
            'email' => $email,
            'password' => Hash::make('password123'),
            'role' => User::PARENT,
            'email_verified_at' => now(),
        ], $attributes));
        $user->save();

        return $user;
    }

    private function scan(string $token, string $code, array $extra = [])
    {
        return $this->withToken($token)->postJson('/api/scanner/scan', ['code' => $code, 'client_id' => (string) Str::uuid()] + $extra);
    }

    // ----- Records -----

    public function test_an_admin_adds_and_edits_a_learner(): void
    {
        $adviser = $this->makeEmployee(['firstname' => 'Lorna', 'lastname' => 'Santos']);
        $this->actingAsAdmin();

        $this->from('/students')->post('/students', [
            'lrn' => '123456789012', 'firstname' => 'Juan', 'lastname' => 'Cruz', 'sex' => 'M',
            'grade_level' => 7, 'section' => 'Mabini', 'adviser_idemp' => $adviser->id, 'guardian_email' => ' Mama@Example.com ',
        ])->assertRedirect('/students')->assertSessionHasNoErrors();

        $student = Student::where('lrn', '123456789012')->firstOrFail();
        $this->assertSame('mama@example.com', $student->guardian_email);
        $this->assertSame('Grade 7 · Mabini', $student->class_label);
        $this->get('/students')->assertOk()->assertSee('Cruz, Juan')->assertSee('Lorna Santos');

        // LRNs are 12 digits and unique.
        $this->from('/students')->post('/students', ['lrn' => '1234', 'firstname' => 'X', 'lastname' => 'Y', 'grade_level' => 7, 'section' => 'A'])->assertSessionHasErrors('lrn');
        $this->from('/students')->post('/students', ['lrn' => '123456789012', 'firstname' => 'X', 'lastname' => 'Y', 'grade_level' => 7, 'section' => 'A'])->assertSessionHasErrors('lrn');

        $this->patch("/students/{$student->id}", ['lrn' => '123456789012', 'firstname' => 'Juan', 'lastname' => 'Cruz', 'grade_level' => 8, 'section' => 'Mabini'])->assertSessionHasNoErrors();
        $this->assertSame(8, $student->fresh()->grade_level);
        $this->assertTrue(AuditLog::where('action', 'student.updated')->exists());
    }

    public function test_only_staff_see_learners_and_only_admins_change_them(): void
    {
        $student = $this->makeStudent();
        $this->actingAs($this->makeUser($this->makeEmployee()))->get('/students')->assertForbidden();
        $this->actingAs($this->makeTimekeeper())->get('/students')->assertOk()->assertSee('Reyes, Ana');
        $this->post("/students/{$student->id}/deactivate")->assertForbidden();
        $this->get('/students/qrcards')->assertForbidden();
    }

    public function test_a_class_list_is_imported_from_a_spreadsheet(): void
    {
        $adviser = $this->makeEmployee();
        $existing = $this->makeStudent(['lrn' => '111111111111', 'firstname' => 'Old']);
        $this->actingAsAdmin();

        $csv = "\xEF\xBB\xBFlrn,lastname,firstname,middlename,sex,grade_level,section,adviser_employee_id,email,guardian_name,guardian_email,guardian_phone\n"
            . "111111111111,Reyes,Ana,,F,8,Rizal,{$adviser->id},,Maria Reyes,maria@example.com,0917\n"
            . "222222222222,Lopez,Ben,Cruz,male,8,Rizal,,ben@example.com,,,\n"
            . ",,,,,,,,,,,\n";
        $this->from('/students')->post('/students/import', ['file' => UploadedFile::fake()->createWithContent('class.csv', $csv)])
            ->assertRedirect('/students')->assertSessionHasNoErrors()->assertSessionHas('message', 'Imported: 1 added, 1 updated.');

        $this->assertSame('Ana', $existing->fresh()->firstname);
        $this->assertSame($adviser->id, $existing->fresh()->adviser_idemp);
        $ben = Student::where('lrn', '222222222222')->firstOrFail();
        $this->assertSame(['M', 'ben@example.com'], [$ben->sex, $ben->email]);

        // One bad row: nothing is saved, and the line is named.
        $bad = "lrn,lastname,firstname,grade_level,section,adviser_employee_id\n333333333333,Tan,Carl,9,Luna,\n1.23457E+11,Sy,Dan,9,Luna,9999999\n";
        $this->from('/students')->post('/students/import', ['file' => UploadedFile::fake()->createWithContent('bad.csv', $bad)])->assertSessionHasErrors('import');
        $errors = session('errors')->get('import');
        $this->assertStringContainsString('Line 3', implode(' ', $errors));
        $this->assertStringContainsString('No employee has ID 9999999', implode(' ', $errors));
        $this->assertFalse(Student::where('lrn', '333333333333')->exists());

        $this->get('/students/template')->assertOk()->assertDownload('learners-template.csv');
    }

    // ----- Scanning -----

    public function test_gate_scans_alternate_arrival_and_departure_and_parents_are_notified(): void
    {
        $student = $this->makeStudent();
        $parent = $this->makeParent();
        $stranger = $this->makeParent('other@example.com');
        $token = $this->scannerToken();
        $card = StudentQr::payload($student);

        $this->scan($token, $card)->assertOk()
            ->assertJsonPath('status', 'recorded')->assertJsonPath('slot', 'in')->assertJsonPath('slot_label', 'Arrived')
            ->assertJsonPath('employee.name', 'Ana Reyes')->assertJsonPath('employee.position', 'Grade 8 · Rizal')
            ->assertJsonPath('employee.id', 'L' . $student->id)->assertJsonPath('can_undo', true);

        Notification::assertSentTo($parent, LearnerScanned::class, function (LearnerScanned $n) use ($parent) {
            $push = $n->toWebPush($parent);

            return $push['title'] === 'Ana arrived at school' && str_starts_with($push['body'], '7:10 AM today')
                && $n->via($parent) === [WebPushChannel::class];
        });
        Notification::assertNotSentTo($stranger, LearnerScanned::class);

        // Held in front of the camera again: ignored.
        $this->scan($token, $card)->assertOk()->assertJsonPath('status', 'duplicate');

        // Lunch: out and back in. Then home.
        foreach (['12:01' => ['out', 'Left'], '12:50' => ['in', 'Arrived'], '16:30' => ['out', 'Left']] as $time => [$slot, $label]) {
            Carbon::setTestNow("2030-04-10 $time:00");
            $this->scan($token, $card)->assertOk()->assertJsonPath('slot', $slot)->assertJsonPath('slot_label', $label);
        }
        $this->assertSame(['in', 'out', 'in', 'out'], StudentScan::orderBy('scanned_at')->pluck('direction')->all());
        Notification::assertSentToTimes($parent, LearnerScanned::class, 4);

        // Parents who asked for email get it too.
        $parent->forceFill(['notify_by_email' => true])->save();
        $this->assertSame([WebPushChannel::class, 'mail'], (new LearnerScanned($student, 1, 'out', now()))->via($parent->fresh()));

        // The scanner's list shows learners too.
        $this->withToken($token)->getJson('/api/scanner/today')->assertOk()
            ->assertJsonPath('entries.0.employee.name', 'Ana Reyes')->assertJsonPath('entries.0.slot_label', 'Left')
            ->assertJsonCount(4, 'entries');
    }

    public function test_a_saved_scan_that_arrives_late_is_put_in_order(): void
    {
        $student = $this->makeStudent();
        $token = $this->scannerToken();
        $card = StudentQr::payload($student);

        Carbon::setTestNow('2030-04-10 16:30:00');
        $this->scan($token, $card)->assertJsonPath('slot', 'in');

        // The morning arrival, saved on a phone that was offline, comes in afterwards.
        $this->scan($token, $card, ['scanned_at' => '2030-04-10T07:05:00+08:00'])->assertOk()->assertJsonPath('slot', 'in')->assertJsonPath('offline', true);
        $this->assertSame(['07:05' => 'in', '16:30' => 'out'], StudentScan::orderBy('scanned_at')->get()->mapWithKeys(fn ($s) => [$s->scanned_at->format('H:i') => $s->direction])->all());
    }

    public function test_replaced_forged_and_unenrolled_learner_cards_are_refused(): void
    {
        $student = $this->makeStudent();
        $token = $this->scannerToken();
        $oldCard = StudentQr::payload($student);

        $this->scan($token, 'SMNHSL1:' . $student->id . ':1:0000000000000000')->assertStatus(422)->assertJsonPath('status', 'invalid');
        $this->scan($token, str_replace('SMNHSL1', 'SMNHS2', $oldCard))->assertStatus(422)->assertJsonPath('status', 'invalid');

        $student->forceFill(['card_version' => 2])->save();
        $this->scan($token, $oldCard)->assertStatus(422)->assertJsonPath('status', 'replaced');
        $this->scan($token, StudentQr::payload($student->fresh()))->assertOk()->assertJsonPath('status', 'recorded');

        $student->forceFill(['active' => false])->save();
        Carbon::setTestNow('2030-04-10 12:00:00');
        $this->scan($token, StudentQr::payload($student->fresh()))->assertStatus(422)->assertJsonPath('status', 'inactive');
        $this->assertSame(1, StudentScan::count());
        $this->assertSame($student->id, ScanLog::where('status', 'inactive')->value('student_id'));
    }

    public function test_an_accidental_scan_is_undone_and_parents_get_a_correction(): void
    {
        $student = $this->makeStudent();
        $parent = $this->makeParent();
        $token = $this->scannerToken();

        $scanId = $this->scan($token, StudentQr::payload($student))->json('scan_id');
        $this->withToken($token)->postJson("/api/scanner/scans/$scanId/undo")->assertOk()->assertJsonPath('message', 'Arrived removed.');

        $this->assertSame(0, StudentScan::count());
        Notification::assertSentTo($parent, LearnerScanned::class, fn (LearnerScanned $n) => $n->toWebPush($parent)['title'] === 'Correction for Ana'
            && str_contains($n->toWebPush($parent)['body'], 'was a mistake'));
        $this->withToken($token)->postJson("/api/scanner/scans/$scanId/undo")->assertStatus(422);
    }

    // ----- Accounts -----

    public function test_learners_and_parents_register_with_the_emails_on_the_learner_record(): void
    {
        $student = $this->makeStudent(['email' => 'ana@example.com']);
        $this->makeStudent(['firstname' => 'Ben', 'guardian_email' => 'parent@example.com']);

        $this->from('/signup')->post('/signup', ['email' => 'ana@example.com'])->assertSessionHas('status');
        $this->from('/signup')->post('/signup', ['email' => 'Parent@Example.com'])->assertSessionHas('status');
        Notification::assertSentOnDemandTimes(\App\Notifications\SetUpAccount::class, 2);

        $learnerUrl = \Illuminate\Support\Facades\URL::temporarySignedRoute('signup.learner', now()->addHour(), ['student' => $student->id]);
        $this->get($learnerUrl)->assertOk()->assertSee('ana@example.com');
        $this->post($learnerUrl, ['username' => 'ana', 'password' => 'password123', 'password_confirmation' => 'password123'])->assertRedirect('/my/attendance');
        $learner = User::findOrFail('ana');
        $this->assertSame([User::STUDENT, $student->id], [$learner->role, $learner->student_id]);
        $this->get('/my/attendance')->assertOk()->assertSee('Ana Reyes');
        $this->get('/my/dtr')->assertForbidden();
        $this->get('/family')->assertForbidden();
        $this->get('/')->assertForbidden();
        $this->post('/logout');

        $parentUrl = \Illuminate\Support\Facades\URL::temporarySignedRoute('signup.parent', now()->addHour(), ['email' => 'parent@example.com']);
        $this->post($parentUrl, ['username' => 'mama', 'password' => 'password123', 'password_confirmation' => 'password123'])->assertRedirect('/family');
        $this->get('/family')->assertOk()->assertSee('Ana Reyes')->assertSee('Ben Reyes');
        $this->get('/my/attendance')->assertForbidden();
        // A second link can't make a second login.
        $this->post('/logout');
        $this->get($parentUrl)->assertRedirect('/login');

        // A tampered email in the link is refused.
        $this->get(str_replace('parent%40example.com', 'other%40example.com', $parentUrl))->assertForbidden();
    }

    public function test_a_parent_sees_only_their_own_children_and_loses_access_when_none_are_enrolled(): void
    {
        $mine = $this->makeStudent();
        $other = $this->makeStudent(['firstname' => 'Zed', 'guardian_email' => 'someone@example.com']);
        $parent = $this->makeParent();

        $this->actingAs($parent)->get('/family?child=' . $other->id)->assertOk()->assertSee('Ana Reyes')->assertDontSee('Zed');
        $this->get('/learners/attendance')->assertForbidden();
        $this->get('/students')->assertForbidden();

        $mine->forceFill(['active' => false])->save();
        $this->get('/family')->assertRedirect('/login');
        $this->post('/login', ['email' => 'parent@example.com', 'password' => 'password123'])->assertSessionHasErrors('email');
    }

    public function test_an_employee_who_is_also_a_parent_sees_their_children(): void
    {
        $employee = $this->makeEmployee(['email' => 'teacher@example.com']);
        $this->makeStudent(['guardian_email' => 'teacher@example.com']);

        $this->actingAs($this->makeUser($employee))->get('/family')->assertOk()->assertSee('Ana Reyes');
        $this->get('/my/dtr')->assertOk()->assertSee('My children');
    }

    public function test_learner_and_parent_roles_cannot_be_raised_to_staff(): void
    {
        $this->makeStudent();
        $parent = $this->makeParent();

        $this->actingAsAdmin()->patch("/users/{$parent->username}", ['role' => User::ADMIN, 'enabled' => 1])->assertSessionHasErrors('role');
        $this->assertSame(User::PARENT, $parent->fresh()->role);
        $this->get('/users')->assertOk()->assertSee('Parent of Ana');
    }

    // ----- Reports -----

    public function test_the_month_counts_present_tardy_and_absent_and_exports_sf2(): void
    {
        $adviser = $this->makeEmployee();
        $ana = $this->makeStudent(['adviser_idemp' => $adviser->id]);
        $ben = $this->makeStudent(['firstname' => 'Ben', 'lastname' => 'Abad', 'sex' => 'M', 'adviser_idemp' => $adviser->id]);
        $this->makeStudent(['firstname' => 'Cy', 'section' => 'Luna']);
        Holiday::create(['date' => '2030-04-09', 'name' => 'Araw ng Kagitingan']);
        $token = $this->scannerToken();

        // April 2030: Mon 1 – Wed 10 so far. Ana: on time on the 1st, late on the 2nd. Ben: today only.
        foreach (['2030-04-01 07:20:00', '2030-04-02 07:45:00'] as $time) {
            Carbon::setTestNow($time);
            $this->scan($token, StudentQr::payload($ana))->assertJsonPath('status', 'recorded');
        }
        Carbon::setTestNow('2030-04-10 07:25:00');
        $this->scan($token, StudentQr::payload($ben))->assertJsonPath('status', 'recorded');

        // School days before today: 1–5, 8 (9th is a holiday) = 6. Ana present 2 (1 late) → 4 absent; Ben 6 absent.
        $this->actingAs($this->makeUser($adviser))->get('/learners/attendance')->assertOk()
            ->assertSee('Grade 8 · Rizal')->assertSee('Reyes, Ana')->assertSee('Abad, Ben')->assertDontSee('Reyes, Cy')
            ->assertSee('aria-label="Absent"', false);
        $this->get('/learners/attendance?grade=8&section=Luna')->assertForbidden();

        $csv = $this->get('/learners/attendance/export?grade=8&section=Rizal&month=2030-04')->assertOk()->streamedContent();
        $this->assertStringContainsString('SF2', $csv);
        $lines = array_map('str_getcsv', explode("\n", trim(str_replace("\xEF\xBB\xBF", '', $csv))));
        $header = $lines[6];
        $this->assertSame(['LRN', 'Name', 'Sex', '1 Mon', '2 Tue'], array_slice($header, 0, 5));
        $this->assertNotContains('9 Tue', $header);
        $this->assertSame('MALE', $lines[7][0]);
        $benRow = $lines[8];
        $anaRow = $lines[11];
        $this->assertSame(['Abad, Ben', '6', '0'], [$benRow[1], $benRow[count($benRow) - 2], $benRow[count($benRow) - 1]]);
        $this->assertSame(['Reyes, Ana', '', 'T', '4', '1'], [$anaRow[1], $anaRow[3], $anaRow[4], $anaRow[count($anaRow) - 2], $anaRow[count($anaRow) - 1]]);
    }

    public function test_a_learner_sees_their_month(): void
    {
        $student = $this->makeStudent(['email' => 'ana@example.com']);
        $user = $this->makeParent('ana@example.com', ['role' => User::STUDENT, 'student_id' => $student->id]);
        $this->scan($this->scannerToken(), StudentQr::payload($student));

        $this->actingAs($user)->get('/my/attendance')->assertOk()->assertSee('In school')->assertSee('In 7:10 AM')
            ->assertSeeInOrder(['1', 'days present', '0', 'late', '7', 'absent'])->assertDontSee('My DTR');
    }

    public function test_old_gate_scans_and_long_gone_learners_are_pruned(): void
    {
        $gone = $this->makeStudent(['email' => 'gone@example.com']);
        $current = $this->makeStudent(['firstname' => 'Stays']);
        $login = $this->makeParent('gone@example.com', ['role' => User::STUDENT, 'student_id' => $gone->id]);
        StudentScan::create(['student_id' => $gone->id, 'date' => '2020-03-02', 'scanned_at' => '2020-03-02 07:00:00', 'direction' => 'in']);
        StudentScan::create(['student_id' => $current->id, 'date' => '2030-04-01', 'scanned_at' => '2030-04-01 07:00:00', 'direction' => 'in']);
        $gone->forceFill(['active' => false, 'deactivated_at' => '2021-06-01 00:00:00'])->save();

        $this->artisan('records:prune', ['--before' => '2025-01-01', '--force' => true])->assertSuccessful();

        $this->assertFalse(Student::whereKey($gone->id)->exists());
        $this->assertFalse(User::whereKey($login->username)->exists());
        $this->assertSame([$current->id], StudentScan::pluck('student_id')->all());
        $this->assertTrue(Student::whereKey($current->id)->exists());
    }
}
