<?php

namespace Tests\Feature;

use App\Models\Team;
use App\Models\User;
use Database\Seeders\ChampionshipSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DemoClubChampionshipMenuTest extends TestCase
{
    use RefreshDatabase;

    private bool $originalDemoMode;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalDemoMode = config('app.demo');
    }

    protected function tearDown(): void
    {
        config(['app.demo' => $this->originalDemoMode]);

        parent::tearDown();
    }

    public function test_demo_club_menu_lists_championship_categories(): void
    {
        config(['app.demo' => true]);
        (new DemoSeeder)->run();
        (new ChampionshipSeeder)->run();

        $user = User::query()->where('email', 'demo-player-001@example.com')->firstOrFail();
        $team = Team::query()->where('name', 'U11M1')->firstOrFail();

        $component = Livewire::actingAs($user)->test('layout.navigation');

        foreach (DemoSeeder::TEAM_NAMES as $name) {
            $component->assertSee($name);
        }

        $component->assertSee(route('championship.show', ['team' => $team->id]));
    }

    public function test_club_menu_link_opens_the_team_championship(): void
    {
        config(['app.demo' => true]);
        (new DemoSeeder)->run();
        (new ChampionshipSeeder)->run();

        $user = User::query()->where('email', 'demo-player-001@example.com')->firstOrFail();
        $team = Team::query()->where('name', 'U11M1')->firstOrFail();

        $this->actingAs($user)
            ->get(route('championship.show', ['team' => $team->id]))
            ->assertOk()
            ->assertSee('Championnat départemental U11M1');
    }
}
