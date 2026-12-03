<?php

namespace Pterodactyl\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * @property int $id
 * @property string $short
 * @property string|null $long
 * @property string|null $region_flag
 * @property string|null $region_name
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 * @property \Pterodactyl\Models\Node[] $nodes
 * @property \Pterodactyl\Models\Server[] $servers
 */
class Location extends Model
{
    /** @use HasFactory<\Database\Factories\LocationFactory> */
    use HasFactory;

    /**
     * The resource name for this model when it is transformed into an
     * API representation using fractal.
     */
    public const RESOURCE_NAME = 'location';

    /**
     * The table associated with the model.
     */
    protected $table = 'locations';

    /**
     * Fields that are not mass assignable.
     */
    protected $guarded = ['id', 'created_at', 'updated_at'];

    /**
     * Rules ensuring that the raw data stored in the database meets expectations.
     */
    public static array $validationRules = [
        'short' => 'required|string|between:1,60|unique:locations,short',
        'long' => 'string|nullable|between:1,191',
        'region_flag' => 'nullable|string|size:2|alpha:ascii',
        'region_name' => 'nullable|string|between:1,191',
    ];

    /**
     * Store the region flag as an upper-case ISO 3166-1 alpha-2 code.
     */
    public function setRegionFlagAttribute(?string $value): void
    {
        $this->attributes['region_flag'] = is_null($value) || $value === '' ? null : strtoupper($value);
    }

    /**
     * Return the region this location represents, which every node in the
     * location inherits. Null when no region has been configured.
     *
     * @return array{flag: string|null, name: string|null}|null
     */
    public function region(): ?array
    {
        if (is_null($this->region_flag) && is_null($this->region_name)) {
            return null;
        }

        return [
            'flag' => $this->region_flag,
            'name' => $this->region_name,
        ];
    }

    public function getRouteKeyName(): string
    {
        return $this->getKeyName();
    }

    /**
     * Gets the nodes in a specified location.
     */
    public function nodes(): HasMany
    {
        return $this->hasMany(Node::class);
    }

    /**
     * Gets the servers within a given location.
     */
    public function servers(): HasManyThrough
    {
        return $this->hasManyThrough(Server::class, Node::class);
    }
}
