<?php

namespace Database\Seeders;

use App\Models\Championship;
use App\Models\Team;
use App\Models\Member;
use App\Services\ChampionshipGameImportService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ChampionshipGameImportSeeder extends Seeder
{
    public function run(): void
    {
        $importer = app(ChampionshipGameImportService::class);

        foreach (ChampionshipSeeder::TEAM_NAMES as $teamName) {
            $team = Team::query()->where('name', $teamName)->firstOrFail();
            $championship = Championship::query()
                ->where('source', 'demo')
                ->where('category', $teamName)
                ->firstOrFail();
            $imported = $importer->import($team, $championship);

            if ($this->command !== null) {
                $this->command->line("{$teamName} : {$imported} matchs importés.");
            }
        }

        DB::table('game_member')
            ->whereIn('member_id', Member::whereIn('type', ['player', 'sub'])->select('id'))
            ->update([
                'called'   => 1,
                'selected' => 1,
                'availability' => 'yes',
            ]);
    }
}
