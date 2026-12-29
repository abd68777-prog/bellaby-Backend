<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\ErrorCode;
use App\Enums\VisitPointReviewState;
use App\Enums\VisitPointStatus;
use App\Exceptions\ApiException;
use App\Models\Agent;
use App\Models\Customer;
use App\Models\User;
use App\Models\VisitPoint;
use App\Support\ArabicName;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class SaveCustomer
{
    /**
     * A customer of the user's agency.
     *
     * @param  array<string, mixed>  $data  Validated.
     */
    public function create(User $user, array $data): Customer
    {
        return DB::transaction(function () use ($user, $data): Customer {
            // One change at a time for an agent, so that two requests cannot
            // add the same name.
            $agent = Agent::query()->lockForUpdate()->findOrFail($user->agent_id);
            $customer = new Customer([
                ...Arr::except($data, 'link_visit_point_id'),
                'agent_id' => $agent->id,
                'visit_point_id' => $data['link_visit_point_id'] ?? null,
                'created_by' => $user->id,
            ]);

            $this->ensureLinkIsAllowed($customer);
            $this->ensureNameIsFree($customer);

            $customer->save();
            $customer->recordAudit(AuditAction::CustomerCreate, after: $customer->auditSnapshot());

            return $customer;
        });
    }

    /**
     * @param  array<string, mixed>  $data  Validated; only what changes.
     */
    public function update(Customer $customer, array $data): Customer
    {
        return DB::transaction(function () use ($customer, $data): Customer {
            Agent::query()->lockForUpdate()->findOrFail($customer->agent_id);
            $customer = Customer::query()->lockForUpdate()->findOrFail($customer->id);

            $columns = Arr::except($data, 'link_visit_point_id');

            // Sent as null it removes the link; left out it keeps it.
            if (array_key_exists('link_visit_point_id', $data)) {
                $columns['visit_point_id'] = $data['link_visit_point_id'] === null ? null : (int) $data['link_visit_point_id'];
            }

            $changed = (clone $customer)->fill($columns);

            if (! $changed->isDirty()) {
                return $customer;
            }

            if ($changed->isDirty(['visit_point_id', 'governorate_id'])) {
                $this->ensureLinkIsAllowed($changed);
            }

            if ($changed->isDirty('name')) {
                $this->ensureNameIsFree($changed);
            }

            $formerPointId = $customer->visit_point_id;
            $customer->audited(AuditAction::CustomerUpdate, fn () => $customer->update($columns));

            // The app's sync sends a point again when it is touched: this one lost its customer.
            if ($formerPointId !== null && $formerPointId !== $customer->visit_point_id) {
                VisitPoint::query()->whereKey($formerPointId)->update(['updated_at' => now()]);
            }

            return $customer;
        });
    }

    /**
     * @throws ApiException When the agent has another customer of this name.
     */
    private function ensureNameIsFree(Customer $customer): void
    {
        $taken = Customer::query()
            ->where('agent_id', $customer->agent_id)
            ->where('normalized_name', ArabicName::normalize($customer->name))
            ->when($customer->exists, fn ($query) => $query->whereKeyNot($customer->id))
            ->exists();

        if ($taken) {
            throw ApiException::forField(ErrorCode::CustomerDuplicateName, 'name');
        }
    }

    /**
     * The point is an active one of the customer's governorate, not rejected by
     * monitoring and no other customer's.
     *
     * @throws ValidationException
     */
    private function ensureLinkIsAllowed(Customer $customer): void
    {
        if ($customer->visit_point_id === null) {
            return;
        }

        $point = VisitPoint::query()->lockForUpdate()->find($customer->visit_point_id);

        $allowed = $point !== null
            && $point->status === VisitPointStatus::Active
            && $point->review_state !== VisitPointReviewState::Rejected
            && $point->governorate_id === (int) $customer->governorate_id
            && ! Customer::query()
                ->where('visit_point_id', $point->id)
                ->when($customer->exists, fn ($query) => $query->whereKeyNot($customer->id))
                ->exists();

        if (! $allowed) {
            throw ValidationException::withMessages([
                'link_visit_point_id' => __('validation.exists', ['attribute' => __('validation.attributes.link_visit_point_id')]),
            ]);
        }
    }
}
