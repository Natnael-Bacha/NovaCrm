<?php

namespace App\Models;

use App\Database\Eloquent\ImmutableActivityBuilder;
use LogicException;
use Spatie\Activitylog\Models\Activity;

class ImmutableActivity extends Activity
{
    public function save(array $options = [])
    {
        if ($this->exists) {
            throw new LogicException('Activity log entries are immutable.');
        }

        return parent::save($options);
    }

    public function delete()
    {
        throw new LogicException('Activity log entries are immutable.');
    }

    public function newEloquentBuilder($query): ImmutableActivityBuilder
    {
        return new ImmutableActivityBuilder($query);
    }
}
