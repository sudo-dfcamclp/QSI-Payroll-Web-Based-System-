<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;

class ClientMaster extends Model
{
    use Auditable;

    protected $table = 'client_master';

    protected $primaryKey = 'client_id';

    protected $fillable = [
        'legacy_client_id',
        'client_name',
        'client_address',
        'client_contact',
        'client_contact2',
        'client_owner',
        'contact_person',
        'contact_position',
        'client_assistant',
        'assistant_position',
        'permit_no',
        'bank_name',
        'account_no',
    ];

    public function payrollConfig()
    {
        return $this->hasOne(
            ClientPayrollConfig::class,
            'client_id',
            'client_id'
        );
    }

    public function employees()
    {
        return $this->hasMany(
            EmployeeMaster::class,
            'client_id',
            'client_id'
        );
    }

    /**
     * ✅ Custom audit description
     */
    protected static function auditDescription(string $action, $model): string
    {
        $name = $model->client_name ?? "Client #{$model->getKey()}";

        return match ($action) {
            'created' => "Client '{$name}' was created",
            'updated' => "Client '{$name}' was updated",
            'deleted' => "Client '{$name}' was deleted",
            default   => "Client '{$name}' — {$action}",
        };
    }
}