<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $kind
 * @property string $recipient
 * @property string $subject
 * @property string|null $company_name
 * @property CarbonImmutable $sent_at
 */
class AutomatedEmailSend extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'kind',
        'recipient',
        'subject',
        'company_name',
        'sent_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
        ];
    }
}
