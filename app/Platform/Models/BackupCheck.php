<?php

namespace App\Platform\Models;

use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/** Proof that a backup was restored and compared. */
class BackupCheck extends Model
{
    use CentralConnection;

    protected $table = 'backup_checks';

    protected $guarded = [];

    protected $casts = ['passed' => 'boolean'];
}
