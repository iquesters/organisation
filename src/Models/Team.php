<?php

namespace Iquesters\Organisation\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Iquesters\Foundation\Support\UserModel;
use Iquesters\Foundation\System\Traits\HasMetas;

class Team extends Model
{
    use HasFactory;
    use HasMetas;

    protected $table = 'teams';

    protected $fillable = [
        'uid',
        'name',
        'description',
        'status',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'uid' => 'string',
    ];

    public function metas(): HasMany
    {
        return $this->hasMany(TeamMeta::class, 'ref_parent');
    }

    // public function models(string $modelClass): MorphToMany
    // {
    //     return $this->morphedByMany($modelClass, 'model', 'model_has_teams');
    // }

    public function organisations(): MorphToMany
    {
        return $this->morphedByMany(
            Organisation::class,
            'model',
            'model_has_teams'
        );
    }

    // Teams ↔ Users
    public function users(): MorphToMany
    {
        return $this->morphedByMany(
            UserModel::name(),
            'model',
            'model_has_teams'
        );
    }
}
