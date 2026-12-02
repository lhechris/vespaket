<?php

namespace Tests\Feature;

use App\Models\Championship;
use App\Models\ChampionshipGames;
use App\Models\ChampionshipStandingEntries;
use App\Models\Team;
use Carbon\Carbon;
use Database\Seeders\ChampionshipSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChampionshipSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_it_seeds_a_demo_championship_with_teams_games_and_standings(): void
    {
        Carbon::setTestNow('2026-11-02 12:00:00');

        (new ChampionshipSeeder)->run();

        $team = Team::query()->where('name', 'U13F2')->firstOrFail();
        $championship = Championship::query()->where('category', 'U13F2')->sole();

        $this->assertSame('Championnat départemental U13F2', $championship->name);
        $this->assertSame(10, Championship::query()->count());
        $this->assertSame(
            ['U11M1', 'U11F1', 'U13M1', 'U13F1', 'U13F2', 'U15M1', 'U15F1', 'U18M1', 'U18F1', 'SG1'],
            Championship::query()->orderBy('id')->pluck('category')->all()
        );
        $this->assertSame(10, $championship->teams()->count());
        $this->assertSame(9, $championship->gamedays()->count());
        $this->assertSame(45, $championship->gamedays()->withCount('games')->get()->sum('games_count'));
        $this->assertSame(450, ChampionshipGames::query()->count());
        $this->assertSame(200, ChampionshipGames::query()->where('status', 'completed')->count());
        $this->assertSame(250, ChampionshipGames::query()->where('status', 'scheduled')->count());
        $this->assertSame(100, ChampionshipStandingEntries::query()->count());
        $this->assertSame(1, $championship->teams()->where('team_id', $team->id)->count());
        $this->assertDatabaseCount('teams', 10);
        $this->assertSame(
            [
                'U13F2',
                'Basket Club du Val U13F2',
                'AS des Coteaux U13F2',
                'Étoile Sportive U13F2',
                'Union Basket U13F2',
                'Stade Municipal U13F2',
                'Basket de la Plaine U13F2',
                'Olympique Basket U13F2',
                'Sporting Club U13F2',
                'Entente Basket U13F2',
            ],
            $championship->teams()->orderBy('id')->pluck('name')->all()
        );

        $playedGames = ChampionshipGames::query()
            ->whereIn('matchday_id', $championship->gamedays()->pluck('id'))
            ->where('status', 'completed')
            ->get();
        $this->assertSame(4, $playedGames->groupBy('matchday_id')->count());
        $this->assertTrue($playedGames->every(
            fn (ChampionshipGames $game): bool => $game->home_score !== null && $game->away_score !== null
        ));
    }

    public function test_it_can_be_run_more_than_once_without_creating_duplicates(): void
    {
        (new ChampionshipSeeder)->run();
        (new ChampionshipSeeder)->run();

        $this->assertDatabaseCount('championships', 10);
        $this->assertDatabaseCount('teams', 10);
        $this->assertDatabaseCount('championship_teams', 100);
        $this->assertDatabaseCount('championship_gamedays', 90);
        $this->assertDatabaseCount('championship_games', 450);
        $this->assertDatabaseCount('championship_standing_snapshots', 10);
        $this->assertDatabaseCount('championship_standing_entries', 100);
        $this->assertSame(10, Team::query()->whereIn('name', ChampionshipSeeder::TEAM_NAMES)->count());
    }

    public function test_it_creates_one_team_for_each_demo_championship(): void
    {
        config(['app.demo' => true]);
        (new DemoSeeder)->run();
        (new ChampionshipSeeder)->run();

        $this->assertDatabaseCount('teams', 10);
        $this->assertDatabaseCount('championships', 10);
        $this->assertDatabaseMissing('users', ['email' => DemoSeeder::USER_EMAIL]);

        foreach (ChampionshipSeeder::TEAM_NAMES as $name) {
            $team = Team::query()->where('name', $name)->firstOrFail();
            $championship = Championship::query()->where('category', $name)->firstOrFail();

            $this->assertSame(
                $team->id,
                $championship->teams()->whereNotNull('team_id')->value('team_id')
            );
        }
    }
}
