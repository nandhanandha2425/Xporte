<?php

namespace App\Domain\Accounts;

use App\Models\CustomerProfile;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;

final class RevealContact
{
    /** @return array<string, mixed> */
    public function vendor(User $staff, Vendor $vendor): array
    {
        Gate::forUser($staff)->authorize('viewContact', $vendor);
        activity('privacy')->causedBy($staff)->performedOn($vendor)->event('contact_revealed')->log('Viewed supplier contact details');

        return Arr::only($vendor->getAttributes(), Vendor::CONTACT_FIELDS);
    }

    /** @return array<string, mixed> */
    public function customer(User $staff, User $customer): array
    {
        abort_unless($customer->isCustomer(), 404);
        Gate::forUser($staff)->authorize('viewCustomerContact', $customer);
        activity('privacy')->causedBy($staff)->performedOn($customer)->event('contact_revealed')->log('Viewed buyer contact details');

        return [
            ...Arr::only($customer->getAttributes(), ['email', 'phone']),
            ...Arr::only($customer->customerProfile?->getAttributes() ?? [], CustomerProfile::CONTACT_FIELDS),
        ];
    }
}
