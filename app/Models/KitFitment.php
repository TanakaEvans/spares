<?php

namespace App\Models;

use App\Models\Concerns\FitsVehicle;
use Illuminate\Database\Eloquent\Model;

class KitFitment extends Model
{
    use FitsVehicle;

    public $timestamps = false;

    protected $fillable = ['kit_id', 'make_id', 'model_id', 'variant_id', 'year_from', 'year_to'];
}
