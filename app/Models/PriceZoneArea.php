<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A state (district '') or one district in a price zone. */
class PriceZoneArea extends Model
{
    protected $fillable = ['price_zone_id', 'state', 'district'];
}
