<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\ErrorCode;
use App\Enums\ListKey;
use App\Exceptions\ApiException;
use App\Models\ListEntry;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Adds and changes the values of a list, keeping their order 1, 2, 3…
 */
final readonly class SaveListEntry
{
    /**
     * Two first entries of a list lock the same gap: the database ends one of
     * them, which then runs again.
     */
    private const int ATTEMPTS = 3;

    public function create(ListKey $listKey, string $name, ?int $order): ListEntry
    {
        return DB::transaction(function () use ($listKey, $name, $order): ListEntry {
            $entries = $this->lock($listKey);
            $last = $entries->count() + 1;

            $entry = ListEntry::query()->create(['list_key' => $listKey, 'name' => $name, 'position' => $last]);
            $this->move($entries->push($entry), $entry, $order ?? $last);
            $entry->recordAudit(AuditAction::ListValueCreate, after: $entry->auditSnapshot());

            return $entry;
        }, self::ATTEMPTS);
    }

    /**
     * @param  array{name?: string, order?: int, is_active?: bool}  $changes
     *
     * @throws ApiException When a system entry would be renamed or deactivated.
     */
    public function update(ListEntry $entry, array $changes): ListEntry
    {
        return DB::transaction(function () use ($entry, $changes): ListEntry {
            $entries = $this->lock($entry->list_key);
            $entry = $entries->findOrFail($entry->id);

            $entry->fill(array_intersect_key($changes, ['name' => true, 'is_active' => true]));
            $order = min($changes['order'] ?? $entry->position, $entries->count());

            if ($entry->isSystem() && $entry->isDirty()) {
                throw new ApiException(ErrorCode::SystemEntryLocked);
            }

            if (! $entry->isDirty() && $order === $entry->position) {
                return $entry;
            }

            $fields = $entry->getDirty();
            // Back to the stored values, for the log to see what changes.
            $entry->refresh();

            $entry->audited(AuditAction::ListValueUpdate, function () use ($entries, $entry, $fields, $order): void {
                $entry->forceFill($fields)->save();
                $this->move($entries, $entry, $order);
            });

            return $entry;
        }, self::ATTEMPTS);
    }

    /**
     * @return Collection<int, ListEntry>
     */
    private function lock(ListKey $listKey): Collection
    {
        return ListEntry::query()->where('list_key', $listKey)->orderBy('position')->orderBy('id')->lockForUpdate()->get();
    }

    /**
     * Puts the entry at a place and numbers the list again.
     *
     * @param  Collection<int, ListEntry>  $entries
     */
    private function move(Collection $entries, ListEntry $entry, int $order): void
    {
        $others = $entries->reject(fn (ListEntry $other): bool => $other->id === $entry->id)->values();
        $others->splice(min($order, $others->count() + 1) - 1, 0, [$entry]);

        foreach ($others->values() as $index => $moved) {
            $moved->update(['position' => $index + 1]);
        }
    }
}
