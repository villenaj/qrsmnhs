<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\DtrSignoff;
use App\Models\Leave;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Notifications\LeaveRequestDecided;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class LeaveRequestTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2030-04-10 09:00:00');
        Notification::fake();
    }

    private function request(array $overrides = []): array
    {
        return array_merge(['type' => 'Official business', 'start_date' => '2030-04-15', 'end_date' => '2030-04-16', 'reason' => 'Division seminar'], $overrides);
    }

    public function test_an_employee_requests_and_a_timekeeper_approves(): void
    {
        $employee = $this->makeEmployee(['firstname' => 'Liza', 'lastname' => 'Garcia']);
        $this->actingAs($this->makeUser($employee));

        $this->post('/my/leave-requests', $this->request())->assertRedirect(route('my.dtr', ['month' => '2030-04']));
        $this->get('/my/dtr')->assertSee('Division seminar')->assertSee('Waiting');
        $leaveRequest = LeaveRequest::firstOrFail();
        $this->assertTrue($leaveRequest->isPending());

        $timekeeper = $this->makeTimekeeper();
        $this->actingAs($timekeeper)->get('/leave-requests')->assertOk()->assertSee('Garcia')->assertSee('Division seminar');
        $this->get('/')->assertSee('Leave requests')->assertSee('1<span class="visually-hidden"> waiting', false);

        $this->from('/leave-requests')->post("/leave-requests/{$leaveRequest->id}/approve")->assertRedirect('/leave-requests');

        $leaveRequest->refresh();
        $this->assertSame(LeaveRequest::APPROVED, $leaveRequest->status);
        $this->assertSame($timekeeper->username, $leaveRequest->decided_by);
        $leave = Leave::findOrFail($leaveRequest->leave_id);
        $this->assertSame(['Official business', '2030-04-15', '2030-04-16'], [$leave->type, $leave->start_date->toDateString(), $leave->end_date->toDateString()]);
        Notification::assertSentTo($employee, LeaveRequestDecided::class);
        $this->assertTrue(AuditLog::where('action', 'leave_request.approved')->exists());

        // Decided once only.
        $this->post("/leave-requests/{$leaveRequest->id}/approve")->assertSessionHasErrors('request');
        $this->assertSame(1, Leave::count());
    }

    public function test_rejecting_needs_a_reason_and_tells_the_employee(): void
    {
        $employee = $this->makeEmployee();
        $leaveRequest = LeaveRequest::create($this->request() + ['idemp' => $employee->id]);
        $this->actingAs($this->makeTimekeeper());

        $this->post("/leave-requests/{$leaveRequest->id}/reject")->assertSessionHasErrors('note');
        $this->post("/leave-requests/{$leaveRequest->id}/reject", ['note' => 'No travel order received'])->assertSessionHasNoErrors();

        $this->assertSame(LeaveRequest::REJECTED, $leaveRequest->fresh()->status);
        $this->assertSame(0, Leave::count());
        Notification::assertSentTo($employee, LeaveRequestDecided::class);
        $this->actingAs($this->makeUser($employee))->get('/my/dtr?month=2030-04')->assertSee('No travel order received')->assertSee('Not approved');
    }

    public function test_nobody_decides_their_own_request(): void
    {
        $mine = $this->makeEmployee();
        $leaveRequest = LeaveRequest::create($this->request() + ['idemp' => $mine->id]);
        $this->actingAs($this->makeUser($mine, User::TIMEKEEPER));

        $this->get('/leave-requests')->assertSee('Your own request');
        $this->post("/leave-requests/{$leaveRequest->id}/approve")->assertSessionHasErrors('request');
        $this->assertTrue($leaveRequest->fresh()->isPending());
    }

    public function test_employees_can_cancel_their_own_waiting_requests_only(): void
    {
        $employee = $this->makeEmployee();
        $other = $this->makeEmployee();
        $mine = LeaveRequest::create($this->request() + ['idemp' => $employee->id]);
        $theirs = LeaveRequest::create($this->request() + ['idemp' => $other->id]);
        $this->actingAs($this->makeUser($employee));

        $this->post("/my/leave-requests/{$theirs->id}/cancel")->assertNotFound();
        $this->post("/my/leave-requests/{$mine->id}/cancel")->assertSessionHasNoErrors();
        $this->assertSame(LeaveRequest::CANCELLED, $mine->fresh()->status);
        $this->post("/my/leave-requests/{$mine->id}/cancel")->assertSessionHasErrors('request');

        // Employees can't see or decide others' requests.
        $this->get('/leave-requests')->assertForbidden();
        $this->post("/leave-requests/{$theirs->id}/approve")->assertForbidden();
    }

    public function test_requests_are_checked(): void
    {
        $employee = $this->makeEmployee();
        DtrSignoff::create(['idemp' => $employee->id, 'month' => '2030-03', 'verified_by' => 'tk', 'verified_at' => now()]);
        $this->actingAs($this->makeUser($employee));

        $this->post('/my/leave-requests', $this->request(['reason' => '']))->assertSessionHasErrorsIn('leaveRequest', 'reason');
        $this->post('/my/leave-requests', $this->request(['half' => 'am']))->assertSessionHasErrorsIn('leaveRequest', 'half');
        $this->post('/my/leave-requests', $this->request(['start_date' => '2030-03-20', 'end_date' => '2030-03-20']))->assertSessionHasErrorsIn('leaveRequest', 'start_date');
        $this->post('/my/leave-requests', $this->request(['start_date' => '2032-01-01', 'end_date' => '2032-01-01']))->assertSessionHasErrorsIn('leaveRequest', 'start_date');
        $this->assertSame(0, LeaveRequest::count());
    }
}
