<?php

namespace App\Platform\Models;

use Stancl\Tenancy\Database\Models\Domain;

/** A web address that opens a business. Old addresses stay so printed QR codes keep working. */
class BusinessDomain extends Domain
{
    protected $table = 'business_domains';

    protected $casts = ['is_primary' => 'boolean'];
}
