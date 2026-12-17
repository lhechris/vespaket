<?php

namespace App\Livewire\Licensee;

use App\Models\Cmember;
use App\Models\Licensee;
use App\Models\Member;
use App\Models\Team;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Component;

class Form extends Component
{
    private const ROLES = [
        Member::TYPE_PLAYER => 'vespaket.player',
        Member::TYPE_COACH => 'vespaket.coach',
        Member::TYPE_SUB => 'vespaket.sub',
    ];

    private const CLUB_ROLES = [
        Cmember::ROLE_OTM => 'OTM',
        Cmember::ROLE_REFEREE => 'Arbitre',
    ];

    public ?Licensee $licensee = null;

    public string $firstname = '';

    public string $name = '';

    public string $licence = '';

    public array $teamAssignments = [];

    public array $clubRoles = [];

    public function mount(?Licensee $licensee = null): void
    {
        $this->licensee = $licensee;
        $this->firstname = $licensee?->firstname ?? '';
        $this->name = $licensee?->name ?? '';
        $this->licence = $licensee?->licence ?? '';
        $this->clubRoles = array_fill_keys(array_keys(self::CLUB_ROLES), false);
        if ($licensee) {
            foreach ($licensee->cmembers()->where('active', true)->get() as $cmember) {
                if (array_key_exists($cmember->role, self::CLUB_ROLES)) {
                    $this->clubRoles[$cmember->role] = true;
                }
            }
        }
        $this->loadTeamAssignments();
    }

    private function availableTeams(): Collection
    {
        $user = auth()->user();

        if (! $user) {
            return Team::query()->whereRaw('1 = 0')->get();
        }

        if ($user->isAdmin()) {
            return Team::query()->orderBy('name')->get();
        }

        return $user->ownedTeams()->orderBy('name')->get();
    }

    private function loadTeamAssignments(): void
    {
        $availableTeamIds = $this->availableTeams()->modelKeys();
        $assignments = [];

        if ($this->licensee) {
            foreach ($this->licensee->members()->where('active', true)->with('team')->get() as $member) {
                if (! array_key_exists($member->type, self::ROLES)) {
                    continue;
                }

                if ($member->team) {
                    if (! in_array($member->team->id, $availableTeamIds, true)) {
                        continue;
                    }

                    $assignments[$member->team->id] ??= [
                        'team_id' => (string) $member->team->id,
                        'roles' => array_fill_keys(array_keys(self::ROLES), false),
                    ];
                    $assignments[$member->team->id]['roles'][$member->type] = true;
                }
            }
        }

        $this->teamAssignments = array_values($assignments);
    }

    public function addTeamAssignment(): void
    {
        $this->teamAssignments[] = [
            'team_id' => '',
            'roles' => array_fill_keys(array_keys(self::ROLES), false),
        ];
    }

    public function removeTeamAssignment(int $index): void
    {
        if (! array_key_exists($index, $this->teamAssignments)) {
            return;
        }

        unset($this->teamAssignments[$index]);
        $this->teamAssignments = array_values($this->teamAssignments);
        $this->resetValidation();
    }

    public function save(): void
    {
        $teams = $this->availableTeams();
        $rules = [
            'firstname' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'licence' => ['nullable', 'string', 'max:255'],
            'clubRoles' => ['required', 'array:'.implode(',', array_keys(self::CLUB_ROLES))],
            'clubRoles.*' => ['boolean'],
            'teamAssignments' => ['array'],
            'teamAssignments.*' => ['array:team_id,roles'],
            'teamAssignments.*.team_id' => ['required', 'integer', Rule::in($teams->modelKeys()), 'distinct'],
            'teamAssignments.*.roles' => ['required', 'array:'.implode(',', array_keys(self::ROLES))],
            'teamAssignments.*.roles.*' => ['boolean'],
        ];
        $validated = $this->validate($rules);
        $validated['licence'] = $validated['licence'] !== '' ? $validated['licence'] : null;

        $desiredRoles = [];
        foreach ($validated['teamAssignments'] as $assignment) {
            $teamId = (int) $assignment['team_id'];
            foreach (array_keys(self::ROLES) as $role) {
                $desiredRoles[$teamId][$role] = in_array($assignment['roles'][$role] ?? false, [true, 1, '1'], true);
            }
        }
        $desiredClubRoles = [];
        foreach (array_keys(self::CLUB_ROLES) as $role) {
            $desiredClubRoles[$role] = in_array($validated['clubRoles'][$role] ?? false, [true, 1, '1'], true);
        }

        unset($validated['clubRoles']);
        unset($validated['teamAssignments']);
        $wasUpdate = $this->licensee !== null;

        DB::transaction(function () use ($validated, $teams, $desiredRoles, $desiredClubRoles): void {
            if ($this->licensee) {
                $this->licensee->update($validated);
            } else {
                $this->licensee = Licensee::create($validated);
            }

            $this->syncTeamAssignments($this->licensee, $teams, $desiredRoles);
            $this->syncClubRoles($this->licensee, $desiredClubRoles);
        });

        session()->flash('success', $wasUpdate ? 'Licencié modifié.' : 'Licencié créé.');
        $this->dispatch('licensee-saved');

        $this->reset('firstname', 'name', 'licence', 'clubRoles');
        $this->clubRoles = array_fill_keys(array_keys(self::CLUB_ROLES), false);
        $this->licensee = null;
        $this->teamAssignments = [];
    }

    private function syncClubRoles(Licensee $licensee, array $desiredRoles): void
    {
        $cmembers = $licensee->cmembers()->get();

        foreach ($desiredRoles as $role => $selected) {
            $matchingMembers = $cmembers->where('role', $role)->values();
            $cmember = $matchingMembers->first();

            if ($selected && ! $cmember) {
                $licensee->cmembers()->create([
                    'role' => $role,
                    'active' => true,
                ]);
                continue;
            }

            foreach ($matchingMembers as $index => $matchingMember) {
                $matchingMember->update([
                    'active' => $selected && $index === 0,
                ]);
            }
        }
    }

    private function syncTeamAssignments(Licensee $licensee, Collection $teams, array $desiredRoles): void
    {
        $members = $licensee->members()->where('active', true)->with('team')->get();
        $availableTeamIds = $teams->modelKeys();

        foreach ($members as $member) {
            if (! array_key_exists($member->type, self::ROLES)) {
                continue;
            }

            $teamId = (int) $member->team_id;
            $replacementRole = match ($member->type) {
                Member::TYPE_PLAYER => Member::TYPE_SUB,
                Member::TYPE_SUB => Member::TYPE_PLAYER,
                default => null,
            };
            if (
                $replacementRole !== null
                && ($desiredRoles[$teamId][$replacementRole] ?? false)
                && ! $members->contains(fn (Member $candidate): bool => (
                    $candidate->active
                    && $candidate->type === $replacementRole
                    && (int) $candidate->team_id === $teamId
                ))
            ) {
                $member->update(['type' => $replacementRole]);
                DB::table('game_member')
                    ->where('member_id', $member->id)
                    ->whereIn('game_id', DB::table('games')->select('id')->where('date', '>', now()))
                    ->update(['called' => $replacementRole === Member::TYPE_PLAYER]);
                continue;
            }

            if (
                $member->team_id !== null
                && in_array($teamId, $availableTeamIds, true)
                && ! ($desiredRoles[$teamId][$member->type] ?? false)
            ) {
                $this->detachMemberFromTeam($member, $member->team);
            }
        }

        foreach ($desiredRoles as $teamId => $roles) {
            $team = $teams->firstWhere('id', $teamId);
            if (! $team) {
                continue;
            }

            foreach ($roles as $role => $selected) {
                if (! $selected) {
                    continue;
                }

                $member = $members->first(fn (Member $candidate): bool => (
                    $candidate->active
                    && $candidate->type === $role
                    && (int) $candidate->team_id === (int) $teamId
                ));
                if (! $member) {
                    $member = $members->first(fn (Member $candidate): bool => (
                        $candidate->active
                        && $candidate->type === $role
                        && $candidate->team_id === null
                    ));

                    if ($member) {
                        $member->update(['team_id' => $team->id]);
                    } else {
                        $member = $licensee->members()->create([
                            'numero' => '',
                            'type' => $role,
                            'team_id' => $team->id,
                        ]);
                        $members->push($member);
                    }

                    $this->attachMemberToTeam($member, $team);
                }
            }
        }
    }

    private function attachMemberToTeam(Member $member, Team $team): void
    {
        $member->update(['team_id' => $team->id]);
        $now = now();

        foreach ($team->games()->get() as $game) {
            if ($now->lt(Carbon::parse($game->date)) && ! $game->members()->whereKey($member->id)->exists()) {
                $game->members()->attach($member->id,["called"=>false]);
            }
        }

        foreach ($team->events()->get() as $event) {
            if ($now->lt(Carbon::parse($event->date)) && ! $event->members()->whereKey($member->id)->exists()) {
                $event->members()->attach($member->id,["called"=>false]);
            }
        }
    }

    private function detachMemberFromTeam(Member $member, Team $team): void
    {
        $now = now();

        foreach ($team->games()->get() as $game) {
            if ($now->lt(Carbon::parse($game->date))) {
                $game->members()->detach($member->id);
            }
        }

        foreach ($team->events()->get() as $event) {
            if ($now->lt(Carbon::parse($event->date))) {
                $event->members()->detach($member->id);
            }
        }
        $member->update(['active' => false]);
    }

    public function render(): View
    {
        return view('livewire.licensee.form', [
            'teams' => $this->availableTeams(),
            'roles' => self::ROLES,
            'clubRoleOptions' => self::CLUB_ROLES,
        ]);
    }
}
