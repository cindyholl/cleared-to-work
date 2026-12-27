<?php

namespace App\Models;

use App\Models\Scopes\CompanyScope;
use Database\Factories\CertificateFactory;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $company_id
 * @property int $user_id
 * @property int $lesson_id
 * @property string $original_name
 * @property string $disk_path
 * @property Carbon|null $expires_on
 * @property Carbon|null $created_at
 * @property-read User|null $user
 * @property-read Lesson|null $lesson
 */
#[ScopedBy(CompanyScope::class)]
class Certificate extends Model
{
    /** @use HasFactory<CertificateFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'user_id',
        'lesson_id',
        'assignment_id',
        'original_name',
        'disk_path',
        'mime_type',
        'size',
        'expires_on',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'disk_path',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_on' => 'date',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Lesson, $this>
     */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }
}
