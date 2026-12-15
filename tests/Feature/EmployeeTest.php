<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Support\PhotoStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeeTest extends TestCase
{
    use RefreshDatabase;

    private function employeeData(array $overrides = []): array
    {
        return array_merge([
            'id' => '2000001',
            'firstname' => 'Maria',
            'middlename' => '',
            'lastname' => 'Santos',
            'age' => '29',
            'position' => 'Master Teacher I',
            'birthday' => '1996-04-12',
            'startdate' => '2021-06-01',
            'email' => 'maria.santos@smnhs.test',
            'phone' => '09181234567',
        ], $overrides);
    }

    public function test_admin_can_add_an_employee(): void
    {
        $this->actingAsAdmin()->post('/acceptMember', $this->employeeData())->assertRedirect('/employee');

        $this->assertDatabaseHas('employees', ['id' => 2000001, 'lastname' => 'Santos', 'phone' => '09181234567']);
    }

    public function test_admin_can_update_an_employee(): void
    {
        $employee = $this->makeEmployee();

        $this->actingAsAdmin()->from('/employee')
            ->patch("/update/{$employee->id}", $this->employeeData(['id' => $employee->id, 'lastname' => 'Reyes']))
            ->assertRedirect('/employee');

        $this->assertSame('Reyes', $employee->fresh()->lastname);
    }

    public function test_admin_can_delete_an_employee_added_by_mistake(): void
    {
        $employee = $this->makeEmployee();

        $this->actingAsAdmin()->from('/employee')->delete("/delete/{$employee->id}")->assertRedirect('/employee');

        $this->assertNull(Employee::find($employee->id));
        $this->assertTrue(AuditLog::where('action', 'employee.deleted')->exists());
    }

    public function test_employees_with_records_are_deactivated_not_deleted(): void
    {
        $employee = $this->makeEmployee();
        Attendance::create(['idemp' => $employee->id, 'date' => '2030-01-07', 'amin' => '2030-01-07 07:30:00']);
        $this->actingAsAdmin();

        $this->from('/employee')->delete("/delete/{$employee->id}")->assertRedirect('/employee')->assertSessionHasErrors('employee');
        $this->assertNotNull(Employee::find($employee->id));

        $this->post("/employee/{$employee->id}/deactivate")->assertRedirect('/employee');
        $employee->refresh();
        $this->assertFalse((bool) $employee->active);
        $this->assertNotNull($employee->deactivated_at);
        $listed = fn ($response) => $response->viewData('employees')->pluck('id')->contains($employee->id);
        $this->assertFalse($listed($this->get('/employee')));
        $this->assertTrue($listed($this->get('/employee?show=inactive')));
        $this->assertSame(1, Attendance::where('idemp', $employee->id)->count());

        $this->post("/employee/{$employee->id}/reactivate")->assertRedirect('/employee?show=inactive');
        $this->assertTrue((bool) $employee->fresh()->active);
        $this->assertSame(2, AuditLog::whereIn('action', ['employee.deactivated', 'employee.reactivated'])->count());
    }

    public function test_updates_are_recorded_in_the_history(): void
    {
        $employee = $this->makeEmployee(['lastname' => 'Cruz']);

        $this->actingAsAdmin()->from('/employee')
            ->patch("/update/{$employee->id}", $this->employeeData(['id' => $employee->id, 'lastname' => 'Reyes']));

        $log = AuditLog::where('action', 'employee.updated')->firstOrFail();
        $this->assertSame(['from' => 'Cruz', 'to' => 'Reyes'], $log->changes['lastname']);
    }

    public function test_timekeepers_can_view_but_not_change_employees(): void
    {
        $employee = $this->makeEmployee();
        $this->actingAs($this->makeTimekeeper());

        $this->get('/employee')->assertOk()->assertSee($employee->lastname);
        $this->post('/acceptMember', $this->employeeData())->assertForbidden();
        $this->patch("/update/{$employee->id}", $this->employeeData(['id' => $employee->id]))->assertForbidden();
        $this->post("/employee/{$employee->id}/deactivate")->assertForbidden();
        $this->post("/employee/{$employee->id}/replace-card")->assertForbidden();
    }

    public function test_updating_or_deleting_a_missing_employee_is_not_found(): void
    {
        $this->actingAsAdmin();

        $this->patch('/update/9999999', $this->employeeData())->assertNotFound();
        $this->delete('/delete/9999999')->assertNotFound();
    }

    public function test_qr_cards_show_one_code_per_employee(): void
    {
        $this->makeEmployee();
        $this->makeEmployee();

        // The signed-in admin is an employee too, so three cards.
        $response = $this->actingAsAdmin()->get('/employee/qrcards')->assertOk();
        $this->assertSame(3, substr_count($response->getContent(), '<svg'));
    }

    public function test_invalid_employee_is_refused_with_messages(): void
    {
        $existing = $this->makeEmployee();

        $this->actingAsAdmin()->from('/employee')->post('/acceptMember', $this->employeeData([
            'id' => $existing->id,          // already used
            'email' => $existing->email,    // already used
            'phone' => '12345',             // not 11 digits
            'position' => 'Principal',      // not a listed position
            'age' => '12',
        ]))->assertRedirect('/employee')
            ->assertSessionHasErrorsIn('addEmployee', ['id', 'email', 'phone', 'position', 'age']);

        $this->assertSame(2, Employee::count()); // the existing one and the signed-in admin
    }

    public function test_editing_keeps_own_id_and_email_valid(): void
    {
        $employee = $this->makeEmployee();

        $this->actingAsAdmin()->patch("/update/{$employee->id}", $this->employeeData([
            'id' => $employee->id,
            'email' => $employee->email,
            'firstname' => 'Changed',
        ]))->assertSessionHasNoErrors();

        $this->assertSame('Changed', $employee->fresh()->firstname);
    }

    public function test_photo_is_stored_replaced_and_removed(): void
    {
        $photos = new class(null) extends PhotoStore {
            public array $stored = [];
            public array $deleted = [];
            public function store(UploadedFile $file): string { return $this->stored[] = 'https://res.cloudinary.com/demo/image/upload/v1/smnhs/employees/photo' . count($this->stored) . '.jpg'; }
            public function delete(?string $image): void { if ($image) $this->deleted[] = $image; }
        };
        $this->app->instance(PhotoStore::class, $photos);
        $this->actingAsAdmin();

        $this->post('/acceptMember', $this->employeeData(['image' => UploadedFile::fake()->image('a.png')]))->assertSessionHasNoErrors();
        $employee = Employee::find(2000001);
        $this->assertSame($photos->stored[0], $employee->image);
        $this->assertSame($photos->stored[0], $employee->photo_url);

        $this->patch('/update/2000001', $this->employeeData(['image' => UploadedFile::fake()->image('b.png')]))->assertSessionHasNoErrors();
        $this->assertSame($photos->stored[1], $employee->fresh()->image);
        $this->assertSame([$photos->stored[0]], $photos->deleted);

        $this->delete('/delete/2000001');
        $this->assertSame([$photos->stored[0], $photos->stored[1]], $photos->deleted);
    }
}
