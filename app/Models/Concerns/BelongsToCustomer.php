<?php

namespace App\Models\Concerns;

use App\Enums\DbActor;
use App\Support\Database\DatabaseContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Restricts a model to the signed-in customer's own rows.
 *
 * The customer counterpart of BelongsToVendor. On PostgreSQL the row-level security policies already enforce this;
 * on MySQL this scope is the enforcement. Staff and system keep full access, matching the `privileged` policy.
 */
trait BelongsToCustomer
{
    /** Column holding the owning customer (a users.id). Override where the model names it differently. */
    protected function customerScopeColumn(): string
    {
        return 'customer_id';
    }

    public static function bootBelongsToCustomer(): void
    {
        static::addGlobalScope('customer_tenant', function (Builder $builder): void {
            $context = app(DatabaseContext::class);
            $actor = $context->actor();

            // Staff and the system see everything, matching the `privileged` row-level security policy.
            if ($actor === DbActor::Staff || $actor === DbActor::System) {
                return;
            }

            $model = $builder->getModel();
            $column = $model->getTable().'.'.$model->customerScopeColumn();

            // A customer sees only their own rows; every other actor gets -1 so nothing leaks.
            $builder->where($column, $actor === DbActor::Customer ? ($context->userId() ?? -1) : -1);
        });
    }

    /**
     * Run a query with the customer scope removed (staff views, exports, maintenance commands).
     *
     * @return Builder<static>
     */
    public static function withoutCustomerScope(): Builder
    {
        /** @var Builder<static> $query */
        $query = static::withoutGlobalScope('customer_tenant');

        return $query;
    }

    /**
     * @param  Builder<static>  $builder
     * @return Builder<static>
     */
    public function scopeOwnedByCustomer(Builder $builder, int|Model $customer): Builder
    {
        return $builder->where(
            $this->getTable().'.'.$this->customerScopeColumn(),
            $customer instanceof Model ? $customer->getKey() : $customer,
        );
    }
}
