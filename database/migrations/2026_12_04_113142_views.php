<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::statement("
            CREATE VIEW vgame_member AS
            SELECT A.id as game_member_id,A.game_id,A.member_id,A.availability,A.selected,A.called,C.name,c.firstname,B.type,B.team_id,B.numero,C.licence
            FROM game_member A, members B, licensees C 
            WHERE B.id=A.member_id AND B.licensee_id=c.id;
        ");

        DB::statement("
            CREATE VIEW vgames AS
            SELECT A.id as game_id,B.id as team_id,B.name as team_name,B.owner_id,A.team_home, A.team_away, A.date, A.numero,A.rendezvous, A.score_home,A.score_away
            FROM games A, teams B 
            WHERE B.id=A.team_id;
        ");

        DB::statement("
            CREATE VIEW vmembers AS
            SELECT A.id as member_id,A.type, A.licensee_id, B.firstname,B.name, B.licence,A.active,A.numero,A.team_id, B.name as team_name
            FROM members A, licensees B, teams C
            WHERE A.licensee_id = B.id AND C.id=A.team_id;
        ");

    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement("DROP VIEW IF EXISTS vgame_member");
        DB::statement("DROP VIEW IF EXISTS vgames");
        DB::statement("DROP VIEW IF EXISTS vmembers");
    }
};
