<?php

namespace Database\Seeders;

use App\Models\Event;
use App\Models\Game;
use App\Models\Invitation;
use App\Models\Licensee;
use App\Models\Member;
use App\Models\Cmember;
use App\Models\Team;
use App\Models\Training;
use App\Models\User;
use App\Models\GameOption;
use Faker\Factory as FakerFactory;
use Faker\Generator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DemoSeeder extends Seeder
{
    public const USER_EMAIL = 'demo@vespaket.test';

    public const TEAM_NAMES = [
        'U11M1', 'U11F1', 'U13M1', 'U13F1', 'U13F2',
        'U15M1', 'U15F1', 'U18M1', 'U18F1', 'SG1',
    ];

    public const PLAYER_PER_TEAM = 10;
    public const OTM_COUNT = 20;

    public function run(): void
    {
        DB::transaction(function (): void {
            $faker = FakerFactory::create('fr_FR');
            $faker->seed(20261130); // permet de produire les données identique à chaque fois

            $this->removePreviousDemoAccountsAndMembers();

            $teams = collect(self::TEAM_NAMES)->mapWithKeys(
                fn (string $name): array => [
                    $name => Team::updateOrCreate(
                        ['name' => $name],
                        [
                            'whatsapp' => null,
                            'msg_convocation' => "Bonjour pour le match du %JOURMATCH% voici la liste des joueurs sélectionnées %SELECTION%\n\nEt non sélectionnées %NONSELECTION%\n\nLe rendez-vous est %RENDEZVOUS%",
                        ]
                    ),
                ]
            );

            $playerNumber = 0;

            foreach ($teams as $team) {
                if (substr($team->name,0,3) === 'U11') {
                    GameOption::create([
                        'name' => 'Opposition','team_id' => $team->id,'display' => GameOption::DISP_COACH,
                        'type' => GameOption::TYPE_OPPOSITION,'order' => 0
                    ]);
                }
                GameOption::create([
                    'name' => 'Numéro','team_id' => $team->id,'display' => GameOption::DISP_ALL,
                    'type' => GameOption::TYPE_NUM,'order' => 1
                ]);
                GameOption::create([
                    'name' => 'Collation','team_id' => $team->id,'display' => GameOption::DISP_ALL_EDITABLE,
                    'type' => GameOption::TYPE_CHECKBOX,'order' => 2
                ]);
                GameOption::create([
                    'name' => 'Points','team_id' => $team->id,'display' => GameOption::DISP_STAT,
                    'type' => GameOption::TYPE_NUM,'order' => 3
                ]);
                GameOption::create([
                    'name' => 'Fautes','team_id' => $team->id,'display' => GameOption::DISP_STAT,
                    'type' => GameOption::TYPE_NUM,'order' => 4
                ]);
                for ($index = 0; $index < self::PLAYER_PER_TEAM; $index++) {
                    $playerNumber++;
                    $this->seedMember(
                        $team,
                        $faker,
                        'PLAYER',
                        $playerNumber,
                        Member::TYPE_PLAYER,
                        User::ROLE_PARENT,
                        $playerNumber,
                    );
                }
            }

            $otmNumber = 0;
            for ($index = 0; $index < self::OTM_COUNT; $index++) {
                $otmNumber++;
                $this->seedCmember($faker,$otmNumber,Cmember::ROLE_OTM,User::ROLE_PLAYER);
            }

            $team = $teams['U13F2'];
            Game::query()
                ->whereIn('team_id', $teams->pluck('id'))
                ->whereNull('championship_game_id')
                ->delete();

            Training::updateOrCreate(
                ['team_id' => $team->id, 'titre' => 'Entraînement collectif'],
                ['date' => today()->addDays(2)->setTime(18, 30), 'location' => 'Gymnase municipal']
            );

            Event::updateOrCreate(
                ['team_id' => $team->id, 'titre' => 'Tournoi de démonstration'],
                [
                    'date' => today()->addDays(10)->setTime(12, 0),
                    'description' => 'Une journée de basket pour toute l’équipe.',
                    'location' => 'Gymnase municipal',
                ]
            );
        });
    }

    private function seedMember(
        Team $team,
        Generator $faker,
        string $kind,
        int $number,
        string $memberType,
        string $userRole,
        ?int $jerseyNumber,
    ): void {
        $licensee = Licensee::updateOrCreate(
            ['licence' => sprintf('DEMO-%s-%03d', $kind, $number)],
            ['name' => $faker->lastName(), 'firstname' => $faker->firstName()]
        );

        $email = sprintf('demo-%s-%03d@example.com', strtolower($kind), $number);
        $user = User::firstOrCreate(
            ['email' => $email],
            [
                'name' => $licensee->name,
                'firstname' => $licensee->firstname,
                'password' => Str::random(48),
                'role' => $userRole,
                'email_verified_at' => now(),
            ]
        );
        $user->update([
            'name' => $licensee->name,
            'firstname' => $licensee->firstname,
            'role' => $userRole,
            'email_verified_at' => now(),
        ]);
        $user->licensees()->syncWithoutDetaching([$licensee->id]);

        $member = Member::query()->firstOrNew(['licensee_id' => $licensee->id]);
        $member->team_id = $team->id;
        $member->type = $memberType;
        $member->numero = $jerseyNumber;
        $member->save();
    }

    private function seedCmember(
        Generator $faker,
        int $number,
        string $cmemberRole,
        string $userRole
    ): void {
        $licensee = Licensee::updateOrCreate(
            ['licence' => sprintf('STAF%03d', $number)],
            ['name' => $faker->lastName(), 'firstname' => $faker->firstName()]
        );

        $email = sprintf('demostaf-%03d@example.com', $number);
        $user = User::firstOrCreate(
            ['email' => $email],
            [
                'name' => $licensee->name,
                'firstname' => $licensee->firstname,
                'password' => Str::random(48),
                'role' => $userRole,
                'email_verified_at' => now(),
            ]
        );

        $user->licensees()->syncWithoutDetaching([$licensee->id]);

        $cmember = CMember::query()->firstOrNew(['licensee_id' => $licensee->id]);
        $cmember->role = $cmemberRole;
        $cmember->save();
    }

    private function removePreviousDemoAccountsAndMembers(): void
    {
        $coachLicensee = Licensee::query()->where('licence', 'DEMO-COACH')->first();

        if ($coachLicensee !== null) {
            Member::query()->where('licensee_id', $coachLicensee->id)->delete();
            $coachLicensee->delete();
        }

        $legacyUsers = User::query()
            ->where('email', self::USER_EMAIL)
            ->orWhereIn('email', array_map(
                fn (int $number): string => sprintf('parent%02d@example.com', $number),
                range(1, 10)
            ))
            ->get();
        $legacyUserIds = $legacyUsers->modelKeys();

        Team::query()->whereIn('owner_id', $legacyUserIds)->update(['owner_id' => null]);
        Invitation::query()->whereIn('created_by', $legacyUserIds)->delete();
        $legacyUsers->each->delete();
    }
}
