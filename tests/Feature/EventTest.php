<?php

namespace Tests\Feature;

use App\Models\event;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventTest extends TestCase
{
    use RefreshDatabase;

    private function makeEvent(int $creatorId, array $attributes = []): event
    {
        $event = new event;
        $event->forceFill(array_merge([
            'title' => 'Faculty meeting',
            'description' => 'Monthly meeting',
            'who' => 'All',
            'start' => '2030-01-10 09:00:00',
            'end' => '2030-01-10 11:00:00',
            'location' => 'Library',
            'idemp' => $creatorId,
        ], $attributes));
        $event->save();

        return $event;
    }

    public function test_admin_can_create_an_event(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAsAdmin($admin)->post('/savingevent', [
            'title' => 'Faculty meeting',
            'description' => 'Monthly meeting',
            'who' => 'All',
            'startdate' => '2030-01-10',
            'starttime' => '09:00',
            'enddate' => '2030-01-10',
            'endtime' => '11:00',
            'location' => 'Library',
        ])->assertRedirect('/event/eventmodify');

        $this->assertDatabaseHas('events', [
            'title' => 'Faculty meeting',
            'start' => '2030-01-10 09:00:00',
            'end' => '2030-01-10 11:00:00',
            'idemp' => $admin->idemp,
        ]);
    }

    public function test_updating_an_event_saves_new_dates(): void
    {
        $admin = $this->makeAdmin();
        $event = $this->makeEvent($admin->idemp);

        $this->actingAsAdmin($admin)->patch("/updateevent/{$event->id}", [
            'title' => 'Moved meeting',
            'description' => 'Monthly meeting',
            'who' => 'All',
            'startdate' => '2030-02-01',
            'starttime' => '13:00',
            'enddate' => '2030-02-01',
            'endtime' => '15:30',
            'location' => 'Gym',
        ])->assertRedirect('/event/eventmodify');

        $event->refresh();
        $this->assertSame('Moved meeting', $event->title);
        $this->assertSame('2030-02-01 13:00:00', (string) $event->start);
        $this->assertSame('2030-02-01 15:30:00', (string) $event->end);
    }

    public function test_admin_can_delete_an_event(): void
    {
        $admin = $this->makeAdmin();
        $event = $this->makeEvent($admin->idemp);

        $this->actingAsAdmin($admin)->delete("/deleteevent/{$event->id}")->assertRedirect('/event/eventmodify');

        $this->assertNull(event::find($event->id));
    }

    public function test_events_page_lists_upcoming_events_and_calendar(): void
    {
        $admin = $this->makeAdmin();
        $this->makeEvent($admin->idemp, ['title' => 'Science fair', 'start' => '2030-01-10 09:00:00', 'end' => '2030-01-11 11:00:00']);
        $this->makeEvent($admin->idemp, ['title' => 'Old assembly', 'start' => '2020-01-10 09:00:00', 'end' => '2020-01-10 11:00:00']);

        $this->actingAsAdmin($admin)->get('/event')
            ->assertOk()
            ->assertSee('Science fair')
            ->assertDontSee('Old assembly');

        // Both days of a two-day event are marked on that month's calendar.
        $page = $this->get('/event?month=2030-01')->assertOk()->assertSee('January 2030')->getContent();
        $this->assertSame(2, substr_count($page, 'title="Science fair"'));
    }

    public function test_event_text_is_escaped(): void
    {
        $admin = $this->makeAdmin();
        $this->makeEvent($admin->idemp, ['title' => '<script>alert(1)</script>']);

        $this->actingAsAdmin($admin)->get('/event')->assertDontSee('<script>alert(1)</script>', false);
        $this->get('/event/eventmodify')->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_invalid_events_are_refused_with_messages(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAsAdmin($admin)->from('/event/eventmodify')->post('/savingevent', [
            'title' => '',
            'description' => 'x',
            'who' => 'Everyone',
            'startdate' => '2030-01-10',
            'starttime' => '09:00',
            'enddate' => '2030-01-10',
            'endtime' => '11:00',
            'location' => 'Library',
        ])->assertRedirect('/event/eventmodify')->assertSessionHasErrorsIn('addEvent', ['title', 'who']);

        $this->post('/savingevent', [
            'title' => 'Backwards',
            'description' => 'x',
            'who' => 'All',
            'startdate' => '2030-01-10',
            'starttime' => '11:00',
            'enddate' => '2030-01-10',
            'endtime' => '09:00',
            'location' => 'Library',
        ])->assertSessionHasErrorsIn('addEvent', ['endtime']);

        $this->assertSame(0, event::count());
    }
}
