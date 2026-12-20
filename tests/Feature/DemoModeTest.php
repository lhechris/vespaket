<?php

namespace Tests\Feature;

use App\Livewire\Demo;
use App\Models\Licensee;
use App\Models\Member;
use App\Models\Team;
use App\Models\User;
use App\Notifications\userNotification;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Tests\TestCase;

class DemoModeTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_demo_seeder_creates_players_for_all_teams(): void
    {
        config(['app.demo' => true]);

        (new DemoSeeder)->run();

        $this->assertDatabaseCount('licensees', 120);
        $this->assertDatabaseCount('users', 120);
        $this->assertDatabaseCount('members', 100);
        $this->assertDatabaseCount('cmembers', 20);
        $this->assertDatabaseCount('teams', 10);
        $this->assertSame(20, User::query()->where('role', User::ROLE_PLAYER)->count());
        $this->assertSame(100, User::query()->where('role', User::ROLE_PARENT)->count());
        $this->assertDatabaseMissing('users', ['email' => DemoSeeder::USER_EMAIL]);

        foreach (DemoSeeder::TEAM_NAMES as $name) {
            $team = Team::query()->where('name', $name)->firstOrFail();

            $this->assertSame(10, $team->players()->count());
        }

        $this->assertDatabaseCount('games', 0);
        $this->assertDatabaseCount('trainings', 1);
        $this->assertDatabaseCount('events', 1);
    }

    public function test_demo_seeder_is_idempotent(): void
    {
        Carbon::setTestNow('2026-11-30 12:00:00');
        (new DemoSeeder)->run();
        Carbon::setTestNow('2026-12-01 12:00:00');
        (new DemoSeeder)->run();

        $this->assertDatabaseCount('teams', 10);
        $this->assertDatabaseCount('licensees', 120);
        $this->assertDatabaseCount('users', 120);
        $this->assertDatabaseCount('members', 100);
        $this->assertDatabaseCount('cmembers', 20);
        $this->assertDatabaseCount('games', 0);
        $this->assertDatabaseCount('trainings', 1);
        $this->assertDatabaseCount('events', 1);
    }

    public function test_database_seeder_uses_synthetic_data_in_demo_mode(): void
    {
        config(['app.demo' => true]);

        (new DatabaseSeeder)->run();
        (new DatabaseSeeder)->run();

        $this->assertDatabaseMissing('users', ['email' => DemoSeeder::USER_EMAIL]);
        $this->assertDatabaseCount('licensees', 120);
        $this->assertDatabaseCount('users', 120);
        $this->assertDatabaseCount('members', 100);
        $this->assertDatabaseCount('cmembers', 20);
        $this->assertDatabaseCount('championships', 10);
        $this->assertDatabaseCount('teams', 10);
        $this->assertDatabaseCount('championship_games', 450);
        $this->assertDatabaseCount('games', 90);
        $this->assertDatabaseCount('game_member', 900);
    }

    public function test_demo_page_only_offers_teams_without_an_owner_or_coach_member(): void
    {
        config(['app.demo' => true]);

        foreach (DemoSeeder::TEAM_NAMES as $name) {
            Team::factory()->create(['name' => $name]);
        }

        $owner = User::factory()->create(['role' => User::ROLE_COACH]);
        $ownedTeam = Team::query()->where('name', 'U11M1')->firstOrFail();
        $ownedTeam->update(['owner_id' => $owner->id]);
        $ownedTeam->owners()->attach($owner->id);

        $coachedTeam = Team::query()->where('name', 'SG1')->firstOrFail();
        $coachLicensee = Licensee::query()->create([
            'name' => 'Coach',
            'firstname' => 'Test',
            'licence' => 'TEST-COACH',
        ]);
        $coachedTeam->members()->create([
            'type' => Member::TYPE_COACH,
            'licensee_id' => $coachLicensee->id,
        ]);

        Livewire::test(Demo::class)
            ->assertSee('U11F1')
            ->assertDontSee('U11M1')
            ->assertDontSee('SG1');
    }

    public function test_enter_creates_a_coach_and_assigns_the_selected_team(): void
    {
        config(['app.demo' => true]);
        $team = Team::factory()->create(['name' => 'U13F2']);

        Livewire::test(Demo::class)
            ->set('teamId', $team->id)
            ->call('enter')
            ->assertRedirect(route('dashboard'));

        $coach = User::query()->where('role', User::ROLE_COACH)->sole();

        $this->assertAuthenticatedAs($coach);
        $this->assertDatabaseHas('teams', [
            'id' => $team->id,
            'owner_id' => $coach->id,
        ]);
        $this->assertDatabaseHas('team_owner', [
            'team_id' => $team->id,
            'user_id' => $coach->id,
        ]);
    }

    public function test_demo_logout_deletes_the_user_and_releases_the_owned_team(): void
    {
        config(['app.demo' => true]);
        $user = User::factory()->create(['role' => User::ROLE_COACH]);
        $licensee = Licensee::create([
            'name' => 'Coach',
            'firstname' => 'Demo',
            'licence' => 'DEMO-COACH',
        ]);
        $user->licensees()->attach($licensee);
        $member = Member::create([
            'licensee_id' => $licensee->id,
            'type' => Member::TYPE_COACH,
        ]);

        $otherUser = User::factory()->create();
        $sharedLicensee = Licensee::create([
            'name' => 'Shared',
            'firstname' => 'Demo',
        ]);
        $user->licensees()->attach($sharedLicensee);
        $otherUser->licensees()->attach($sharedLicensee);
        $sharedMember = Member::create([
            'licensee_id' => $sharedLicensee->id,
            'type' => Member::TYPE_PLAYER,
        ]);

        $team = Team::factory()->create(['owner_id' => $user->id]);
        $team->owners()->attach($user);

        $this->actingAs($user);
        $this->assertAuthenticatedAs($user);
        $this->assertTrue(config('app.demo'));

        Volt::test('layout.navigation')
            ->call('logout')
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertDatabaseHas('teams', [
            'id' => $team->id,
            'owner_id' => null,
        ]);
        $this->assertDatabaseMissing('team_owner', [
            'team_id' => $team->id,
            'user_id' => $user->id,
        ]);
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('members', ['id' => $member->id]);
        $this->assertDatabaseHas('members', ['id' => $sharedMember->id]);
    }

    public function test_logout_does_not_delete_the_user_outside_demo_mode(): void
    {
        config(['app.demo' => false]);
        $user = User::factory()->create(['role' => User::ROLE_COACH]);
        $team = Team::factory()->create(['owner_id' => $user->id]);
        $team->owners()->attach($user);

        $this->actingAs($user);

        Volt::test('layout.navigation')
            ->call('logout')
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertDatabaseHas('teams', [
            'id' => $team->id,
            'owner_id' => $user->id,
        ]);
        $this->assertDatabaseHas('team_owner', [
            'team_id' => $team->id,
            'user_id' => $user->id,
        ]);
    }

    public function test_enter_rejects_a_team_that_was_taken_after_the_page_loaded(): void
    {
        config(['app.demo' => true]);
        $team = Team::factory()->create(['name' => 'U13F2']);
        $component = Livewire::test(Demo::class)->set('teamId', $team->id);

        $existingCoach = User::factory()->create(['role' => User::ROLE_COACH]);
        $team->update(['owner_id' => $existingCoach->id]);
        $team->owners()->attach($existingCoach->id);

        $component->call('enter')->assertHasErrors(['teamId']);

        $this->assertSame(1, User::query()->where('role', User::ROLE_COACH)->count());
    }

    public function test_demo_page_and_google_authentication_follow_demo_mode(): void
    {
        config(['app.demo' => false]);

        $this->get('/demo')->assertNotFound();

        config(['app.demo' => true]);
        $this->get('/demo')->assertOk()->assertSee('teamId');
        $this->get('/auth/google')->assertNotFound();
        $this->get('/auth/google/callback')->assertNotFound();
    }

    public function test_notifications_are_not_sent_in_demo_mode(): void
    {
        config(['app.demo' => true]);
        Notification::fake();

        $user = User::factory()->create();
        $user->notify(new userNotification);

        Notification::assertNothingSent();
    }
}
