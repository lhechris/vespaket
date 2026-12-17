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
        Schema::create('cmembers', function (Blueprint $table) {
            $table->id();
            $table->string('role')->default('otm'); // otm, referee
            $table->boolean('active')->default(true);
            $table->foreignId('licensee_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    
        DB::statement("
            CREATE VIEW vcmembers AS
            SELECT A.id as cmember_id,A.role, A.licensee_id, B.firstname,B.name, B.licence,A.active, B.name as licensee_name
            FROM cmembers A, licensees B
            WHERE A.licensee_id = B.id;
        ");
    
    }


    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement("DROP VIEW IF EXISTS vcmembers");
        Schema::dropIfExists('cmembers');
    }
};
