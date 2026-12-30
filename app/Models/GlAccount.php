<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GlAccount extends Model
{
    use HasFactory;

    protected $fillable = [
        'account_code', 'name', 'type', 'category', 'is_control_account',
        'control_type', 'normal_balance', 'allow_direct_posting', 'is_active', 'notes',
        'plain_name', 'icon', 'show_in_expenses', 'default_vat', 'currency', 'export_code',
    ];

    protected $casts = [
        'is_control_account' => 'boolean',
        'allow_direct_posting' => 'boolean',
        'is_active' => 'boolean',
        'show_in_expenses' => 'boolean',
        'default_vat' => 'boolean',
    ];

    public function journalLines(): HasMany
    {
        return $this->hasMany(GlJournalLine::class, 'account_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /** Kinds of expense: what the everyday form offers. */
    public function scopeExpenseKinds($query)
    {
        return $query->where('type', 'expense')->where('category', 'operating')->where('allow_direct_posting', true)
            ->where('is_active', true)->where('show_in_expenses', true);
    }

    public function plain(): string
    {
        return $this->plain_name ?: $this->name;
    }
}
