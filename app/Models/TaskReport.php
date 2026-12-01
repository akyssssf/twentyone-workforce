<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Bukti satu tugas pada satu hari.
 *
 * work_date sengaja dibiarkan string "YYYY-MM-DD" (tanpa cast date), supaya
 * pencarian dan unique index-nya membandingkan nilai yang persis sama.
 */
class TaskReport extends Model
{
    protected $fillable = ['employee_id', 'work_date', 'task_code', 'note', 'data'];

    protected function casts(): array
    {
        return ['data' => 'array'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(TaskReportPhoto::class)->orderBy('id');
    }
}
