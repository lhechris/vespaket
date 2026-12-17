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
        Schema::create('cmember_game', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cmember_id')->constrained()->cascadeOnDelete();
            $table->unique(['game_id', 'cmember_id'], 'game_member_game_id_cmember_id_unique');
            $table->string('availability')->nullable(); // yes, no, maybe
            $table->boolean('selected')->default(false);
            $table->timestamps();
        });

        DB::statement("
            CREATE VIEW vgame_cmember AS
            SELECT A.id as game_cmember_id,A.game_id,A.cmember_id,A.availability,A.selected,C.name,c.firstname,B.type,B.team_id,B.numero,C.licence
            FROM game_cmember A, cmembers B, licensees C 
            WHERE B.id=A.cmember_id AND B.licensee_id=c.id;
        ");

    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement("DROP VIEW IF EXISTS vgame_cmember");
        Schema::dropIfExists('cmember_game');
    }
};
