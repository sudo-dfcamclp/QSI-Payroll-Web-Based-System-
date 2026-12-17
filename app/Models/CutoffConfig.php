<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;

class CutoffConfig extends Model
{
    use Auditable;

    protected $table = 'cutoff_config';

    protected $fillable = [
        'cutoff_id',
        'f_from',
        'f_to',
        'l_from',
        'l_to',
    ];

    protected $casts = [
        'cutoff_id' => 'integer',
        'f_from' => 'date',
        'f_to' => 'date',
        'l_from' => 'date',
        'l_to' => 'date',
    ];

    protected static function auditDescription(string $action, $model): string
    {
        $fFrom = $model->f_from?->format('M d') ?? '';
        $fTo = $model->f_to?->format('M d, Y') ?? '';
        $lFrom = $model->l_from?->format('M d') ?? '';
        $lTo = $model->l_to?->format('M d, Y') ?? '';

        return match ($action) {
            'created' => "Cutoff config ({$fFrom}–{$fTo} / {$lFrom}–{$lTo}) was created",
            'updated' => "Cutoff config ({$fFrom}–{$fTo} / {$lFrom}–{$lTo}) was updated",
            'deleted' => "Cutoff config ({$fFrom}–{$fTo} / {$lFrom}–{$lTo}) was deleted",
            default   => "Cutoff config — {$action}",
        };
    }
}