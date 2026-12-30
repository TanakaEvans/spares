<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A service this workshop offers: the labour, package and inspection it puts on a job. */
class WorkshopService extends Model
{
    protected $fillable = ['service_category_id', 'name', 'description', 'labour_code_id', 'kit_id', 'inspection_template_id', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'service_category_id');
    }

    public function labourCode(): BelongsTo
    {
        return $this->belongsTo(LabourCode::class);
    }

    public function kit(): BelongsTo
    {
        return $this->belongsTo(Kit::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(InspectionTemplate::class, 'inspection_template_id');
    }
}
