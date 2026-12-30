<?php

namespace App\Platform\Console\Concerns;

use App\Platform\Models\Business;
use Illuminate\Support\Collection;
use RuntimeException;

trait PicksBusinesses
{
    private function one(string $idOrAddress): Business
    {
        return Business::whereKey($idOrAddress)->orWhere('slug', $idOrAddress)->first()
            ?? throw new RuntimeException("No business called [{$idOrAddress}].");
    }

    /** @return Collection<int, Business> the named one, or every live one */
    private function chosen(): Collection
    {
        return $this->option('business')
            ? collect([$this->one($this->option('business'))])
            : Business::whereNotIn('status', ['creating', 'closed', 'deleted'])->orderBy('wave')->orderBy('id')->get()->toBase();
    }
}
