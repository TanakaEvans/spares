<?php

namespace App\Connections;

/** A place where files are put and taken. */
interface Drop
{
    public function put(string $folder, string $name, string $file): void;

    /** @return list<string> names of the CSV files that wait there, oldest name first */
    public function waiting(string $folder): array;

    public function get(string $folder, string $name, string $file): void;

    /** Read, so out of the way: to the folder `done` inside this one. */
    public function done(string $folder, string $name): void;
}
