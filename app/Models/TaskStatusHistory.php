<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskStatusHistory extends Model
{
    protected $table = 'task_status_history';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(TaskAssignment::class, 'task_assignment_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function progressUpdate(): BelongsTo
    {
        return $this->belongsTo(TaskProgressUpdate::class, 'task_progress_update_id');
    }
}
