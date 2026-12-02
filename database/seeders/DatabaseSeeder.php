<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (config('app.demo')) {
            $this->call([
                DemoSeeder::class,
                ChampionshipSeeder::class,
                ChampionshipGameImportSeeder::class,
                PlaceSeeder::class,
            ]);

            return;
        }

        // User::factory(10)->create();

        /*User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);*/
        $this->call([UserSeeder::class]);
        $this->call([PlaceSeeder::class]);
        $this->call([MemberSeeder::class]);
        $this->call([ChampionshipSeeder::class]);
    }
}
