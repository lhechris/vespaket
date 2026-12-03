<?php

namespace App\Livewire;

use App\Models\Member;
use App\Models\Team;
use App\Models\User;
use App\Models\Licensee;
use Faker\Factory as FakerFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Livewire\Component;

class Demo extends Component
{
    public ?int $teamId = null;

    public function mount(): void
    {
        abort_unless(config('app.demo'), 404);
    }

    public function enter(): void
    {
        abort_unless(config('app.demo'), 404);

        $this->validate([
            'teamId' => ['required', 'integer', 'exists:teams,id'],
        ]);

        $user = DB::transaction(function (): ?User {
            $team = $this->availableTeams()
                ->whereKey($this->teamId)
                ->lockForUpdate()
                ->first();

            if ($team === null) {
                return null;
            }

            $faker = FakerFactory::create('fr_FR');
            $user = User::create([
                'name' => $faker->lastName(),
                'firstname' => $faker->firstName(),
                'email' => 'demo+'.Str::uuid().'@example.com',
                'password' => Str::random(48),
                'role' => User::ROLE_COACH,
                'email_verified_at' => now(),
            ]);
            $licensee = Licensee::create(
                [   'licence' => 'COACH'.$faker->numerify('######'),
                    'name' => $user->name, 
                    'firstname' => $user->firstname
                ]);            
            $user->licensees()->syncWithoutDetaching([$licensee->id]);
            
            $member = Member::create([
                    'licensee_id' => $licensee->id,
                    'team_id' => $team->id,
                    'type' => Member::TYPE_COACH,
            ]);

            $team->update(['owner_id' => $user->id]);
            $team->owners()->attach($user->id);

            return $user;
        });

        if ($user === null) {
            $this->addError('teamId', "Cette équipe vient d'être attribuée. Choisissez-en une autre.");

            return;
        }

        Auth::login($user);
        Session::regenerate();
        $this->redirectRoute('dashboard', navigate: true);
    }

    private function availableTeams(): Builder
    {
        return Team::query()
            ->whereNull('owner_id')
            ->whereDoesntHave('owners')
            ->whereDoesntHave('members', fn (Builder $query) => $query->where('type', Member::TYPE_COACH))
            ->orderBy('name');
    }

    public function render()
    {
        return view('livewire.demo', [
            'teams' => $this->availableTeams()->get(),
        ])->layout('layouts.guest');
    }
}
