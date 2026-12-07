<?php

use App\Auth\Permissions;
use App\Auth\Roles;
use App\Enums\AccountType;
use App\Enums\VendorStatus;
use App\Models\Activity;
use App\Models\Announcement;
use App\Models\Banner;
use App\Models\Category;
use App\Models\CmsPage;
use App\Models\ContactEnquiry;
use App\Models\Faq;
use App\Models\InternalNote;
use App\Models\MarkupRule;
use App\Models\Media;
use App\Models\ModerationScan;
use App\Models\Product;
use App\Models\ProductOffering;
use App\Models\Quotation;
use App\Models\QuotationFollowUp;
use App\Models\Role;
use App\Models\SpamBlocklistEntry;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorQuotationBrief;
use App\Models\YoutubeVideo;
use App\Policies;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;

/*
 * AC-02: each admin action needs its own permission. Every ability a policy lists in staffAbilities() is allowed for
 * an active staff account holding exactly that permission, refused for staff holding every other permission, and
 * refused for vendors, customers and suspended staff even when they hold it. Checks go through the Gate, so a policy
 * that is not registered for its model fails too.
 */

uses(RefreshDatabase::class);

/** Each policy and the models it guards. */
const POLICY_MODELS = [
    Policies\ActivityPolicy::class => [Activity::class],
    Policies\CategoryPolicy::class => [Category::class],
    Policies\ContactEnquiryPolicy::class => [ContactEnquiry::class],
    Policies\ContentPolicy::class => [Banner::class, CmsPage::class, Faq::class, Announcement::class],
    Policies\InternalNotePolicy::class => [InternalNote::class],
    Policies\MarkupRulePolicy::class => [MarkupRule::class],
    Policies\MediaPolicy::class => [Media::class],
    Policies\ModerationScanPolicy::class => [ModerationScan::class],
    Policies\ProductOfferingPolicy::class => [ProductOffering::class],
    Policies\ProductPolicy::class => [Product::class],
    Policies\QuotationFollowUpPolicy::class => [QuotationFollowUp::class],
    Policies\QuotationPolicy::class => [Quotation::class],
    Policies\RolePolicy::class => [Role::class],
    Policies\SpamBlocklistEntryPolicy::class => [SpamBlocklistEntry::class],
    Policies\UserPolicy::class => [User::class],
    Policies\VendorPolicy::class => [Vendor::class],
    Policies\VendorQuotationBriefPolicy::class => [VendorQuotationBrief::class],
    Policies\YoutubeVideoPolicy::class => [YoutubeVideo::class],
];

dataset('staff abilities', function () {
    foreach (POLICY_MODELS as $policy => $models) {
        foreach ($models as $model) {
            foreach ($policy::staffAbilities() as $ability => $permission) {
                yield class_basename($model).'::'.$ability => [$policy, $model, $ability, $permission];
            }
        }
    }
});

/**
 * What the Gate is asked about: the model class for class-level abilities (viewAny, create, ...), otherwise a model
 * that passes the ability's non-permission conditions (a note written by the actor, a customer or staff account).
 */
function abilityArgument(string $policy, string $model, string $ability, User $actor): string|Model
{
    if ((new ReflectionMethod($policy, $ability))->getNumberOfParameters() < 2) {
        return $model;
    }

    /** @var Model $instance */
    $instance = new $model;

    return match ($model) {
        InternalNote::class => $instance->forceFill(['author_id' => $actor->id]),
        User::class => $instance->forceFill(['account_type' => $ability === 'manageStaff' ? AccountType::Staff : AccountType::Customer]),
        default => $instance,
    };
}

function staffWith(array $permissions, bool $suspended = false): User
{
    $factory = User::factory()->staff(null);
    $user = ($suspended ? $factory->suspended() : $factory)->create();
    $user->givePermissionTo($permissions);

    return $user->fresh();
}

it('covers every policy class', function () {
    $policies = collect(glob(app_path('Policies/*Policy.php')))
        ->map(fn (string $file) => 'App\\Policies\\'.basename($file, '.php'))
        ->reject(fn (string $class) => $class === Policies\Policy::class)
        ->sort()->values()->all();

    expect($policies)->toBe(collect(array_keys(POLICY_MODELS))->sort()->values()->all());
});

it('registers each policy for its models', function () {
    foreach (POLICY_MODELS as $policy => $models) {
        foreach ($models as $model) {
            expect(Gate::getPolicyFor($model))->toBeInstanceOf($policy);
        }
    }
});

it('maps every staff ability to a permission that exists', function () {
    foreach (array_keys(POLICY_MODELS) as $policy) {
        foreach ($policy::staffAbilities() as $ability => $permission) {
            expect(method_exists($policy, $ability))->toBeTrue("{$policy} has no {$ability} method")
                ->and(Permissions::all())->toContain($permission);
        }
    }
});

it('allows a staff ability with exactly its permission and refuses it without', function (string $policy, string $model, string $ability, string $permission) {
    $allowed = staffWith([$permission]);
    $refused = staffWith(array_values(array_diff(Permissions::all(), [$permission])));

    expect(Gate::forUser($allowed)->allows($ability, [abilityArgument($policy, $model, $ability, $allowed)]))->toBeTrue()
        ->and(Gate::forUser($refused)->allows($ability, [abilityArgument($policy, $model, $ability, $refused)]))->toBeFalse();
})->with('staff abilities');

it('gives vendors and customers nothing extra for holding a staff permission, and suspended staff nothing at all', function (string $policy, string $model, string $ability, string $permission) {
    $accounts = [
        'vendor' => fn () => User::factory()->vendor(Vendor::factory()->status(VendorStatus::Approved)->create())->create(),
        'customer' => fn () => User::factory()->create(),
    ];

    // Vendors and customers keep only what their own ownership rules give them (an approved vendor may list and
    // create its own products, for example): the same answer with or without the permission.
    foreach ($accounts as $type => $make) {
        $plain = $make()->fresh();
        $holder = $make();
        $holder->givePermissionTo($permission);
        $holder = $holder->fresh();

        expect(Gate::forUser($holder)->allows($ability, [abilityArgument($policy, $model, $ability, $holder)]))
            ->toBe(Gate::forUser($plain)->allows($ability, [abilityArgument($policy, $model, $ability, $plain)]), "{$type} gained {$ability} from {$permission}");
    }

    $suspended = staffWith([$permission], suspended: true);
    expect(Gate::forUser($suspended)->allows($ability, [abilityArgument($policy, $model, $ability, $suspended)]))->toBeFalse();
})->with('staff abilities');

it('lets an active super-admin do everything without holding any permission', function () {
    $superAdmin = User::factory()->staff(Roles::SUPER_ADMIN)->create()->fresh();
    expect($superAdmin->getAllPermissions())->toBeEmpty();

    foreach (POLICY_MODELS as $policy => $models) {
        foreach ($policy::staffAbilities() as $ability => $permission) {
            expect(Gate::forUser($superAdmin)->allows($ability, [abilityArgument($policy, $models[0], $ability, $superAdmin)]))->toBeTrue();
        }
    }
});

it('does not treat a super-admin role on a suspended or non-staff account as super-admin', function () {
    $suspended = User::factory()->staff(Roles::SUPER_ADMIN)->suspended()->create()->fresh();
    $customer = User::factory()->create();
    $customer->assignRole(Roles::SUPER_ADMIN);

    foreach ([$suspended, $customer->fresh()] as $user) {
        expect($user->isSuperAdmin())->toBeFalse()
            ->and(Gate::forUser($user)->allows('viewAny', Vendor::class))->toBeFalse();
    }
});

it('gives each built-in role only its listed permissions', function () {
    foreach (Roles::permissions() as $role => $permissions) {
        expect(Role::findByName($role)->permissions->pluck('name')->sort()->values()->all())
            ->toBe(collect($permissions)->sort()->values()->all());
    }

    expect(Roles::permissions()[Roles::ADMIN])->not->toContain(Permissions::STAFF_MANAGE, Permissions::ROLES_MANAGE, Permissions::SETTINGS_MANAGE);
});
