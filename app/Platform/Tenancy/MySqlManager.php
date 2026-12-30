<?php

namespace App\Platform\Tenancy;

use Stancl\Tenancy\TenantDatabaseManagers\PermissionControlledMySQLDatabaseManager;

/** Each business has its own database user that can open only its own database. */
class MySqlManager extends PermissionControlledMySQLDatabaseManager
{
}
