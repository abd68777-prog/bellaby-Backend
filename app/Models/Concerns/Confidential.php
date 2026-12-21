<?php

namespace App\Models\Concerns;

use App\Enums\ConfidentialEntity;
use Illuminate\Database\Eloquent\Model;

/**
 * A file whose views are logged. Its page takes the `log-access` middleware.
 *
 * @phpstan-require-extends Model
 */
interface Confidential
{
    public function confidentialEntity(): ConfidentialEntity;

    /**
     * How the access log names the file.
     */
    public function confidentialTitle(): string;
}
