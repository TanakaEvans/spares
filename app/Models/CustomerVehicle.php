<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CustomerVehicle extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'customer_id', 'make_id', 'model_id', 'variant_id', 'branch_id',
        'registration', 'vin', 'year', 'engine_code', 'colour', 'notes', 'is_active',
        'next_service_date', 'next_service_km', 'next_service_kit_id', 'licence_expiry',
    ];

    protected $casts = ['is_active' => 'boolean', 'next_service_date' => 'date', 'licence_expiry' => 'date', 'service_due_on' => 'date'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function make(): BelongsTo
    {
        return $this->belongsTo(VehicleMake::class, 'make_id');
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(VehicleModel::class, 'model_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(VehicleVariant::class, 'variant_id');
    }

    public function nextServiceKit(): BelongsTo
    {
        return $this->belongsTo(Kit::class, 'next_service_kit_id')->withTrashed();
    }

    public function advisedWork(): HasMany
    {
        return $this->hasMany(VehicleAdvisedWork::class, 'vehicle_id');
    }

    public function serviceHistory(): HasMany
    {
        return $this->hasMany(VehicleServiceHistory::class, 'vehicle_id');
    }

    public function jobCards(): HasMany
    {
        return $this->hasMany(JobCard::class, 'vehicle_id');
    }

    /** The car as the job card's search shows it, with its owner. */
    public function forPicker(): array
    {
        return [
            'id' => $this->id,
            'registration' => $this->registration,
            'label' => $this->label(),
            'customer_id' => $this->customer_id,
            'customer' => $this->customer?->name,
        ];
    }

    public function label(): string
    {
        $name = trim(($this->make?->name ?? '').' '.($this->model?->name ?? ''));

        return $name === '' ? (string) $this->registration : "{$name} — {$this->registration}";
    }
}
