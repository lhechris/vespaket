<?php

namespace Database\Seeders;

use App\Models\Championship;
use App\Models\ChampionshipGamedays;
use App\Models\ChampionshipGames;
use App\Models\ChampionshipStandingEntries;
use App\Models\ChampionshipStandingSnapshots;
use App\Models\ChampionshipTeam;
use App\Models\Team;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ChampionshipSeeder extends Seeder
{
    private const SOURCE = 'demo';

    public const TEAM_NAMES = DemoSeeder::TEAM_NAMES;

    private const OPPONENT_NAMES = [
        'Basket Club du Val',
        'AS des Coteaux',
        'Étoile Sportive',
        'Union Basket',
        'Stade Municipal',
        'Basket de la Plaine',
        'Olympique Basket',
        'Sporting Club',
        'Entente Basket',
    ];

    public function run(): void
    {
        DB::transaction(function (): void {
            $seasonStartYear = now()->month >= 7 ? now()->year : now()->year - 1;
            $season = $seasonStartYear.'-'.($seasonStartYear + 1);
            $teams = collect(self::TEAM_NAMES)->mapWithKeys(
                fn (string $name): array => [
                    $name => Team::firstOrCreate(['name' => $name], ['owner_id' => null]),
                ]
            );

            foreach (self::TEAM_NAMES as $teamName) {
                $team = $teams[$teamName];
                $isU13F2 = $teamName === 'U13F2';
                $slug = strtolower($teamName);
                $championship = Championship::updateOrCreate(
                    [
                        'source' => self::SOURCE,
                        'external_id' => $isU13F2
                            ? 'demo-championship-'.$season
                            : 'demo-championship-'.$slug.'-'.$season,
                    ],
                    [
                        'name' => 'Championnat départemental '.$teamName,
                        'season' => $season,
                        'category' => $teamName,
                        'division' => 'Division 2',
                        'pool' => 'Poule A',
                        'status' => 'active',
                    ]
                );

                $this->seedChampionship($championship, $team, $season);
            }
        });
    }

    private function seedChampionship(
        Championship $championship,
        Team $team,
        string $season,
    ): void {
        $teamName = $team->name;
        $isU13F2 = $teamName === 'U13F2';
        $slug = strtolower($teamName);
        $externalPrefix = $isU13F2 ? 'demo' : 'demo-'.$slug;
        $teamNames = [
            $teamName,
            ...array_map(
                fn (string $opponent): string => $opponent.' '.$teamName,
                self::OPPONENT_NAMES
            ),
        ];
        $championship->teams()
            ->where('source', self::SOURCE)
            ->whereNotNull('team_id')
            ->update(['team_id' => null]);

        $championshipTeams = [];

        foreach ($teamNames as $index => $name) {
            $championshipTeams[$index] = ChampionshipTeam::updateOrCreate(
                [
                    'championship_id' => $championship->id,
                    'source' => self::SOURCE,
                    'external_id' => $isU13F2
                        ? 'demo-team-'.($index + 1)
                        : $externalPrefix.'-team-'.($index + 1),
                ],
                [
                    'team_id' => $index === 0 ? $team->id : null,
                    'name' => $name,
                ]
            );
        }

        $standings = array_fill(0, count($teamNames), [
            'played' => 0,
            'won' => 0,
            'lost' => 0,
            'points_for' => 0,
            'points_against' => 0,
            'points' => 0,
        ]);

        foreach ($this->schedule(count($teamNames)) as $roundIndex => $games) {
            $roundNumber = $roundIndex + 1;
            $date = now()->startOfWeek()->subWeeks(4 - $roundIndex)->next('Saturday');
            $matchday = ChampionshipGamedays::updateOrCreate(
                ['championship_id' => $championship->id, 'number' => $roundNumber],
                [
                    'label' => 'Journée '.$roundNumber,
                    'date' => $date->toDateString(),
                    'source' => self::SOURCE,
                    'external_id' => $externalPrefix.'-round-'.$roundNumber,
                ]
            );

            foreach ($games as $gameIndex => [$homeIndex, $awayIndex]) {
                $isPlayed = $roundNumber <= 4;
                $homeScore = $isPlayed ? 56 + (($roundNumber * 7 + $gameIndex * 5) % 23) : null;
                $awayScore = $isPlayed ? 51 + (($roundNumber * 9 + $gameIndex * 4) % 21) : null;

                if ($isPlayed && $homeScore === $awayScore) {
                    $homeScore++;
                }

                ChampionshipGames::updateOrCreate(
                    [
                        'source' => self::SOURCE,
                        'external_id' => $externalPrefix.'-game-'.$roundNumber.'-'.($gameIndex + 1),
                    ],
                    [
                        'matchday_id' => $matchday->id,
                        'home_team_id' => $championshipTeams[$homeIndex]->id,
                        'away_team_id' => $championshipTeams[$awayIndex]->id,
                        'scheduled_at' => $date->copy()->setTime(14 + ($gameIndex % 2) * 2, 0),
                        'home_score' => $homeScore,
                        'away_score' => $awayScore,
                        'status' => $isPlayed ? 'completed' : 'scheduled',
                        'location' => $gameIndex % 2 === 0 ? 'Gymnase municipal' : null,
                    ]
                );

                if ($isPlayed) {
                    $this->updateStanding($standings, $homeIndex, $awayIndex, $homeScore, $awayScore);
                }
            }
        }

        $snapshot = ChampionshipStandingSnapshots::updateOrCreate(
            [
                'source' => self::SOURCE,
                'external_id' => $externalPrefix.'-standings-'.$season,
            ],
            [
                'championship_id' => $championship->id,
                'matchday_id' => $championship->gamedays()->where('number', 4)->value('id'),
                'captured_at' => now(),
            ]
        );
        $snapshot->entries()->delete();

        $ranking = collect($standings)
            ->map(fn (array $standing, int $index): array => [
                ...$standing,
                'team_index' => $index,
                'difference' => $standing['points_for'] - $standing['points_against'],
            ])
            ->sortBy([
                ['points', 'desc'],
                ['difference', 'desc'],
                ['points_for', 'desc'],
            ])
            ->values();

        foreach ($ranking as $index => $standing) {
            ChampionshipStandingEntries::create([
                'standing_snapshot_id' => $snapshot->id,
                'championship_team_id' => $championshipTeams[$standing['team_index']]->id,
                'rank' => $index + 1,
                'played' => $standing['played'],
                'won' => $standing['won'],
                'lost' => $standing['lost'],
                'points_for' => $standing['points_for'],
                'points_against' => $standing['points_against'],
                'points' => $standing['points'],
                'penalty_points' => 0,
            ]);
        }
    }

    private function schedule(int $teamCount): array
    {
        $teams = range(0, $teamCount - 1);
        $rounds = [];
        $lastTeamIndex = $teamCount - 1;
        $gamesPerRound = intdiv($teamCount, 2);

        for ($round = 0; $round < $teamCount - 1; $round++) {
            $games = [];

            for ($pair = 0; $pair < $gamesPerRound; $pair++) {
                $home = $teams[$pair];
                $away = $teams[$lastTeamIndex - $pair];

                if (($round + $pair) % 2 === 1) {
                    [$home, $away] = [$away, $home];
                }

                $games[] = [$home, $away];
            }

            $rounds[] = $games;
            $teams = [$teams[0], $teams[$lastTeamIndex], ...array_slice($teams, 1, $lastTeamIndex - 1)];
        }

        return $rounds;
    }

    private function updateStanding(
        array &$standings,
        int $homeIndex,
        int $awayIndex,
        int $homeScore,
        int $awayScore,
    ): void {
        $standings[$homeIndex]['played']++;
        $standings[$awayIndex]['played']++;
        $standings[$homeIndex]['points_for'] += $homeScore;
        $standings[$homeIndex]['points_against'] += $awayScore;
        $standings[$awayIndex]['points_for'] += $awayScore;
        $standings[$awayIndex]['points_against'] += $homeScore;

        if ($homeScore > $awayScore) {
            $standings[$homeIndex]['won']++;
            $standings[$awayIndex]['lost']++;
            $standings[$homeIndex]['points'] += 2;
            $standings[$awayIndex]['points']++;

            return;
        }

        $standings[$awayIndex]['won']++;
        $standings[$homeIndex]['lost']++;
        $standings[$awayIndex]['points'] += 2;
        $standings[$homeIndex]['points']++;
    }
}
