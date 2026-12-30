<?php

namespace App\Http\Requests\Expenses;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Tells in the message which category a wrong amount is for.
 *
 * @mixin FormRequest
 */
trait NamesExpenseLines
{
    /**
     * @return array<string, string>
     */
    private function lineNames(string $field): array
    {
        $lines = $this->input('lines');
        $names = [];

        foreach (is_array($lines) ? $lines : [] as $index => $line) {
            $id = is_array($line) ? ($line['category_id'] ?? null) : null;

            if (is_int($id) || is_string($id)) {
                $names["lines.{$index}.{$field}"] = __("validation.attributes.{$field}")." (category_id: {$id})";
            }
        }

        return $names;
    }
}
