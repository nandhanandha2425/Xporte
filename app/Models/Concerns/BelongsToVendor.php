<?php

namespace App\Models\Concerns;

use App\Enums\DbActor;
use App\Support\Database\DatabaseContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Restricts a model to the signed-in vendor's own rows.
 *
 * On PostgreSQL this duplicates work the row-level security policies already do. That is deliberate: the policies
 * stay in place for the Docker deployment, and this scope is what enforces the same boundary on MySQL, where
 * Hostinger offers no equivalent. Keeping both means one codebase, one test suite, and no silent gap if either
 * layer is misconfigured.
 *
 * The scope reads the actor from DatabaseContext, which already distinguishes staff, system, vendor, customer and
 * anonymous callers. Staff and system therefore still see every row, exactly as the `privileged` RLS policy allows.
 */
trait BelongsToVendor
{
    /** Column holding the owning vendor. Override on models that name it differently. */
    protected function vendorScopeColumn(): string
    {
        return 'vendor_id';
    }

    public static function bootBelongsToVendor(): void
    {
        static::addGlobalScope('vendor_tenant', function (Builder $builder): void {
            $context = app(DatabaseContext::class);
            $actor = $context->actor();

            // Staff and the system see everything, matching the `privileged` row-level security policy.
            if ($actor === DbActor::Staff || $actor === DbActor::System) {
                return;
            }

            $model = $builder->getModel();
            $column = $model->getTable().'.'.$model->vendorScopeColumn();

            // Any other actor (vendor, customer, anonymous) sees only rows they own. A vendor account without a
            // vendor row gets -1 rather than no filter, so it can never fall through to "all rows".
            $builder->where($column, $actor === DbActor::Vendor ? ($context->vendorId() ?? -1) : -1);
        });
    }

    /**
     * Run a query with the tenant scope removed (staff reporting, catalog projection, maintenance commands).
     *
     * @return Builder<static>
     */
    public static function withoutVendorScope(): Builder
    {
        /** @var Builder<static> $query */
        $query = static::withoutGlobalScope('vendor_tenant');

        return $query;
    }

    /**
     * @param  Builder<static>  $builder
     * @return Builder<static>
     */
    public function scopeOwnedBy(Builder $builder, int|Model $vendor): Builder
    {
        return $builder->where(
            $this->getTable().'.'.$this->vendorScopeColumn(),
            $vendor instanceof Model ? $vendor->getKey() : $vendor,
        );
    }
}
