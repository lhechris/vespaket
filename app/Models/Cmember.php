<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Cmember extends Model
{
    use HasFactory;
    
    const ROLE_OTM = 'otm';
    const ROLE_REFEREE = 'referee';

    protected $fillable = [
        'active',
        'role',
        'licensee_id',
    ];

    public function licensee() : BelongsTo
    {
        return $this->belongsTo(Licensee::class);
    }    

    public function games() : BelongsToMany
    {
        return $this->belongsToMany(Game::class)
            ->withPivot('availability', 'selected')
            ->withTimestamps();
    }

    public function isotm() 
    {
        return $this->role === self::ROLE_OTM;
    }
    public function isreferee() 
    {
        return $this->role === self::ROLE_REFEREE;
    }
}