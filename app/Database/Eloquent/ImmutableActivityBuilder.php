<?php

namespace App\Database\Eloquent;

use Illuminate\Database\Eloquent\Builder;
use LogicException;

class ImmutableActivityBuilder extends Builder
{
    public function update(array $values)
    {
        throw new LogicException('Activity log entries are immutable.');
    }

    public function delete()
    {
        throw new LogicException('Activity log entries are immutable.');
    }
}
