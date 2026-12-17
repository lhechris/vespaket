<?php

namespace App\Livewire\Game;

use Livewire\Component;
use App\Models\Licensee;
use App\Models\Game;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;

class Official extends Component
{
    #[Locked]
    public int $licenseeId;

    public $gamesByDate = [];

    public ?string $nextElementId = null;

    public function mount(Licensee $licensee): void
    {
        $this->licenseeId = $licensee->id;
        $this->loadOfficialGames();
    }

    public function setAvailability(int $memberId, int $gameId, ?string $value): void
    {
        validator(['value' => $value], [
            'value' => ['nullable', 'in:yes,no'],
        ])->validate();

        $licensee = Licensee::query()->findOrFail($this->licenseeId);
        abort_unless($licensee->cmembers()
            ->where('active', true)
            ->whereKey($memberId)
            ->exists(), 404);
        $game = Game::query()->with('team')->findOrFail($gameId);
        abort_unless($game->isDomicile(), 404);

        if ($value === null) {
            $game->cmembers()->detach($memberId);
        } else {
            $game->cmembers()->syncWithoutDetaching([
                $memberId => ['availability' => $value],
            ]);
        }

        $this->loadOfficialGames();
    }

    private function loadOfficialGames(): void
    {
        $games = Game::query()
            ->with('team')
            ->orderBy('date')
            ->get()
            ->filter(fn (Game $game): bool => $game->isDomicile())
            ->values();
        $nextGame = $games->first(
            fn (Game $game): bool => Carbon::parse($game->date)->greaterThanOrEqualTo(now())
        );
        $this->nextElementId = $nextGame ? 'official-game-'.$nextGame->id : null;
        $gameIds = $games->modelKeys();

        $officials = Licensee::query()->findOrFail($this->licenseeId)
            ->cmembers()
            ->where('active', true)
            ->get(['cmembers.id', 'cmembers.role']);
        $availabilityByPair = collect();

        if ($gameIds !== [] && $officials->isNotEmpty()) {
            $availabilityByPair = DB::table('cmember_game')
                ->whereIn('game_id', $gameIds)
                ->whereIn('cmember_id', $officials->modelKeys())
                ->get()
                ->mapWithKeys(fn ($pivot): array => [
                    $pivot->game_id.':'.$pivot->cmember_id => $pivot->availability,
                ]);
        }

        $this->gamesByDate = $games
            ->groupBy(fn (Game $game): string => Carbon::parse($game->date)->toDateString())
            ->map(fn ($dailyGames): array => $dailyGames
                ->map(fn (Game $game): array => [
                    'id' => $game->id,
                    'date' => $game->date,
                    'team_home' => $game->team_home,
                    'team_away' => $game->team_away,
                    'officials' => $officials
                        ->map(fn ($official): array => [
                            'id' => $official->id,
                            'role' => $official->role,
                            'availability' => $availabilityByPair->get($game->id.':'.$official->id),
                        ])
                        ->all(),
                ])
                ->all())
            ->all();
    }

    public function render()
    {
        return view('livewire.game.official');
    }
}
