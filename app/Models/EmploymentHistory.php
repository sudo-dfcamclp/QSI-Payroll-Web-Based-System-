<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmploymentHistory extends Model
{
    use Auditable;

    protected $table = 'employment_history';

    protected $fillable = [
        'emp_id',
        'client_id',
        'client_name',
        'position',
        'start_contract',
        'end_contract',
        'entry_by',
    ];

    protected $casts = [
        'emp_id'         => 'integer',
        'client_id'      => 'integer',
        'entry_by'       => 'integer',
        'start_contract' => 'date:Y-m-d',
        'end_contract'   => 'date:Y-m-d',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(EmployeeMaster::class, 'emp_id', 'emp_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(ClientMaster::class, 'client_id', 'client_id');
    }

    public function entryBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entry_by', 'user_id');
    }

    protected static function auditDescription(string $action, $model): string
    {
        $name = $model->client_name ?? "Record #{$model->getKey()}";
        $position = $model->position ? " ({$model->position})" : '';

        return match ($action) {
            'created' => "Employment history '{$name}'{$position} was created",
            'updated' => "Employment history '{$name}'{$position} was updated",
            'deleted' => "Employment history '{$name}'{$position} was deleted",
            default   => "Employment history '{$name}'{$position} — {$action}",
        };
    }
}