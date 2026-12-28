<?php

namespace App\Models;

use App\Enums\ConfidentialEntity;
use App\Models\Concerns\Confidential;
use Carbon\CarbonImmutable;
use Database\Factories\EmploymentContractFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An employee's contract and salary, for holders of `contracts.manage` only.
 * The access log knows it by its user's id, which its page has in the URL.
 *
 * @property int $user_id
 * @property ?string $file_upload_id
 * @property ?CarbonImmutable $starts_on
 * @property ?CarbonImmutable $ends_on
 * @property ?numeric-string $salary
 * @property User $user
 * @property ?Upload $file
 */
#[Fillable(['user_id', 'file_upload_id', 'starts_on', 'ends_on', 'salary'])]
class EmploymentContract extends Model implements Confidential
{
    /** @use HasFactory<EmploymentContractFactory> */
    use HasFactory;

    public $incrementing = false;

    protected $primaryKey = 'user_id';

    public function confidentialEntity(): ConfidentialEntity
    {
        return ConfidentialEntity::Contract;
    }

    public function confidentialTitle(): string
    {
        return $this->user->name;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Upload, $this>
     */
    public function file(): BelongsTo
    {
        return $this->belongsTo(Upload::class, 'file_upload_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date:Y-m-d',
            'ends_on' => 'immutable_date:Y-m-d',
            'salary' => 'decimal:2',
        ];
    }
}
