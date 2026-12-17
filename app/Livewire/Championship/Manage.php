<?php

namespace App\Livewire\Championship;

use App\Models\Championship;
use App\Models\Team;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Manage extends Component
{
    #[Locked]
    public Team $team;

    #[Locked]
    public ?Championship $championship = null;

    public string $name = '';
    public string $season = '';
    public string $category = '';
    public string $division = '';
    public string $pool = '';
    public string $source = 'desimone';
    public string $scorencoteamid = '';
    public string $championshipSelection = '';

    public function mount(Team $team, ?Championship $championship = null): void
    {
        $this->team = $team;

        $this->authorize('TeamAccess', $this->team);

        if ($championship) {
            $championshipTeam = $championship->teams()
                ->where('team_id', $this->team->id)
                ->first();
            abort_unless($championshipTeam, 404);
            $this->authorize('update', $championship);

            $this->championship = $championship;
            $this->name = $championship->name;
            $this->season = $championship->season;
            $this->category = $championship->category ?? '';
            $this->division = $championship->division ?? '';
            $this->pool = $championship->pool ?? '';
            $this->source = in_array($championship->source, ['scorenco', 'desimone'], true)
                ? $championship->source
                : ($championshipTeam->source === 'desimone' ? 'desimone' : 'scorenco');

            if ($this->source === 'desimone') {
                $this->championshipSelection = (string) $championship->id;
            } else {
                $this->scorencoteamid = $championshipTeam->external_id ?? '';
            }
        } else {
            $this->authorize('create', Championship::class);
        }
    }

    public function updatedChampionshipSelection(string $selection): void
    {
        if ($selection === '') {
            $this->name = '';
            $this->season = '';
            $this->category = '';
            $this->division = '';
            $this->pool = '';

            return;
        }

        $championship = Championship::query()
            ->where('source', 'desimone')
            ->findOrFail($selection);

        $this->name = $championship->name;
        $this->season = $championship->season;
        $this->category = $championship->category ?? '';
        $this->division = $championship->division ?? '';
        $this->pool = $championship->pool ?? '';
    }

    public function save()
    {
        $this->authorize('TeamAccess', $this->team);
        $this->authorize(
            $this->championship ? 'update' : 'create',
            $this->championship ?? Championship::class
        );

        $desimoneRequired = $this->source === 'desimone' ? 'required' : 'nullable';

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'season' => ['required', 'string', 'max:20'],
            'category' => ['nullable', 'string', 'max:255'],
            'division' => ['nullable', 'string', 'max:255'],
            'pool' => ['nullable', 'string', 'max:255'],
            'source' => ['required', 'in:scorenco,desimone'],
            'scorencoteamid' => [
                $this->source === 'scorenco' ? 'required' : 'nullable',
                'string',
                'max:255',
            ],
            'championshipSelection' => [
                $desimoneRequired,
                'integer',
                Rule::exists('championships', 'id')->where('source', 'desimone'),
            ],
        ]);

        if ($validated['source'] === 'desimone') {
            $selectedChampionship = Championship::query()
                ->where('source', 'desimone')
                ->findOrFail($validated['championshipSelection']);
            $attributes = [
                'name' => $validated['name'],
                'season' => $validated['season'],
                'category' => $validated['category'] ?: null,
                'division' => $validated['division'] ?: null,
                'pool' => $validated['pool'] ?: null,
            ];

            DB::transaction(function () use ($selectedChampionship, $attributes): void {
                if ($this->championship && $this->championship->id !== $selectedChampionship->id) {
                    $this->championship->teams()
                        ->where('team_id', $this->team->id)
                        ->delete();
                }

                $selectedChampionship->update($attributes);

                $championshipTeam = $selectedChampionship->teams()
                    ->whereRaw('LOWER(name) LIKE ?', ['%'.strtolower(config('app.city')).'%'])
                    ->first();

                if ($championshipTeam) {
                    $championshipTeam->team_id = $this->team->id;
                } else {
                    $championshipTeam = $selectedChampionship->teams()
                        ->firstOrNew(['team_id' => $this->team->id]);
                }

                $championshipTeam->name = $this->team->name;
                $championshipTeam->source = 'desimone';
                $championshipTeam->save();
            });

            session()->flash('success', 'Enregistrement effectué et équipe associée au championnat.');

            return $this->redirectRoute('championship.show', ['team' => $this->team]);
        }

        DB::transaction(function () use ($validated): void {
            $externalTeamId = $validated['scorencoteamid'];
            $attributes = [
                'name' => $validated['name'],
                'season' => $validated['season'],
                'category' => $validated['category'] ?: null,
                'division' => $validated['division'] ?: null,
                'pool' => $validated['pool'] ?: null,
                'source' => $validated['source']
            ];

            if ($this->championship) {
                $this->championship->update($attributes);
                $this->championship->teams()
                    ->where('team_id', $this->team->id)
                    ->firstOrFail()
                    ->update([
                        'name' => $this->team->name,
                        'source' => $validated['source'],
                        'external_id' => $externalTeamId,
                    ]);

                return;
            }

            $championship = Championship::create([
                ...$attributes,
                'status' => 'active',
            ]);

            $championship->teams()->create([
                'team_id' => $this->team->id,
                'name' => $this->team->name,
                'source' => $validated['source'],
                'external_id' => $externalTeamId,
            ]);
        });

        session()->flash('success', $this->championship ? 'Championnat modifié.' : 'Championnat créé.');

        return $this->redirectRoute('championship.show', ['team' => $this->team]);
    }

    public function render()
    {
        $championships = Championship::query()
            ->where('source', 'desimone')
            ->orderByDesc('season')
            ->orderBy('name')
            ->orderBy('pool')
            ->get();

        return view('livewire.championship.manage', [
            'championships' => $championships,
        ])
            ->layout('layouts.app');
    }
}
