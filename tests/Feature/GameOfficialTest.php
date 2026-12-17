<?php

namespace Tests\Feature;

use App\Livewire\Game\Official;
use App\Models\Cmember;
use App\Models\Game;
use App\Models\Licensee;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class GameOfficialTest extends TestCase
{
    use RefreshDatabase;

    public function test_official_availability_selector_updates_only_the_selected_cmember_pivot(): void
    {
        $licensee = Licensee::create([
            'firstname' => 'Camille',
            'name' => 'Martin',
        ]);
        $official = $licensee->cmembers()->create([
            'role' => Cmember::ROLE_OTM,
            'active' => true,
        ]);
        $otherOfficial = $licensee->cmembers()->create([
            'role' => Cmember::ROLE_REFEREE,
            'active' => true,
        ]);
        $team = Team::factory()->create();
        $game = Game::factory()->create([
            'team_id' => $team->id,
            'team_home' => $team->name,
            'team_away' => 'Adversaire',
            'date' => now()->addDay(),
        ]);
        $game->cmembers()->attach($otherOfficial->id, ['availability' => 'no']);

        Livewire::test(Official::class, ['licensee' => $licensee])
            ->assertSet('nextElementId', 'official-game-'.$game->id)
            ->assertSeeHtml('id="official-game-'.$game->id.'"')
            ->assertSee('Adversaire')
            ->assertSeeHtml('aria-pressed="true"')
            ->call('setAvailability', $official->id, $game->id, 'yes')
            ->assertSeeHtml('bg-green-600');

        $this->assertDatabaseHas('cmember_game', [
            'game_id' => $game->id,
            'cmember_id' => $official->id,
            'availability' => 'yes',
        ]);
        $this->assertDatabaseHas('cmember_game', [
            'game_id' => $game->id,
            'cmember_id' => $otherOfficial->id,
            'availability' => 'no',
        ]);

        Livewire::test(Official::class, ['licensee' => $licensee])
            ->call('setAvailability', $official->id, $game->id, 'no')
            ->assertSeeHtml('bg-red-600');

        $this->assertDatabaseHas('cmember_game', [
            'game_id' => $game->id,
            'cmember_id' => $official->id,
            'availability' => 'no',
        ]);

        Livewire::test(Official::class, ['licensee' => $licensee])
            ->call('setAvailability', $official->id, $game->id, null);

        $this->assertDatabaseMissing('cmember_game', [
            'game_id' => $game->id,
            'cmember_id' => $official->id,
        ]);
    }

    public function test_official_cannot_update_availability_for_another_licensees_cmember(): void
    {
        $licensee = Licensee::create([
            'firstname' => 'Camille',
            'name' => 'Martin',
        ]);
        $otherLicensee = Licensee::create([
            'firstname' => 'Alex',
            'name' => 'Durand',
        ]);
        $otherOfficial = $otherLicensee->cmembers()->create([
            'role' => Cmember::ROLE_OTM,
            'active' => true,
        ]);
        $team = Team::factory()->create();
        $game = Game::factory()->create([
            'team_id' => $team->id,
            'team_home' => $team->name,
            'team_away' => 'Adversaire',
            'date' => now()->addDay(),
        ]);

        Livewire::test(Official::class, ['licensee' => $licensee])
            ->call('setAvailability', $otherOfficial->id, $game->id, 'yes')
            ->assertNotFound();

        $this->assertDatabaseMissing('cmember_game', [
            'game_id' => $game->id,
            'cmember_id' => $otherOfficial->id,
        ]);
    }
}
