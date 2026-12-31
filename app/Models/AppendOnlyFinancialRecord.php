<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

abstract class AppendOnlyFinancialRecord extends Model
{
    protected $guarded = ['*'];

    public const UPDATED_AT = null;

    protected function performUpdate(Builder $query)
    {
        throw new \LogicException('Financial history is append-only.');
    }

    public function delete()
    {
        throw new \LogicException('Financial history cannot be deleted through the application.');
    }
}
