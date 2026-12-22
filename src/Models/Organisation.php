<?php

namespace Iquesters\Organisation\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Iquesters\Foundation\System\Traits\HasMetas;
use Iquesters\Organisation\Traits\HasTeams;

class Organisation extends Model
{
    use HasFactory, HasTeams;
    use HasMetas;

    protected $table = 'organisations';

    protected $fillable = [
        'uid',
        'name',
        'slug',
        'description',
        'status',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'uid' => 'string',
    ];

    /** People of the organisation with their role there (member / org-admin). */
    public function userRoles(): HasMany
    {
        return $this->hasMany(OrganisationUserRole::class);
    }

    public function metas(): HasMany
    {
        return $this->hasMany(OrganisationMeta::class, 'ref_parent');
    }

    public function officeBearers(): HasMany
    {
        return $this->hasMany(OrganisationOfficeBearer::class)->orderBy('sort')->orderBy('id');
    }

    /** Profile values (OrganisationProfile fields) keyed by field id. */
    public function profileValues(): array
    {
        return $this->metas()->pluck('meta_value', 'meta_key')->all();
    }

    public function models(string $modelClass): MorphToMany
    {
        return $this->morphedByMany($modelClass, 'model', 'model_has_organisations');
    }
}
