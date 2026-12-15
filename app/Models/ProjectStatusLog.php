<?php

namespace App\Models;

use App\Models\Concerns\StampsCreatedAt;
use Illuminate\Database\Eloquent\Model;

class ProjectStatusLog extends Model
{
    use StampsCreatedAt;

    public $timestamps = false; // tabel hanya punya created_at

    protected $fillable = ['project_id', 'old_status', 'new_status', 'changed_by', 'remarks'];

    protected $casts = ['created_at' => 'datetime'];

    public function changedBy()
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
